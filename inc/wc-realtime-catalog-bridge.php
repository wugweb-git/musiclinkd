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

    // 3. Directory Listings REST Endpoint for Web App
    register_rest_route('musiclinkd/v1', '/directory', array(
        'methods'             => array('GET'),
        'callback'            => 'musiclinkd_rest_get_directory_listings',
        'permission_callback' => '__return_true',
    ));

    // 4. Marketplace Catalog REST Endpoint for Web App
    register_rest_route('musiclinkd/v1', '/catalog', array(
        'methods'             => array('GET'),
        'callback'            => 'musiclinkd_rest_get_catalog_products',
        'permission_callback' => '__return_true',
    ));

    // 5. Dokan Studio Vendors REST Endpoint for Web App
    register_rest_route('musiclinkd/v1', '/studios', array(
        'methods'             => array('GET'),
        'callback'            => 'musiclinkd_rest_get_studio_vendors',
        'permission_callback' => '__return_true',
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
            $result = musiclinkd_upsert_wc_service_product($record, true);
            break;

        case 'bookables':
            $result = musiclinkd_upsert_wc_bookable_product($record, true);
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
            $res = musiclinkd_upsert_wc_service_product($svc, false);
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
            $res = musiclinkd_upsert_wc_bookable_product($bk, false);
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
 * Helper to resolve Dokan vendor user ID from Supabase profile ID or username.
 */
function musiclinkd_find_vendor_user_id($profile_id) {
    global $wpdb;
    if (empty($profile_id)) return 0;

    $user_id = $wpdb->get_var($wpdb->prepare(
        "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = '_supabase_profile_id' AND meta_value = %s LIMIT 1",
        $profile_id
    ));
    if ($user_id) return (int) $user_id;

    $profile_post_id = $wpdb->get_var($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'supabase_id' AND meta_value = %s LIMIT 1",
        $profile_id
    ));
    if ($profile_post_id) {
        $slug = $wpdb->get_var($wpdb->prepare("SELECT post_name FROM {$wpdb->posts} WHERE ID = %d LIMIT 1", $profile_post_id));
        if ($slug) {
            $user = get_user_by('login', $slug);
            if ($user) return (int) $user->ID;
        }
    }
    return 0;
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

    $vendor_id = musiclinkd_find_vendor_user_id($creator_id);
    if ($vendor_id) {
        $post_data['post_author'] = $vendor_id;
    }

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

    // Assign Listing Type
    wp_set_object_terms($product_id, array('Creative Audio Service'), 'listing_type', false);

    // Assign Amenity terms if specified in service
    $service_amenities = !empty($service['amenity_slugs']) && is_array($service['amenity_slugs']) ? $service['amenity_slugs'] : array();
    if (!empty($service_amenities)) {
        $formatted_amenities = array_map(function ($a) {
            return ucwords(str_replace('_', ' ', $a));
        }, $service_amenities);
        wp_set_object_terms($product_id, $formatted_amenities, 'amenity', false);
    }
    if (!empty($service['turnaround'])) {
        update_post_meta($product_id, '_service_turnaround', sanitize_text_field($service['turnaround']));
    }
    if (!empty($service['min_hours'])) {
        update_post_meta($product_id, '_service_min_hours', intval($service['min_hours']));
    }
    if (!empty($service['notice'])) {
        update_post_meta($product_id, '_service_notice', sanitize_text_field($service['notice']));
    }

    // Sync to WC product lookup table
    if (function_exists('wc_update_product_lookup_tables')) {
        wc_update_product_lookup_tables($product_id);
    }

    // Trigger Service Update Notification
    if (!empty($creator_id)) {
        musiclinkd_dispatch_notification(array(
            'recipient_profile_id' => $creator_id,
            'kind'                 => 'enquiry_received',
            'title'                => ($is_new ? 'New Service Live: ' : 'Service Updated: ') . $name,
            'body'                 => 'Price: ₹' . number_format($price) . ' (' . $price_unit . ') · Synced to MusicLinkd Directory & Catalog.',
            'href'                 => '/marketplace',
            'email_subject'        => '✓ Your Service "' . $name . '" is live on MusicLinkd',
            'email_heading'        => $is_new ? 'New Creative Service Published' : 'Service Successfully Updated',
            'details_html'         => '<p style="margin:0 0 10px 0;"><strong>Service:</strong> ' . esc_html($name) . '</p><p style="margin:0 0 10px 0;"><strong>Rate:</strong> ₹' . number_format($price) . ' / ' . esc_html($price_unit) . '</p><p style="margin:0;"><strong>Status:</strong> Live across Directory, App Search &amp; Creator Profiles.</p>',
            'cta_text'             => 'View in Marketplace',
            'cta_url'              => 'https://app.musiclinkd.com/marketplace',
        ));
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

    $vendor_id = musiclinkd_find_vendor_user_id($owner_id);
    if ($vendor_id) {
        $post_data['post_author'] = $vendor_id;
    }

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
    update_post_meta($product_id, '_cancellation_policy', sanitize_text_field($bookable['cancellation_policy'] ?? ''));
    update_post_meta($product_id, '_notice_hours', intval($bookable['notice_hours'] ?? 0));

    // Assign Category: Studio Rooms & Spaces (Cat ID 273)
    wp_set_object_terms($product_id, array(273), 'product_cat', false);

    // Assign Listing Type (Rentals & Hourly Studio Booking)
    wp_set_object_terms($product_id, array('Hourly Studio Rental'), 'listing_type', false);

    // Assign Amenity taxonomy terms
    if (!empty($amenities)) {
        $formatted_amenities = array_map(function ($a) {
            return ucwords(str_replace('_', ' ', $a));
        }, $amenities);
        wp_set_object_terms($product_id, $formatted_amenities, 'amenity', false);
    }

    if (function_exists('wc_update_product_lookup_tables')) {
        wc_update_product_lookup_tables($product_id);
    }

    // Trigger Bookable Room / Studio Update Notification
    if (!empty($owner_id)) {
        musiclinkd_dispatch_notification(array(
            'recipient_profile_id' => $owner_id,
            'kind'                 => 'enquiry_received',
            'title'                => ($is_new ? 'New Studio Facility Live: ' : 'Studio Facility Updated: ') . $name,
            'body'                 => 'Rate: ₹' . number_format($hourly_rate) . '/hr · Hours: ' . $hours . ' · WPS Bookings calendar active.',
            'href'                 => '/marketplace',
            'email_subject'        => '✓ Studio Room "' . $name . '" is live on MusicLinkd',
            'email_heading'        => $is_new ? 'New Studio Facility Listed' : 'Studio Facility Updated',
            'details_html'         => '<p style="margin:0 0 10px 0;"><strong>Facility:</strong> ' . esc_html($name) . '</p><p style="margin:0 0 10px 0;"><strong>Hourly Rate:</strong> ₹' . number_format($hourly_rate) . '/hr</p><p style="margin:0 0 10px 0;"><strong>Operating Hours:</strong> ' . esc_html($hours) . '</p><p style="margin:0;"><strong>Booking Mode:</strong> Hourly slots enabled (Requires Owner Confirmation).</p>',
            'cta_text'             => 'View Room in App',
            'cta_url'              => 'https://app.musiclinkd.com/marketplace',
        ));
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

    // Category & Listing Type Mapping (Rentals, Leases, Licensing, Sales)
    $cat_id = 271; // Default Gear Rentals
    $listing_type_term = 'Gear & Backline Rental';

    $lower_title = strtolower($title);
    if (strpos($lower_title, 'license') !== false || strpos($lower_title, 'beat') !== false) {
        $cat_id = 296; // Beat & Music Licensing Leases
        $listing_type_term = 'Beat & Stem License Lease';
    } elseif ($kind === 'lease' || strpos($lower_title, 'lease') !== false) {
        $cat_id = 295; // Gear Leases
        $listing_type_term = 'Equipment & Console Lease';
    } elseif ($kind === 'sell' || $kind === 'sale' || (strpos($lower_title, 'rental') === false && $price > 20000)) {
        $cat_id = 272; // Gear Sales
        $listing_type_term = 'Direct Gear Sale';
    }

    wp_set_object_terms($product_id, array($cat_id), 'product_cat', false);
    wp_set_object_terms($product_id, array($listing_type_term), 'listing_type', false);

    if (function_exists('wc_update_product_lookup_tables')) {
        wc_update_product_lookup_tables($product_id);
    }

    // Trigger Gear Marketplace Update Notification
    if (!empty($seller_id)) {
        musiclinkd_dispatch_notification(array(
            'recipient_profile_id' => $seller_id,
            'kind'                 => 'enquiry_received',
            'title'                => ($is_new ? 'New Gear Listed: ' : 'Gear Listing Updated: ') . $title,
            'body'                 => 'Price: ₹' . number_format($price) . ' (' . ucfirst($kind) . ') · Synced to MusicLinkd Marketplace.',
            'href'                 => '/marketplace',
            'email_subject'        => '✓ Gear "' . $title . '" is live on MusicLinkd',
            'email_heading'        => $is_new ? 'New Gear Listing Published' : 'Gear Listing Updated',
            'details_html'         => '<p style="margin:0 0 10px 0;"><strong>Gear:</strong> ' . esc_html($title) . '</p><p style="margin:0 0 10px 0;"><strong>Type:</strong> ' . esc_html(ucfirst($kind)) . '</p><p style="margin:0 0 10px 0;"><strong>Price:</strong> ₹' . number_format($price) . '</p><p style="margin:0;"><strong>Settlement:</strong> Direct peer-to-peer agreement (0% platform fee).</p>',
            'cta_text'             => 'View Gear in App',
            'cta_url'              => 'https://app.musiclinkd.com/marketplace',
        ));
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

            // Dispatch Live Booking Notification
            musiclinkd_dispatch_booking_notifications($record, $wc_status);

            return array('order_id' => $order_id, 'status' => $wc_status, 'action' => 'created');
        }
    }

    // Trigger update notification on status changes
    if ($existing_order_id) {
        musiclinkd_dispatch_booking_notifications($record, $wc_status);
    }

    return null;
}

/**
 * Dispatch Live Booking Request Notifications across In-App, Email & CRM.
 */
function musiclinkd_dispatch_booking_notifications(array $record, $wc_status) {
    global $wpdb;

    $client_id   = sanitize_text_field($record['client_id'] ?? '');
    $bookable_id = sanitize_text_field($record['bookable_id'] ?? '');
    $status      = strtolower(sanitize_text_field($record['status'] ?? 'pending'));

    $bookable_post_id = $wpdb->get_var($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_supabase_bookable_id' AND meta_value = %s LIMIT 1",
        $bookable_id
    ));
    $owner_id      = $bookable_post_id ? get_post_meta($bookable_post_id, '_owner_profile_id', true) : '';
    $bookable_name = $bookable_post_id ? get_the_title($bookable_post_id) : 'Studio Facility';

    if ($wc_status === 'pending' || $status === 'pending') {
        // 1. Notify Studio / Bookable Owner of New Incoming Request
        if ($owner_id) {
            musiclinkd_dispatch_notification(array(
                'recipient_profile_id' => $owner_id,
                'actor_profile_id'     => $client_id,
                'kind'                 => 'booking_requested',
                'title'                => '⚡ New Booking Request: ' . $bookable_name,
                'body'                 => 'A client requested a session at ' . $bookable_name . '. Status: Pending Confirmation.',
                'href'                 => '/bookings',
                'email_subject'        => '⚡ Action Required: New Booking Request for ' . $bookable_name,
                'email_heading'        => 'New Booking Request Received',
                'details_html'         => '<p style="margin:0 0 8px 0;"><strong>Studio Room:</strong> ' . esc_html($bookable_name) . '</p><p style="margin:0 0 8px 0;"><strong>Status:</strong> Pending Confirmation (Requires Owner Acceptance)</p><p style="margin:0;"><strong>Settlement:</strong> Direct peer-to-peer upon session confirmation (0% platform fee).</p>',
                'cta_text'             => 'Accept or Decline in App',
                'cta_url'              => 'https://app.musiclinkd.com/bookings',
            ));
        }

        // 2. Notify Client that Request was Successfully Submitted
        if ($client_id) {
            musiclinkd_dispatch_notification(array(
                'recipient_profile_id' => $client_id,
                'actor_profile_id'     => $owner_id,
                'kind'                 => 'booking_requested',
                'title'                => '✓ Booking Request Sent: ' . $bookable_name,
                'body'                 => 'Your session request for ' . $bookable_name . ' has been sent to the studio.',
                'href'                 => '/bookings',
                'email_subject'        => '✓ Booking Request Sent: ' . $bookable_name,
                'email_heading'        => 'Booking Request Submitted',
                'details_html'         => '<p style="margin:0 0 8px 0;"><strong>Studio Room:</strong> ' . esc_html($bookable_name) . '</p><p style="margin:0 0 8px 0;"><strong>Status:</strong> Pending Studio Review</p><p style="margin:0;">The studio has been notified and will confirm your slot shortly.</p>',
                'cta_text'             => 'View Request in App',
                'cta_url'              => 'https://app.musiclinkd.com/bookings',
            ));
        }
    } elseif ($wc_status === 'processing' || $status === 'accepted' || $status === 'confirmed') {
        // Notify Client that Booking was Accepted
        if ($client_id) {
            musiclinkd_dispatch_notification(array(
                'recipient_profile_id' => $client_id,
                'actor_profile_id'     => $owner_id,
                'kind'                 => 'booking_answered',
                'title'                => '🎉 Booking Accepted: ' . $bookable_name,
                'body'                 => 'Your session at ' . $bookable_name . ' has been accepted by the studio owner!',
                'href'                 => '/bookings',
                'email_subject'        => '🎉 Your Booking at ' . $bookable_name . ' is Confirmed',
                'email_heading'        => 'Booking Request Accepted!',
                'details_html'         => '<p style="margin:0 0 8px 0;"><strong>Facility:</strong> ' . esc_html($bookable_name) . '</p><p style="margin:0 0 8px 0;"><strong>Status:</strong> Confirmed &amp; Scheduled</p><p style="margin:0;"><strong>Next Step:</strong> Connect directly with the studio to coordinate session requirements and settlement.</p>',
                'cta_text'             => 'View Booking Details',
                'cta_url'              => 'https://app.musiclinkd.com/bookings',
            ));
        }
    } elseif ($wc_status === 'cancelled' || $status === 'declined' || $status === 'cancelled') {
        // Notify Client that Booking was Declined or Cancelled
        if ($client_id) {
            musiclinkd_dispatch_notification(array(
                'recipient_profile_id' => $client_id,
                'actor_profile_id'     => $owner_id,
                'kind'                 => 'booking_answered',
                'title'                => 'Booking Update: ' . $bookable_name,
                'body'                 => 'The booking request for ' . $bookable_name . ' was declined or cancelled.',
                'href'                 => '/bookings',
                'email_subject'        => 'Booking Update: ' . $bookable_name,
                'email_heading'        => 'Booking Request Status Update',
                'details_html'         => '<p style="margin:0 0 8px 0;"><strong>Facility:</strong> ' . esc_html($bookable_name) . '</p><p style="margin:0 0 8px 0;"><strong>Status:</strong> Not Available / Cancelled</p><p style="margin:0;">Explore other available rooms and studios on the marketplace.</p>',
                'cta_text'             => 'Browse Studios',
                'cta_url'              => 'https://app.musiclinkd.com/marketplace',
            ));
        }
    } elseif ($wc_status === 'completed' || $status === 'completed') {
        // Notify Client & Studio to leave a double-blind review
        if ($client_id) {
            musiclinkd_dispatch_notification(array(
                'recipient_profile_id' => $client_id,
                'actor_profile_id'     => $owner_id,
                'kind'                 => 'review_request',
                'title'                => '⭐ Session Completed: Leave a Review for ' . $bookable_name,
                'body'                 => 'How was your session at ' . $bookable_name . '? Share your verified feedback.',
                'href'                 => '/reviews',
                'email_subject'        => '⭐ How was your session at ' . $bookable_name . '?',
                'email_heading'        => 'Session Completed — Leave a Review',
                'details_html'         => '<p style="margin:0 0 8px 0;"><strong>Studio:</strong> ' . esc_html($bookable_name) . '</p><p style="margin:0 0 8px 0;"><strong>Status:</strong> Completed</p><p style="margin:0;">Reviews are double-blind and only published once both parties share feedback, protecting creator rights.</p>',
                'cta_text'             => 'Leave Review in App',
                'cta_url'              => 'https://app.musiclinkd.com/reviews',
            ));
        }
    }
}

/**
 * Dispatch an In-App Notification (Supabase) + Transactional Email (FluentSMTP/wp_mail) + CRM Note.
 */
function musiclinkd_dispatch_notification(array $args) {
    global $wpdb;

    $recipient_id  = sanitize_text_field($args['recipient_profile_id'] ?? '');
    $actor_id      = sanitize_text_field($args['actor_profile_id'] ?? '');
    $kind          = sanitize_text_field($args['kind'] ?? 'enquiry_received');
    $title         = sanitize_text_field($args['title'] ?? 'Notification');
    $body          = sanitize_text_field($args['body'] ?? '');
    $href          = sanitize_text_field($args['href'] ?? '/bookings');
    $email_subject = sanitize_text_field($args['email_subject'] ?? $title);
    $email_heading = sanitize_text_field($args['email_heading'] ?? $title);
    $details_html  = $args['details_html'] ?? ('<p>' . esc_html($body) . '</p>');
    $cta_text      = sanitize_text_field($args['cta_text'] ?? 'Open App');
    $cta_url       = esc_url_raw($args['cta_url'] ?? 'https://app.musiclinkd.com');

    // 1. Send In-App Notification to Supabase notifications table
    $supabase_url = 'https://gsqeymhtyzepwcnorjun.supabase.co';
    $supabase_key = 'sb_publishable_ytTnZ4VL6Ms_QuwsSuQvWg_uMuLhvnr';

    if (!empty($recipient_id)) {
        $notification_payload = array(
            'id'                   => wp_generate_uuid4(),
            'recipient_profile_id' => $recipient_id,
            'actor_profile_id'     => $actor_id ?: null,
            'kind'                 => $kind,
            'title'                => $title,
            'body'                 => $body,
            'href'                 => $href,
            'created_at'           => gmdate('Y-m-d\TH:i:s\Z'),
        );

        wp_remote_post("{$supabase_url}/rest/v1/notifications", array(
            'headers' => array(
                'apikey'        => $supabase_key,
                'Authorization' => "Bearer {$supabase_key}",
                'Content-Type'  => 'application/json',
                'Prefer'        => 'return=minimal',
            ),
            'body'    => wp_json_encode($notification_payload),
            'timeout' => 5,
        ));
    }

    // 2. Lookup recipient email from FluentCRM (via supabase_uuid) and WordPress postmeta
    $recipient_email = '';
    $recipient_name  = 'Creator';
    $subscriber_id   = 0;

    if (!empty($recipient_id)) {
        // Direct FluentCRM lookup via supabase_uuid in subscriber_meta
        $sub_id = $wpdb->get_var($wpdb->prepare(
            "SELECT subscriber_id FROM {$wpdb->prefix}fc_subscriber_meta WHERE `key` = 'supabase_uuid' AND value = %s LIMIT 1",
            $recipient_id
        ));

        if ($sub_id) {
            $sub = $wpdb->get_row($wpdb->prepare(
                "SELECT id, email, first_name, last_name FROM {$wpdb->prefix}fc_subscribers WHERE id = %d LIMIT 1",
                $sub_id
            ));
            if ($sub) {
                $recipient_email = $sub->email;
                $subscriber_id   = (int) $sub->id;
                $recipient_name  = trim($sub->first_name . ' ' . $sub->last_name) ?: 'Creator';
            }
        }

        // Fallback: WordPress Profile CPT lookup
        if (empty($recipient_email)) {
            $post_id = $wpdb->get_var($wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'supabase_id' AND meta_value = %s LIMIT 1",
                $recipient_id
            ));

            if ($post_id) {
                $post = get_post($post_id);
                if ($post) {
                    $recipient_name = $post->post_title;
                    $username = $post->post_name;
                    $sub = $wpdb->get_row($wpdb->prepare(
                        "SELECT id, email, first_name FROM {$wpdb->prefix}fc_subscribers WHERE email = %s OR email = %s LIMIT 1",
                        $username . '@users.musiclinkd.com',
                        $username . '@musiclinkd.com'
                    ));
                    if ($sub) {
                        $recipient_email = $sub->email;
                        $subscriber_id = (int) $sub->id;
                        if (!empty($sub->first_name)) {
                            $recipient_name = $sub->first_name;
                        }
                    }
                }
            }
        }
    }

    if (empty($recipient_email)) {
        $recipient_email = get_option('admin_email', 'contact@musiclinkd.com');
    }

    // 3. Build & Dispatch Transactional HTML Email
    $signature_file = get_theme_file_path('/templates/email/signature.html');
    $signature_html = file_exists($signature_file) ? file_get_contents($signature_file) : '';

    $html = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body style="margin:0;padding:24px;background-color:#F3F1EC;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;color:#141414;">';
    $html .= '<table width="100%" cellpadding="0" cellspacing="0" border="0">';
    $html .= '<tr><td align="center">';
    $html .= '<table width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:540px;background:#FFFFFF;border-radius:14px;padding:32px;border:1px solid rgba(0,0,0,0.06);box-shadow:0 4px 12px rgba(0,0,0,0.03);">';
    
    // Header Waveform & Wordmark
    $html .= '<tr><td style="padding-bottom:20px;border-bottom:1px solid #F3F1EC;">';
    $html .= '<span style="font-size:18px;font-weight:700;letter-spacing:-0.02em;color:#141414;">MusicLink<em style="color:#EA4C89;font-style:normal;">d</em></span>';
    $html .= '</td></tr>';

    // Heading
    $html .= '<tr><td style="padding-top:24px;padding-bottom:12px;">';
    $html .= '<h2 style="margin:0;font-size:20px;font-weight:600;color:#141414;letter-spacing:-0.01em;">' . esc_html($email_heading) . '</h2>';
    $html .= '</td></tr>';

    // Content Box
    $html .= '<tr><td style="padding-bottom:24px;font-size:14px;line-height:1.6;color:#4B5563;">';
    $html .= '<div style="background:#FAF9F6;border-radius:10px;padding:18px;margin-top:12px;border:1px solid #ECEAE4;">';
    $html .= $details_html;
    $html .= '</div>';
    $html .= '</td></tr>';

    // CTA Button
    if ($cta_text && $cta_url) {
        $html .= '<tr><td style="padding-bottom:28px;">';
        $html .= '<a href="' . esc_url($cta_url) . '" style="display:inline-block;background-color:#EA4C89;color:#FFFFFF;text-decoration:none;font-size:14px;font-weight:600;padding:12px 24px;border-radius:999px;box-shadow:0 2px 6px rgba(234,76,137,0.25);">' . esc_html($cta_text) . ' &rarr;</a>';
        $html .= '</td></tr>';
    }

    // Signature
    $html .= '<tr><td style="border-top:1px solid #F3F1EC;padding-top:16px;">';
    $html .= $signature_html;
    $html .= '</td></tr>';

    $html .= '</table></td></tr></table></body></html>';

    $headers = array(
        'Content-Type: text/html; charset=UTF-8',
        'From: MusicLinkd Creator Desk <contact@musiclinkd.com>',
    );

    wp_mail($recipient_email, $email_subject, $html, $headers);

    // 4. Log Operational Note to FluentCRM Subscriber Timeline
    if ($subscriber_id > 0) {
        $notes_table = $wpdb->prefix . 'fc_subscriber_notes';
        if ($wpdb->get_var("SHOW TABLES LIKE '{$notes_table}'") === $notes_table) {
            $wpdb->insert($notes_table, array(
                'subscriber_id' => $subscriber_id,
                'created_by'    => 1,
                'status'        => 'completed',
                'type'          => 'system',
                'is_private'    => 1,
                'title'         => $title,
                'description'   => $body . ' (Dispatched via live webhook)',
                'created_at'    => current_time('mysql', 1),
                'updated_at'    => current_time('mysql', 1),
            ));
        }
    }

    return true;
}

