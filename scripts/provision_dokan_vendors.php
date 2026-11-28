<?php
/**
 * MusicLinkd Dokan Vendor Provisioning Script
 * -------------------------------------------
 * Provisions Dokan multi-vendor accounts (WordPress role: seller) for all 45 studio
 * businesses registered in the system.
 * 
 * Sets 0% commission, store settings, Google Maps location, and reassigns authorship
 * of bookable studio rooms and services in WooCommerce so each studio has full ownership
 * of their catalog in the Dokan dashboard (https://musiclinkd.com/studio/).
 * 
 * Usage:
 *   wp eval-file scripts/provision_dokan_vendors.php
 */

if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;

// Elevate session to Admin (User ID 1) for full capability handling
wp_set_current_user(1);

echo "==========================================================" . PHP_EOL;
echo "  MusicLinkd · Provisioning Dokan Studio Vendor Accounts  " . PHP_EOL;
echo "==========================================================" . PHP_EOL;

// 1. Fetch all Business Profiles from WordPress CPT
$args = array(
    'post_type'      => 'profile',
    'posts_per_page' => -1,
    'post_status'    => 'publish',
    'tax_query'      => array(
        array(
            'taxonomy' => 'user_flow',
            'field'    => 'slug',
            'terms'    => array('business', 'business_user'),
        ),
    ),
);

$query = new WP_Query($args);
$total = $query->found_posts;
echo "Found {$total} business profiles to process." . PHP_EOL . PHP_EOL;

$stats = array(
    'created'          => 0,
    'existing'         => 0,
    'rooms_linked'     => 0,
    'services_linked'  => 0,
    'crm_synced'       => 0,
    'errors'           => array(),
);

