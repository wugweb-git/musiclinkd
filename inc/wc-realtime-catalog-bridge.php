<?php
/**
 * MusicLinkd WooCommerce & Real-Time Supabase Catalog Bridge
 *
 * Provides bidirectional real-time synchronization between Supabase
 * (operational buffer) and WordPress WooCommerce / Dokan / WPS Bookings.
 *
 * @package MusicLinkd
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Register REST API routes for Catalog Ingestion and Real-time Webhooks.
 */
add_action('rest_api_init', function () {
    // 1. Batch Catalog Ingestion Endpoint
    register_rest_route('musiclinkd/v1', '/ingest-catalog', array(
        'methods'             => array('POST'),
        'callback'            => 'musiclinkd_handle_ingest_catalog',
        'permission_callback' => function () {
            return current_user_can('manage_woocommerce') || current_user_can('edit_pages');
        },
    ));

    // 2. Real-time Supabase Database Webhook Receiver
    register_rest_route('musiclinkd/v1', '/webhook', array(
        'methods'             => array('POST'),
        'callback'            => 'musiclinkd_handle_realtime_webhook',
        'permission_callback' => '__return_true', // Validated via header secret
    ));
});

/**
 * Real-Time Supabase Webhook Handler
 */
function musiclinkd_handle_realtime_webhook(WP_REST_Request $request) {
    // Verify Webhook Secret
    $secret = $request->get_header('x-musiclinkd-secret');
    $expected_secret = get_option('musiclinkd_webhook_secret', 'ml_live_bridge_sec_7a8f9');

    if ($secret !== $expected_secret && !current_user_can('edit_pages')) {
        return new WP_Error('unauthorized', 'Invalid webhook signature.', array('status' => 401));
    }

    $body = $request->get_json_params();
    if (empty($body) || !isset($body['table']) || !isset($body['record'])) {
        return new WP_Error('invalid_payload', 'Missing table or record in webhook payload.', array('status' => 400));
    }

    $table  = $body['table'];
    $event  = strtoupper($body['type'] ?? $body['event'] ?? 'UPDATE');
    $record = $body['record'];
    $result = null;

    switch ($table) {
        case 'booking_requests':
            $result = musiclinkd_sync_supabase_booking_to_wc_order($record, $event);
            break;

        case 'profile_services':
            $result = musiclinkd_upsert_wc_service_product($record);
            break;

        case 'bookables':
            $result = musiclinkd_upsert_wc_bookable_product($record);
            break;

        case 'marketplace_listings':
            $result = musiclinkd_upsert_wc_gear_product($record);
            break;

        default:
            return rest_ensure_response(array(
                'status'  => 'ignored',
                'table'   => $table,
                'message' => 'No active real-time handler for table.',
            ));
    }

    return rest_ensure_response(array(
        'status'    => 'success',
        'table'     => $table,
        'event'     => $event,
        'result'    => $result,
        'timestamp' => current_time('mysql', 1),
    ));
}

/**
 * Handle Batch Catalog Ingestion (Services, Bookables, Gear)
 */
function musiclinkd_handle_ingest_catalog(WP_REST_Request $request) {
    $body = $request->get_json_params();
    $stats = array(
        'services'  => array('created' => 0, 'updated' => 0),
        'bookables' => array('created' => 0, 'updated' => 0),
        'gear'      => array('created' => 0, 'updated' => 0),
        'errors'    => array(),
    );

    // 1. Process Creative Audio Services
    if (!empty($body['services']) && is_array($body['services'])) {
        foreach ($body['services'] as $svc) {
            $res = musiclinkd_upsert_wc_service_product($svc);
            if (is_wp_error($res)) {
                $stats['errors'][] = 'Service ' . ($svc['id'] ?? '') . ': ' . $res->get_error_message();
            } elseif ($res === 'created') {
                $stats['services']['created']++;
            } else {
                $stats['services']['updated']++;
            }
        }
    }

    // 2. Process Bookables / Studio Facilities
    if (!empty($body['bookables']) && is_array($body['bookables'])) {
        foreach ($body['bookables'] as $bk) {
            $res = musiclinkd_upsert_wc_bookable_product($bk);
            if (is_wp_error($res)) {
                $stats['errors'][] = 'Bookable ' . ($bk['id'] ?? '') . ': ' . $res->get_error_message();
            } elseif ($res === 'created') {
                $stats['bookables']['created']++;
            } else {
                $stats['bookables']['updated']++;
            }
        }
    }

    // 3. Process Gear Rentals & Marketplace Listings
    if (!empty($body['gear']) && is_array($body['gear'])) {
        foreach ($body['gear'] as $item) {
            $res = musiclinkd_upsert_wc_gear_product($item);
            if (is_wp_error($res)) {
                $stats['errors'][] = 'Gear ' . ($item['id'] ?? '') . ': ' . $res->get_error_message();
            } elseif ($res === 'created') {
                $stats['gear']['created']++;
            } else {
                $stats['gear']['updated']++;
            }
        }
    }

    return rest_ensure_response(array(
        'success'   => true,
        'stats'     => $stats,
        'timestamp' => current_time('mysql', 1),
    ));
}