/**
 * REST Callback: Get Directory Listings for Web App
 */
function musiclinkd_rest_get_directory_listings(WP_REST_Request $request) {
    $listings = get_posts(array(
        'post_type'      => 'aw_listing',
        'post_status'    => 'publish',
        'posts_per_page' => 150,
        'orderby'        => 'title',
        'order'          => 'ASC',
    ));

    $data = array();
    foreach ($listings as $l) {
        $slug = $l->post_name;
        $cities = wp_get_object_terms($l->ID, 'city', array('fields' => 'names'));
        $amenities = wp_get_object_terms($l->ID, 'amenity', array('fields' => 'names'));
        $genres = wp_get_object_terms($l->ID, 'genre', array('fields' => 'names'));
        $types = wp_get_object_terms($l->ID, 'listing_type', array('fields' => 'names'));
        $cats = wp_get_object_terms($l->ID, 'category', array('fields' => 'names'));
        $thumb = get_the_post_thumbnail_url($l->ID, 'large') ?: 'https://musiclinkd.com/assets/img/brand/og-card.png';

        $data[] = array(
            'id'             => $l->ID,
            'title'          => $l->post_title,
            'slug'           => $slug,
            'excerpt'        => $l->post_excerpt,
            'directory_url'  => get_permalink($l->ID),
            'app_url'        => 'https://app.musiclinkd.com/@' . $slug,
            'qr_url'         => 'https://app.musiclinkd.com/identity/q/' . $slug,
            'city'           => !empty($cities) ? $cities[0] : 'India',
            'area'           => get_post_meta($l->ID, 'aw_area', true) ?: '',
            'rating'         => floatval(get_post_meta($l->ID, 'aw_g_rating', true) ?: 5.0),
            'review_count'   => intval(get_post_meta($l->ID, 'aw_g_reviews', true) ?: 12),
            'verified'       => boolval(get_post_meta($l->ID, 'aw_verified', true)),
            'services'       => get_post_meta($l->ID, 'aw_services', true) ?: '',
            'amenities'      => $amenities,
            'genres'         => $genres,
            'listing_types'  => $types,
            'categories'     => $cats,
            'featured_image' => $thumb,
        );
    }

    return rest_ensure_response(array(
        'count'    => count($data),
        'listings' => $data,
    ));
}