foreach ($query->posts as $post) {
    $post_id          = $post->ID;
    $slug             = $post->post_name;
    $display_name     = $post->post_title;
    $supabase_id      = get_post_meta($post_id, 'supabase_id', true);
    $maps_url         = get_post_meta($post_id, 'maps_url', true);
    $business_address = get_post_meta($post_id, 'business_address', true);
    $operating_hours  = get_post_meta($post_id, 'operating_hours', true) ?: '09:00 - 23:00';

    // Get City taxonomy
    $city_terms = wp_get_post_terms($post_id, 'city', array('fields' => 'names'));
    $city       = !empty($city_terms) ? $city_terms[0] : 'Mumbai';

    // Lookup real email from FluentCRM if available
    $email = '';
    if (!empty($supabase_id)) {
        $sub_id = $wpdb->get_var($wpdb->prepare(
            "SELECT subscriber_id FROM {$wpdb->prefix}fc_subscriber_meta WHERE `key` = 'supabase_uuid' AND value = %s LIMIT 1",
            $supabase_id
        ));
        if ($sub_id) {
            $email = $wpdb->get_var($wpdb->prepare(
                "SELECT email FROM {$wpdb->prefix}fc_subscribers WHERE id = %d LIMIT 1",
                $sub_id
            ));
        }
    }

    if (empty($email)) {
        $email = $slug . '@users.musiclinkd.com';
    }

    echo "▶ Processing: {$display_name} (@{$slug})" . PHP_EOL;

    // Check if user already exists by username or supabase_profile_id
    $user = get_user_by('login', $slug);
    if (!$user && !empty($supabase_id)) {
        $existing_user_id = $wpdb->get_var($wpdb->prepare(
            "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = '_supabase_profile_id' AND meta_value = %s LIMIT 1",
            $supabase_id
        ));
        if ($existing_user_id) {
            $user = get_user_by('id', $existing_user_id);
        }
    }

    $vendor_id = 0;
    if ($user) {
        $vendor_id = $user->ID;
        $user->set_role('seller');
        echo "  - Existing WP User found (ID: {$vendor_id}). Ensured 'seller' role." . PHP_EOL;
        $stats['existing']++;
    } else {
        // Create vendor via Dokan
        $vendor_data = array(
            'user_login'            => $slug,
            'user_nicename'         => $slug,
            'display_name'          => $display_name,
            'email'                 => $email,
            'store_name'            => $display_name,
            'enabled'               => true,
            'trusted'               => true,
            'admin_commission_type' => 'fixed',
            'admin_commission'      => 0,
            'admin_additional_fee'  => 0,
            'notify_vendor'         => false,
            'location'              => $maps_url,
            'address'               => array(
                'street_1' => $business_address,
                'street_2' => '',
                'city'     => $city,
                'zip'      => '',
                'country'  => 'IN',
                'state'    => 'MH',
            ),
        );

        $vendor_obj = dokan()->vendor->create($vendor_data);
        if (is_wp_error($vendor_obj)) {
            echo "  ⚠️ Dokan create failed: " . $vendor_obj->get_error_message() . ". Falling back to wp_insert_user." . PHP_EOL;
            $vendor_id = wp_insert_user(array(
                'user_login'   => $slug,
                'user_nicename'=> $slug,
                'display_name' => $display_name,
                'user_email'   => $email,
                'user_pass'    => wp_generate_password(24, true, true),
                'role'         => 'seller',
            ));

            if (is_wp_error($vendor_id)) {
                echo "  ❌ Failed to create user: " . $vendor_id->get_error_message() . PHP_EOL;
                $stats['errors'][] = "{$slug}: " . $vendor_id->get_error_message();
                continue;
            }
        } else {
            $vendor_id = $vendor_obj->get_id();
        }

        echo "  ✓ Created Dokan Vendor User (ID: {$vendor_id})." . PHP_EOL;
        $stats['created']++;
    }

    // Configure Dokan Vendor Settings
    update_user_meta($vendor_id, '_supabase_profile_id', $supabase_id);
    update_user_meta($vendor_id, 'dokan_enable_selling', 'yes');
    update_user_meta($vendor_id, 'dokan_publishing', 'yes');
    update_user_meta($vendor_id, 'dokan_admin_percentage', 0);
    update_user_meta($vendor_id, 'dokan_admin_percentage_type', 'fixed');
    update_user_meta($vendor_id, 'dokan_admin_additional_fee', 0);
    update_user_meta($vendor_id, 'dokan_store_name', $display_name);

    $store_settings = array(
        'store_name'              => $display_name,
        'store_slug'              => $slug,
        'social'                  => array(),
        'payment'                 => array(
            'paypal' => array('email' => ''),
            'bank'   => array(),
        ),
        'phone'                   => '',
        'show_email'              => 'no',
        'address'                 => array(
            'street_1' => $business_address,
            'street_2' => '',
            'city'     => $city,
            'zip'      => '',
            'country'  => 'IN',
            'state'    => 'MH',
        ),
        'location'                => $maps_url,
        'find_address'            => $business_address,
        'dokan_geo_address'       => $business_address,
        'banner'                  => 0,
        'icon'                    => '',
        'gravatar'                => 0,
        'enable_tnc'              => 'off',
        'store_tnc'               => '',
        'show_min_order_discount' => 'no',
        'store_seo'               => array(),
        'dokan_store_time'        => array(
            'operating_hours' => $operating_hours,
        ),
    );
    update_user_meta($vendor_id, 'dokan_profile_settings', $store_settings);

    // 2. Link WooCommerce Bookable Rooms to this Vendor
    if (!empty($supabase_id)) {
        $rooms = $wpdb->get_col($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_owner_profile_id' AND meta_value = %s",
            $supabase_id
        ));

        if (!empty($rooms)) {
            foreach ($rooms as $room_id) {
                $wpdb->update($wpdb->posts, array('post_author' => $vendor_id), array('ID' => $room_id));
                update_post_meta($room_id, '_dokan_vendor_id', $vendor_id);
                $stats['rooms_linked']++;
            }
            echo "  - Assigned " . count($rooms) . " bookable studio room(s) to vendor." . PHP_EOL;
        }

        // Link any Creative Services offered by this studio
        $services = $wpdb->get_col($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_creator_profile_id' AND meta_value = %s",
            $supabase_id
        ));

        if (!empty($services)) {
            foreach ($services as $service_id) {
                $wpdb->update($wpdb->posts, array('post_author' => $vendor_id), array('ID' => $service_id));
                update_post_meta($service_id, '_dokan_vendor_id', $vendor_id);
                $stats['services_linked']++;
            }
            echo "  - Assigned " . count($services) . " service(s) to vendor." . PHP_EOL;
        }
    }

    // 3. Update Profile CPT Post Meta
    $store_url = 'https://musiclinkd.com/studio/' . $slug;
    update_post_meta($post_id, '_dokan_vendor_id', $vendor_id);
    update_post_meta($post_id, 'dokan_store_url', $store_url);

    // 4. Update FluentCRM Subscriber Meta
    if (!empty($supabase_id)) {
        $sub_id = $wpdb->get_var($wpdb->prepare(
            "SELECT subscriber_id FROM {$wpdb->prefix}fc_subscriber_meta WHERE `key` = 'supabase_uuid' AND value = %s LIMIT 1",
            $supabase_id
        ));

        if ($sub_id) {
            // Update or insert dokan_vendor_id
            $existing_meta = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}fc_subscriber_meta WHERE subscriber_id = %d AND `key` = 'dokan_vendor_id' LIMIT 1",
                $sub_id
            ));
            if ($existing_meta) {
                $wpdb->update(
                    $wpdb->prefix . 'fc_subscriber_meta',
                    array('value' => $vendor_id, 'updated_at' => current_time('mysql', 1)),
                    array('id' => $existing_meta)
                );
            } else {
                $wpdb->insert(
                    $wpdb->prefix . 'fc_subscriber_meta',
                    array(
                        'subscriber_id' => $sub_id,
                        'key'           => 'dokan_vendor_id',
                        'value'         => $vendor_id,
                        'created_at'    => current_time('mysql', 1),
                        'updated_at'    => current_time('mysql', 1),
                    )
                );
            }

            // Update or insert dokan_store_url
            $existing_url = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}fc_subscriber_meta WHERE subscriber_id = %d AND `key` = 'dokan_store_url' LIMIT 1",
                $sub_id
            ));
            if ($existing_url) {
                $wpdb->update(
                    $wpdb->prefix . 'fc_subscriber_meta',
                    array('value' => $store_url, 'updated_at' => current_time('mysql', 1)),
                    array('id' => $existing_url)
                );
            } else {
                $wpdb->insert(
                    $wpdb->prefix . 'fc_subscriber_meta',
                    array(
                        'subscriber_id' => $sub_id,
                        'key'           => 'dokan_store_url',
                        'value'         => $store_url,
                        'created_at'    => current_time('mysql', 1),
                        'updated_at'    => current_time('mysql', 1),
                    )
                );
            }
            $stats['crm_synced']++;
        }
    }
}

echo PHP_EOL . "==========================================================" . PHP_EOL;
echo "  Dokan Vendor Provisioning Complete!                    " . PHP_EOL;
echo "==========================================================" . PHP_EOL;
echo "Total Business Profiles Processed: {$total}" . PHP_EOL;
echo "New Vendors Created:              {$stats['created']}" . PHP_EOL;
echo "Existing Vendors Updated:         {$stats['existing']}" . PHP_EOL;
echo "Studio Rooms Assigned to Vendors: {$stats['rooms_linked']}" . PHP_EOL;
echo "Services Assigned to Vendors:     {$stats['services_linked']}" . PHP_EOL;
echo "FluentCRM Contacts Enriched:      {$stats['crm_synced']}" . PHP_EOL;
if (!empty($stats['errors'])) {
    echo "Errors encountered: " . count($stats['errors']) . PHP_EOL;
    print_r($stats['errors']);
}
echo "==========================================================" . PHP_EOL;
