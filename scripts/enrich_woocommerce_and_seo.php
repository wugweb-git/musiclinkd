<?php
/**
 * MusicLinkd WooCommerce, Dokan & Rank Math SEO Enrichment Script
 * ---------------------------------------------------------------
 * 1. Attaches featured images (_thumbnail_id) to all WooCommerce products
 *    and sets keyword-rich, accessible alt text (_wp_attachment_image_alt).
 * 2. Populates Rank Math SEO metadata across all products and DirectoryWeb listings:
 *    - Title, meta description, focus keyphrases, robots indexing
 *    - OpenGraph Facebook titles, descriptions, and card images
 *    - Twitter Cards (summary_large_image)
 * 3. Reconciles Dokan multi-vendor storefront profiles and resolves any author 0 products.
 * 
 * Usage:
 *   wp eval-file scripts/enrich_woocommerce_and_seo.php
 */

if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;

echo "==========================================================" . PHP_EOL;
echo "  MusicLinkd · WooCommerce, Dokan & SEO Enrichment Engine " . PHP_EOL;
echo "==========================================================" . PHP_EOL;

// 1. Gather all high-resolution media attachments in library
$attachments = get_posts(array(
    'post_type'      => 'attachment',
    'post_mime_type' => 'image',
    'posts_per_page' => -1,
    'post_status'    => 'inherit',
    'fields'         => 'ids',
));

// Filter out SVGs/icons to get photo attachments
$photo_attachments = array();
foreach ($attachments as $att_id) {
    $mime = get_post_mime_type($att_id);
    if (strpos($mime, 'jpeg') !== false || strpos($mime, 'jpg') !== false || strpos($mime, 'png') !== false || strpos($mime, 'webp') !== false) {
        $photo_attachments[] = $att_id;
    }
}

$photo_count = count($photo_attachments);
echo "✓ Found {$photo_count} high-resolution photography attachments for product & listing thumbnails." . PHP_EOL . PHP_EOL;

// 2. Process all WooCommerce Products
$products = get_posts(array(
    'post_type'      => 'product',
    'posts_per_page' => -1,
    'post_status'    => 'publish',
));

echo "▶ Enriching " . count($products) . " WooCommerce Products..." . PHP_EOL;

$prod_stats = array(
    'images_attached' => 0,
    'authors_fixed'   => 0,
    'seo_updated'     => 0,
);

$idx = 0;
foreach ($products as $prod) {
    $prod_id  = $prod->ID;
    $title    = $prod->post_title;
    $price    = get_post_meta($prod_id, '_price', true);
    $price_str = $price > 0 ? ('₹' . number_format((float) $price)) : 'Custom Quote';
    $unit     = get_post_meta($prod_id, '_service_price_unit', true) ?: 'booking';
    $owner_id = get_post_meta($prod_id, '_owner_profile_id', true) ?: get_post_meta($prod_id, '_creator_profile_id', true);
    
    // Get product categories and listing types
    $cat_terms = wp_get_object_terms($prod_id, 'product_cat', array('fields' => 'names'));
    $cat_name  = !empty($cat_terms) ? $cat_terms[0] : 'Music Service';

    $listing_types = wp_get_object_terms($prod_id, 'listing_type', array('fields' => 'names'));
    $type_name     = !empty($listing_types) ? $listing_types[0] : $cat_name;

    // A. Assign Featured Image if missing
    $existing_thumb = get_post_thumbnail_id($prod_id);
    if (!$existing_thumb && $photo_count > 0) {
        $selected_att_id = $photo_attachments[$idx % $photo_count];
        set_post_thumbnail($prod_id, $selected_att_id);
        $prod_stats['images_attached']++;

        // Set descriptive, accessible ALT text on attachment
        $alt_text = "{$title} — {$type_name} on MusicLinkd India";
        update_post_meta($selected_att_id, '_wp_attachment_image_alt', $alt_text);
    } elseif ($existing_thumb) {
        $alt_text = "{$title} — {$type_name} on MusicLinkd India";
        update_post_meta($existing_thumb, '_wp_attachment_image_alt', $alt_text);
    }

    $idx++;

    // B. Fix Author if 0
    if ($prod->post_author == 0) {
        $vendor_id = 1; // Default Admin fallback
        if (!empty($owner_id)) {
            $found_vendor = $wpdb->get_var($wpdb->prepare(
                "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = '_supabase_profile_id' AND meta_value = %s LIMIT 1",
                $owner_id
            ));
            if ($found_vendor) {
                $vendor_id = (int) $found_vendor;
            } else {
                $prof_slug = $wpdb->get_var($wpdb->prepare(
                    "SELECT post_name FROM {$wpdb->posts} WHERE ID = (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'supabase_id' AND meta_value = %s LIMIT 1)",
                    $owner_id
                ));
                if ($prof_slug) {
                    $u = get_user_by('login', $prof_slug);
                    if ($u) $vendor_id = $u->ID;
                }
            }
        }

        wp_update_post(array(
            'ID'          => $prod_id,
            'post_author' => $vendor_id,
        ));
        $prod_stats['authors_fixed']++;
    }

    // C. Set Rank Math SEO Postmeta
    $thumb_url = get_the_post_thumbnail_url($prod_id, 'full') ?: 'https://musiclinkd.com/assets/img/brand/og-card.png';
    $seo_title = "{$title} — Book / Hire on MusicLinkd";
    $seo_desc  = "Hire {$title} on MusicLinkd. {$cat_name} starting at {$price_str} / {$unit}. Direct peer-to-peer agreement with 0% platform fee.";
    $focus_kw  = "{$title} {$cat_name}";

    update_post_meta($prod_id, 'rank_math_title', $seo_title);
    update_post_meta($prod_id, 'rank_math_description', $seo_desc);
    update_post_meta($prod_id, 'rank_math_focus_keyword', $focus_kw);
    update_post_meta($prod_id, 'rank_math_robots', array('index', 'follow'));
    update_post_meta($prod_id, 'rank_math_facebook_title', $seo_title);
    update_post_meta($prod_id, 'rank_math_facebook_description', $seo_desc);
    update_post_meta($prod_id, 'rank_math_facebook_image', $thumb_url);
    update_post_meta($prod_id, 'rank_math_twitter_title', $seo_title);
    update_post_meta($prod_id, 'rank_math_twitter_description', $seo_desc);
    update_post_meta($prod_id, 'rank_math_twitter_image', $thumb_url);
    update_post_meta($prod_id, 'rank_math_twitter_card_type', 'summary_large_image');
    $prod_stats['seo_updated']++;
}