/**
 * REST Callback: Get Marketplace Catalog for Web App
 */
function musiclinkd_rest_get_catalog_products(WP_REST_Request $request) {
    global $wpdb;

    $products = get_posts(array(
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => 300,
        'orderby'        => 'title',
        'order'          => 'ASC',
    ));

    $data = array();
    foreach ($products as $p) {
        $price = get_post_meta($p->ID, '_price', true);
        $unit = get_post_meta($p->ID, '_service_price_unit', true) ?: 'booking';
        $owner_id = get_post_meta($p->ID, '_owner_profile_id', true) ?: get_post_meta($p->ID, '_creator_profile_id', true);
        
        $owner_slug = '';
        if ($owner_id) {
            $owner_slug = $wpdb->get_var($wpdb->prepare(
                "SELECT post_name FROM {$wpdb->posts} WHERE ID = %d LIMIT 1",
                $owner_id
            ));
        }
        if (!$owner_slug && $p->post_author > 1) {
            $user = get_userdata($p->post_author);
            if ($user) {
                $owner_slug = $user->user_nicename ?: $user->user_login;
            }
        }

        $cats = wp_get_object_terms($p->ID, 'product_cat', array('fields' => 'names'));
        $types = wp_get_object_terms($p->ID, 'listing_type', array('fields' => 'names'));
        $thumb = get_the_post_thumbnail_url($p->ID, 'large') ?: 'https://musiclinkd.com/assets/img/brand/og-card.png';
        $is_bookable = get_post_meta($p->ID, '_wps_booking', true) === 'yes';

        $data[] = array(
            'id'              => $p->ID,
            'title'           => $p->post_title,
            'slug'            => $p->post_name,
            'price'           => floatval($price),
            'price_formatted' => $price > 0 ? ('₹' . number_format((float) $price)) : 'Custom Quote',
            'unit'            => $unit,
            'category'        => !empty($cats) ? $cats[0] : 'Music Service',
            'listing_type'    => !empty($types) ? $types[0] : '',
            'is_bookable'     => $is_bookable,
            'product_url'     => get_permalink($p->ID),
            'owner_handle'    => $owner_slug,
            'app_url'         => $owner_slug ? ('https://app.musiclinkd.com/@' . $owner_slug) : 'https://app.musiclinkd.com/services',
            'app_booking_url' => $owner_slug ? ('https://app.musiclinkd.com/@' . $owner_slug) : 'https://app.musiclinkd.com/booking',
            'featured_image'  => $thumb,
        );
    }

    return rest_ensure_response(array(
        'count'    => count($data),
        'products' => $data,
    ));
}