/**
 * Upsert a Creative Audio Service into WooCommerce as a Virtual Product.
 */
function musiclinkd_upsert_wc_service_product(array $service) {
    global $wpdb;

    $supabase_id = sanitize_text_field($service['id'] ?? '');
    $name        = sanitize_text_field($service['name'] ?? 'Audio Service');
    $description = wp_kses_post($service['description'] ?? '');
    $price_paise = intval($service['price_paise'] ?? 0);
    $price       = $price_paise > 0 ? ($price_paise / 100) : 0;
    $price_unit  = sanitize_text_field($service['price_unit'] ?? 'package');
    $creator_id  = sanitize_text_field($service['profile_id'] ?? '');

    if (empty($supabase_id)) {
        return new WP_Error('invalid_service', 'Service missing UUID.');
    }

    // Find existing product by supabase_id
    $existing_id = $wpdb->get_var($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_supabase_service_id' AND meta_value = %s LIMIT 1",
        $supabase_id
    ));

    $post_data = array(
        'post_title'   => $name,
        'post_content' => $description,
        'post_status'  => 'publish',
        'post_type'    => 'product',
    );

    $is_new = false;
    if ($existing_id) {
        $post_data['ID'] = $existing_id;
        $product_id = wp_update_post($post_data);
    } else {
        $product_id = wp_insert_post($post_data);
        $is_new = true;
    }

    if (is_wp_error($product_id)) {
        return $product_id;
    }

    // WooCommerce Product Meta
    update_post_meta($product_id, '_supabase_service_id', $supabase_id);
    update_post_meta($product_id, '_creator_profile_id', $creator_id);
    update_post_meta($product_id, '_price', $price);
    update_post_meta($product_id, '_regular_price', $price);
    update_post_meta($product_id, '_virtual', 'yes');
    update_post_meta($product_id, '_manage_stock', 'no');
    update_post_meta($product_id, '_stock_status', 'instock');
    update_post_meta($product_id, '_service_price_unit', $price_unit);

    // Assign Category: Creative Audio Services (Cat ID 274)
    wp_set_object_terms($product_id, array(274), 'product_cat', false);

    // Sync to WC product lookup table
    if (function_exists('wc_update_product_lookup_tables')) {
        wc_update_product_lookup_tables($product_id);
    }

    return $is_new ? 'created' : 'updated';
}

/**
 * Upsert a Bookable Studio Room / Facility into WooCommerce + WPS Bookings.
 */
function musiclinkd_upsert_wc_bookable_product(array $bookable) {
    global $wpdb;

    $supabase_id = sanitize_text_field($bookable['id'] ?? '');
    $name        = sanitize_text_field($bookable['name'] ?? 'Studio Room');
    $owner_id    = sanitize_text_field($bookable['owner_profile_id'] ?? '');
    $rate_paise  = intval($bookable['hourly_rate_paise'] ?? 0);
    $hourly_rate = $rate_paise > 0 ? ($rate_paise / 100) : 0;
    $amenities   = is_array($bookable['amenities'] ?? null) ? $bookable['amenities'] : array();
    $hours       = sanitize_text_field($bookable['operating_hours'] ?? '09:00 - 23:00');

    if (empty($supabase_id)) {
        return new WP_Error('invalid_bookable', 'Bookable missing UUID.');
    }

    $existing_id = $wpdb->get_var($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_supabase_bookable_id' AND meta_value = %s LIMIT 1",
        $supabase_id
    ));

    $content = '<!-- wp:paragraph -->' . "\n";
    $content .= '<p>Professional soundproofed tracking room &amp; mixing suite available for session bookings.</p>' . "\n";
    $content .= '<!-- /wp:paragraph -->' . "\n";
    if (!empty($amenities)) {
        $content .= '<!-- wp:paragraph -->' . "\n";
        $content .= '<p><strong>Amenities:</strong> ' . esc_html(implode(', ', $amenities)) . '</p>' . "\n";
        $content .= '<!-- /wp:paragraph -->';
    }

    $post_data = array(
        'post_title'   => $name,
        'post_content' => $content,
        'post_status'  => 'publish',
        'post_type'    => 'product',
    );

    $is_new = false;
    if ($existing_id) {
        $post_data['ID'] = $existing_id;
        $product_id = wp_update_post($post_data);
    } else {
        $product_id = wp_insert_post($post_data);
        $is_new = true;
    }

    if (is_wp_error($product_id)) {
        return $product_id;
    }

    // WooCommerce & WPS Bookings Meta
    update_post_meta($product_id, '_supabase_bookable_id', $supabase_id);
    update_post_meta($product_id, '_owner_profile_id', $owner_id);
    update_post_meta($product_id, '_price', $hourly_rate);
    update_post_meta($product_id, '_regular_price', $hourly_rate);
    update_post_meta($product_id, '_virtual', 'yes');
    update_post_meta($product_id, '_stock_status', 'instock');

    // WPS Bookings options on the product
    update_post_meta($product_id, 'mwb_mbfw_is_booking_enable', 'yes');
    update_post_meta($product_id, '_mwb_booking_type', 'hourly');
    update_post_meta($product_id, '_bookable_operating_hours', $hours);
    update_post_meta($product_id, '_bookable_amenities', wp_json_encode($amenities));

    // Assign Category: Studio Rooms & Spaces (Cat ID 273)
    wp_set_object_terms($product_id, array(273), 'product_cat', false);

    if (function_exists('wc_update_product_lookup_tables')) {
        wc_update_product_lookup_tables($product_id);
    }

    return $is_new ? 'created' : 'updated';
}