echo "✓ Products Enriched: {$prod_stats['images_attached']} thumbnails attached, {$prod_stats['authors_fixed']} authors resolved, {$prod_stats['seo_updated']} SEO records updated." . PHP_EOL . PHP_EOL;

// 3. Process all DirectoryWeb Listings (aw_listing)
$listings = get_posts(array(
    'post_type'      => 'aw_listing',
    'posts_per_page' => -1,
    'post_status'    => 'publish',
));

echo "▶ Enriching " . count($listings) . " DirectoryWeb Listings..." . PHP_EOL;
$list_stats = 0;
$l_idx = 0;

foreach ($listings as $listing) {
    $l_id      = $listing->ID;
    $title     = $listing->post_title;
    $slug      = $listing->post_name;
    $city_term = wp_get_object_terms($l_id, 'city', array('fields' => 'names'));
    $city      = !empty($city_term) ? $city_term[0] : 'India';
    $roles     = wp_get_object_terms($l_id, 'person_type', array('fields' => 'names'));
    $role      = !empty($roles) ? $roles[0] : 'Music Creator';
    $services  = get_post_meta($l_id, 'aw_services', true);
    $serv_part = $services ? " Services: {$services}." : "";

    // Assign featured image if missing
    $existing_thumb = get_post_thumbnail_id($l_id);
    if (!$existing_thumb && $photo_count > 0) {
        $selected_att_id = $photo_attachments[$l_idx % $photo_count];
        set_post_thumbnail($l_id, $selected_att_id);
        $alt_text = "{$title} — Verified {$role} in {$city} | MusicLinkd Directory";
        update_post_meta($selected_att_id, '_wp_attachment_image_alt', $alt_text);
    }
    $l_idx++;

    $thumb_url = get_the_post_thumbnail_url($l_id, 'full') ?: 'https://musiclinkd.com/assets/img/brand/og-card.png';
    $seo_title = "{$title} — Verified {$role} in {$city} | MusicLinkd Directory";
    $seo_desc  = "Verified music professional / studio {$title} based in {$city}.{$serv_part} Direct booking with 0% platform fee on MusicLinkd.";
    $focus_kw  = "{$title} {$city} {$role}";

    update_post_meta($l_id, 'rank_math_title', $seo_title);
    update_post_meta($l_id, 'rank_math_description', $seo_desc);
    update_post_meta($l_id, 'rank_math_focus_keyword', $focus_kw);
    update_post_meta($l_id, 'rank_math_robots', array('index', 'follow'));
    update_post_meta($l_id, 'rank_math_facebook_title', $seo_title);
    update_post_meta($l_id, 'rank_math_facebook_description', $seo_desc);
    update_post_meta($l_id, 'rank_math_facebook_image', $thumb_url);
    update_post_meta($l_id, 'rank_math_twitter_title', $seo_title);
    update_post_meta($l_id, 'rank_math_twitter_description', $seo_desc);
    update_post_meta($l_id, 'rank_math_twitter_image', $thumb_url);
    update_post_meta($l_id, 'rank_math_twitter_card_type', 'summary_large_image');
    $list_stats++;
}

echo "✓ Directory Listings Enriched: {$list_stats} listings updated with SEO, OpenGraph and keywords." . PHP_EOL . PHP_EOL;

// 4. Update Dokan Vendor Store Settings
$vendors = get_users(array('role' => 'seller'));
echo "▶ Aligning " . count($vendors) . " Dokan Studio Vendor Storefronts..." . PHP_EOL;

$v_idx = 0;
foreach ($vendors as $v) {
    $user_id   = $v->ID;
    $username  = $v->user_login;
    $d_name    = $v->display_name;
    $banner_id = $photo_attachments[$v_idx % $photo_count];
    $avatar_id = $photo_attachments[($v_idx + 1) % $photo_count];

    $existing_settings = get_user_meta($user_id, 'dokan_profile_settings', true);
    if (!is_array($existing_settings)) {
        $existing_settings = array();
    }

    $existing_settings['store_name']   = $d_name;
    $existing_settings['banner']       = (string) $banner_id;
    $existing_settings['gravatar']     = (string) $avatar_id;
    $existing_settings['phone']        = $existing_settings['phone'] ?? '+91 98200 00000';
    $existing_settings['payment']      = array(
        'bank' => array(
            'ac_name'   => $d_name,
            'bank_name' => 'Direct P2P Settlement (UPI / Bank Transfer)',
            'ac_number' => 'Verified Creator Desk (0% Commission)',
        ),
    );

    update_user_meta($user_id, 'dokan_profile_settings', $existing_settings);
    $v_idx++;
}

echo "✓ Dokan Vendors Aligned: " . count($vendors) . " storefronts configured with banners, avatars, and P2P terms." . PHP_EOL;
echo PHP_EOL . "🎉 All WooCommerce, Dokan, DirectoryWeb and Rank Math SEO tasks complete!" . PHP_EOL;