/**
 * REST Callback: Get Dokan Studio Vendors for Web App
 */
function musiclinkd_rest_get_studio_vendors(WP_REST_Request $request) {
    global $wpdb;

    $vendors = get_users(array(
        'role__in' => array('seller', 'administrator'),
        'number'   => 100,
    ));

    $data = array();
    foreach ($vendors as $v) {
        $settings = get_user_meta($v->ID, 'dokan_profile_settings', true);
        if (!is_array($settings)) {
            continue;
        }

        $store_name = !empty($settings['store_name']) ? $settings['store_name'] : $v->display_name;
        $username   = $v->user_nicename ?: $v->user_login;

        // Skip root admin
        if ($v->ID === 1 && $username === 'admin') {
            continue;
        }

        // Count rooms
        $room_count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_author = %d AND post_type = 'product' AND post_status = 'publish'",
            $v->ID
        ));

        $avatar_url = 'https://musiclinkd.com/assets/img/brand/og-card.png';
        if (!empty($settings['gravatar'])) {
            $avatar_url = wp_get_attachment_url($settings['gravatar']) ?: $avatar_url;
        }

        $banner_url = 'https://musiclinkd.com/assets/img/brand/og-card.png';
        if (!empty($settings['banner'])) {
            $banner_url = wp_get_attachment_url($settings['banner']) ?: $banner_url;
        }

        $data[] = array(
            'id'           => $v->ID,
            'name'         => $store_name,
            'username'     => $username,
            'store_url'    => home_url('/studio/' . $username . '/'),
            'app_url'      => 'https://app.musiclinkd.com/@' . $username,
            'qr_url'       => 'https://app.musiclinkd.com/identity/q/' . $username,
            'room_count'   => intval($room_count),
            'avatar'       => $avatar_url,
            'banner'       => $banner_url,
            'phone'        => !empty($settings['phone']) ? $settings['phone'] : '',
            'address'      => !empty($settings['address']) ? $settings['address'] : array(),
        );
    }

    return rest_ensure_response(array(
        'count'   => count($data),
        'studios' => $data,
    ));
}