/**
 * Upsert a Gear Rental / Sale Item into WooCommerce.
 */
function musiclinkd_upsert_wc_gear_product(array $item) {
    global $wpdb;

    $supabase_id = sanitize_text_field($item['id'] ?? '');
    $title       = sanitize_text_field($item['title'] ?? 'Music Gear');
    $description = wp_kses_post($item['description'] ?? '');
    $price_paise = intval($item['price_paise'] ?? 0);
    $price       = $price_paise > 0 ? ($price_paise / 100) : 0;
    $kind        = strtolower(sanitize_text_field($item['kind'] ?? 'rent'));
    $seller_id   = sanitize_text_field($item['seller_id'] ?? '');

    if (empty($supabase_id)) {
        return new WP_Error('invalid_gear', 'Gear listing missing UUID.');
    }

    $existing_id = $wpdb->get_var($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_supabase_listing_id' AND meta_value = %s LIMIT 1",
        $supabase_id
    ));

    $post_data = array(
        'post_title'   => $title,
        'post_content' => $description,
        'post_status'  => 'publish',
        'post_type'    => 'product',
    );

    $is_new = false;
    if ($existing_id) {
        $post_data['ID'] = $existing_id;
        $product_id = wp_update_post($post_data);
    } else {
        $product_id = wp_insert_post($post_data);
        $is_new = true;
    }

    if (is_wp_error($product_id)) {
        return $product_id;
    }

    update_post_meta($product_id, '_supabase_listing_id', $supabase_id);
    update_post_meta($product_id, '_seller_id', $seller_id);
    update_post_meta($product_id, '_price', $price);
    update_post_meta($product_id, '_regular_price', $price);
    update_post_meta($product_id, '_stock_status', 'instock');

    // Category: Gear Rentals (271) vs Gear Sales (272)
    $cat_id = ($kind === 'sell' || $kind === 'sale') ? 272 : 271;
    wp_set_object_terms($product_id, array($cat_id), 'product_cat', false);

    if (function_exists('wc_update_product_lookup_tables')) {
        wc_update_product_lookup_tables($product_id);
    }

    return $is_new ? 'created' : 'updated';
}

/**
 * Synchronize a Supabase Booking Request to WooCommerce Orders & WPS Bookings.
 */
function musiclinkd_sync_supabase_booking_to_wc_order(array $record, $event = 'UPDATE') {
    global $wpdb;

    $supabase_id = sanitize_text_field($record['id'] ?? '');
    $status      = strtolower(sanitize_text_field($record['status'] ?? 'pending'));

    if (empty($supabase_id)) {
        return null;
    }

    // Map status
    $wc_status = 'pending';
    switch ($status) {
        case 'accepted':
        case 'confirmed':
            $wc_status = 'processing';
            break;
        case 'completed':
            $wc_status = 'completed';
            break;
        case 'declined':
        case 'cancelled':
            $wc_status = 'cancelled';
            break;
        default:
            $wc_status = 'pending';
            break;
    }

    // Look up existing order by _supabase_booking_id
    $orders_table = $wpdb->prefix . 'wc_orders';
    $meta_table   = $wpdb->prefix . 'wc_orders_meta';

    $existing_order_id = $wpdb->get_var($wpdb->prepare(
        "SELECT order_id FROM {$meta_table} WHERE meta_key = '_supabase_booking_id' AND meta_value = %s LIMIT 1",
        $supabase_id
    ));

    if ($existing_order_id && function_exists('wc_get_order')) {
        $order = wc_get_order($existing_order_id);
        if ($order) {
            $order->update_status($wc_status, 'Updated via Supabase Real-time Webhook');
            return array('order_id' => $existing_order_id, 'status' => $wc_status, 'action' => 'updated');
        }
    }

    // If new booking and WooCommerce function exists, create inquiry order
    if (function_exists('wc_create_order')) {
        $order = wc_create_order(array('status' => $wc_status));
        if ($order && !is_wp_error($order)) {
            $order_id = $order->get_id();
            $order->update_meta_data('_supabase_booking_id', $supabase_id);
            $order->update_meta_data('_client_id', sanitize_text_field($record['client_id'] ?? ''));
            $order->update_meta_data('_bookable_id', sanitize_text_field($record['bookable_id'] ?? ''));
            $order->set_payment_method('cod'); // Peer-to-peer / direct settlement
            $order->set_payment_method_title('Direct Peer-to-Peer Settlement (0% Platform Fee)');
            $order->save();

            return array('order_id' => $order_id, 'status' => $wc_status, 'action' => 'created');
        }
    }

    return null;
}