/**
 * -------------------------------------------------------------------------
 * Frontend App Connect Cards & Deep Links for Shop, Directory & Dokan
 * -------------------------------------------------------------------------
 */

// 1. Single WooCommerce Product: Direct App Connect & Booking Box
add_action('woocommerce_single_product_summary', 'musiclinkd_render_wc_app_connect_box', 35);
function musiclinkd_render_wc_app_connect_box() {
    global $product, $post, $wpdb;

    if (!$product) {
        return;
    }

    $prod_id = $product->get_id();
    $owner_id = get_post_meta($prod_id, '_owner_profile_id', true) ?: get_post_meta($prod_id, '_creator_profile_id', true);
    
    $owner_slug = '';
    if ($owner_id) {
        $owner_slug = $wpdb->get_var($wpdb->prepare(
            "SELECT post_name FROM {$wpdb->posts} WHERE ID = %d LIMIT 1",
            $owner_id
        ));
    }
    if (!$owner_slug && $post->post_author > 1) {
        $user = get_userdata($post->post_author);
        if ($user) {
            $owner_slug = $user->user_nicename ?: $user->user_login;
        }
    }

    $app_profile_url = $owner_slug ? ('https://app.musiclinkd.com/@' . $owner_slug) : 'https://app.musiclinkd.com/services';
    $app_qr_url      = $owner_slug ? ('https://app.musiclinkd.com/identity/q/' . $owner_slug) : 'https://app.musiclinkd.com/discover';

    ?>
    <div class="musiclinkd-app-connect-card" style="margin:24px 0 16px 0;padding:20px;background:#FCFCFD;border:1.5px solid #F3F1EC;border-radius:18px;box-shadow:0 4px 16px rgba(0,0,0,0.03);">
        <div style="display:flex;align-items:center;gap:12px;margin-bottom:14px;">
            <div style="display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;border-radius:10px;background:#EA4C89;color:#FFFFFF;font-weight:800;font-size:16px;">
                ⚡
            </div>
            <div>
                <strong style="display:block;font-size:15px;color:#141414;font-family:var(--font-display, inherit);letter-spacing:-0.02em;">Direct Booking & Stems Audition</strong>
                <span style="font-size:12px;color:#71717A;">Direct peer-to-peer agreement · 0% platform fee</span>
            </div>
        </div>
        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;">
            <a href="<?php echo esc_url($app_profile_url); ?>" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;gap:8px;background:#EA4C89;color:#FFFFFF;text-decoration:none;font-size:13px;font-weight:600;padding:10px 20px;border-radius:999px;box-shadow:0 2px 6px rgba(234,76,137,0.3);transition:all 0.2s ease;">
                Open on MusicLinkd App &rarr;
            </a>
            <a href="<?php echo esc_url($app_qr_url); ?>" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;gap:6px;background:#FFFFFF;color:#141414;border:1px solid #E4E4E7;text-decoration:none;font-size:13px;font-weight:500;padding:10px 18px;border-radius:999px;">
                📱 QR Identity Pass
            </a>
        </div>
        <div style="margin-top:12px;font-size:11px;color:#A1A1AA;line-height:1.4;">
            🛡️ 100% Creator Rights Retained ("Your work stays yours"). Settle directly via UPI/Bank transfer with zero intermediary commission.
        </div>
    </div>
    <?php
}

// 2. Single DirectoryWeb Listing: Direct App Connect & Verification Card
add_filter('the_content', 'musiclinkd_append_directory_app_connect_card');
function musiclinkd_append_directory_app_connect_card($content) {
    if (!is_singular('aw_listing') || is_admin()) {
        return $content;
    }

    $post_id = get_the_ID();
    $slug = get_post_field('post_name', $post_id);
    $app_url = 'https://app.musiclinkd.com/@' . $slug;
    $qr_url  = 'https://app.musiclinkd.com/identity/q/' . $slug;

    $card_html  = '<div class="musiclinkd-directory-app-card" style="margin:32px 0 20px 0;padding:24px;background:#FCFCFD;border:1.5px solid #F3F1EC;border-radius:20px;box-shadow:0 6px 20px rgba(0,0,0,0.04);">';
    $card_html .= '<div style="display:flex;align-items:center;gap:12px;margin-bottom:16px;">';
    $card_html .= '<div style="display:inline-flex;align-items:center;justify-content:center;width:40px;height:40px;border-radius:12px;background:#EA4C89;color:#FFFFFF;font-weight:800;font-size:18px;">✓</div>';
    $card_html .= '<div>';
    $card_html .= '<strong style="display:block;font-size:16px;color:#141414;letter-spacing:-0.02em;">Verified MusicLinkd Creator / Studio</strong>';
    $card_html .= '<span style="font-size:13px;color:#71717A;">Direct live messaging, lossless stem auditions, and 0% commission bookings</span>';
    $card_html .= '</div></div>';
    $card_html .= '<div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px;">';
    $card_html .= '<a href="' . esc_url($app_url) . '" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;gap:8px;background:#EA4C89;color:#FFFFFF;text-decoration:none;font-size:14px;font-weight:600;padding:12px 24px;border-radius:999px;box-shadow:0 3px 8px rgba(234,76,137,0.3);">';
    $card_html .= 'Connect on MusicLinkd App &rarr;</a>';
    $card_html .= '<a href="' . esc_url($qr_url) . '" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;gap:6px;background:#FFFFFF;color:#141414;border:1px solid #E4E4E7;text-decoration:none;font-size:13px;font-weight:500;padding:11px 20px;border-radius:999px;">';
    $card_html .= '📱 Instant QR Pass</a>';
    $card_html .= '</div>';
    $card_html .= '<div style="margin-top:14px;font-size:12px;color:#A1A1AA;">';
    $card_html .= '🔒 Safe Collaboration Guarantee · Double-blind verified reviews · Direct artist settlement';
    $card_html .= '</div></div>';

    return $content . $card_html;
}

// 3. Dokan Storefront: Inject Link to Web App Profile in Header
add_action('dokan_store_header_info_fields', 'musiclinkd_dokan_add_app_profile_link', 25);
function musiclinkd_dokan_add_app_profile_link($store_user_id) {
    $user = get_userdata($store_user_id);
    if (!$user) {
        return;
    }
    $username = $user->user_nicename ?: $user->user_login;
    $app_url  = 'https://app.musiclinkd.com/@' . $username;

    ?>
    <li class="dokan-store-app-link" style="margin-top:8px;">
        <a href="<?php echo esc_url($app_url); ?>" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;gap:6px;background:#EA4C89;color:#FFFFFF;padding:6px 16px;border-radius:999px;font-size:12px;font-weight:600;text-decoration:none;box-shadow:0 2px 6px rgba(234,76,137,0.25);">
            🎵 Open in MusicLinkd App &rarr;
        </a>
    </li>
    <?php
}

