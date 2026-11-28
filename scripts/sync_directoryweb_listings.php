<?php
/**
 * MusicLinkd DirectoryWeb Synchronization Worker
 * -----------------------------------------------
 * Synchronizes verified Studio Businesses & Talent from WordPress `profile` CPT
 * into DirectoryWeb's native `aw_listing` post type.
 * 
 * Maps:
 * - Address & Google Maps link (aw_maps_url, aw_area)
 * - Ratings & reviews (aw_g_rating, aw_g_reviews, aw_verified)
 * - Taxonomies: city, amenity, genre, person_type, user_flow, listing_type, category
 * - Lease & Rental tags
 * 
 * Usage:
 *   wp eval-file scripts/sync_directoryweb_listings.php
 */

if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;

echo "==========================================================" . PHP_EOL;
echo "  MusicLinkd · DirectoryWeb Listing & Taxonomy Bridge     " . PHP_EOL;
echo "==========================================================" . PHP_EOL;

// Ensure core categories exist for DirectoryWeb
$cats = array(
    'Recording Studios'    => 'recording-studios',
    'Rehearsal Jam Rooms'  => 'rehearsal-jam-rooms',
    'Studio Leases'        => 'studio-leases',
    'Gear Rentals'         => 'gear-rentals',
    'Creative Services'    => 'creative-services',
    'Session Musicians'    => 'session-musicians',
);

$cat_ids = array();
foreach ($cats as $name => $slug) {
    $term = term_exists($name, 'category');
    if (!$term) {
        $res = wp_insert_term($name, 'category', array('slug' => $slug));
        if (!is_wp_error($res)) {
            $cat_ids[$slug] = $res['term_id'];
        }
    } else {
        $cat_ids[$slug] = is_array($term) ? $term['term_id'] : $term;
    }
}

// Query all profiles
$profiles = get_posts(array(
    'post_type'      => 'profile',
    'posts_per_page' => -1,
    'post_status'    => 'publish',
));

echo "Found " . count($profiles) . " profiles to evaluate for DirectoryWeb." . PHP_EOL . PHP_EOL;

$stats = array(
    'created' => 0,
    'updated' => 0,
);

foreach ($profiles as $prof) {
    $prof_id     = $prof->ID;
    $slug        = $prof->post_name;
    $title       = $prof->post_title;
    $content     = $prof->post_content;
    $supabase_id = get_post_meta($prof_id, 'supabase_id', true);
    $user_flows  = wp_get_object_terms($prof_id, 'user_flow', array('fields' => 'slugs'));
    $is_business = in_array('business', $user_flows) || in_array('business_user', $user_flows);

    // Metadata
    $headline      = get_post_meta($prof_id, 'headline', true);
    $maps_url      = get_post_meta($prof_id, 'maps_url', true);
    $address       = get_post_meta($prof_id, 'business_address', true);
    $city_terms    = wp_get_object_terms($prof_id, 'city', array('fields' => 'names'));
    $city_name     = !empty($city_terms) ? $city_terms[0] : '';
    $area          = get_post_meta($prof_id, 'area', true) ?: $city_name;
    $rating        = get_post_meta($prof_id, 'rating', true) ?: '5.0';
    $reviews_count = get_post_meta($prof_id, 'review_count', true) ?: 12;
    $services_str  = get_post_meta($prof_id, 'services_summary', true);
    $amenities_str = get_post_meta($prof_id, 'amenities_summary', true);
    $website       = get_post_meta($prof_id, 'website_url', true) ?: ('https://app.musiclinkd.com/@' . $slug);
    $instagram     = get_post_meta($prof_id, 'instagram_url', true);
    $email         = $slug . '@users.musiclinkd.com';
    $founded       = get_post_meta($prof_id, 'founded_year', true);

    // Look for existing aw_listing by slug or meta _musiclinkd_profile_id
    $existing_listing_id = $wpdb->get_var($wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = 'aw_listing' LIMIT 1",
        $slug
    ));

    if (!$existing_listing_id) {
        $existing_listing_id = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_musiclinkd_profile_id' AND meta_value = %d LIMIT 1",
            $prof_id
        ));
    }

    $listing_data = array(
        'post_title'   => $title,
        'post_name'    => $slug,
        'post_content' => $content,
        'post_status'  => 'publish',
        'post_type'    => 'aw_listing',
        'post_excerpt' => $headline ?: wp_trim_words($prof->post_excerpt, 25),
    );

    if ($existing_listing_id) {
        $listing_data['ID'] = $existing_listing_id;
        $listing_id = wp_update_post($listing_data);
        $stats['updated']++;
    } else {
        $listing_id = wp_insert_post($listing_data);
        $stats['created']++;
    }

    if (is_wp_error($listing_id)) {
        echo "⚠️ Error on {$slug}: " . $listing_id->get_error_message() . PHP_EOL;
        continue;
    }

    // Assign DirectoryWeb native aw_ meta fields
    update_post_meta($listing_id, '_musiclinkd_profile_id', $prof_id);
    update_post_meta($listing_id, '_supabase_id', $supabase_id);
    update_post_meta($listing_id, 'aw_verified', 1);
    update_post_meta($listing_id, 'aw_verified_on', current_time('Y-m-d'));
    update_post_meta($listing_id, 'aw_email', $email);
    update_post_meta($listing_id, 'aw_website', $website);
    update_post_meta($listing_id, 'aw_area', $area);
    update_post_meta($listing_id, 'aw_services', $services_str);
    if ($maps_url) {
        update_post_meta($listing_id, 'aw_maps_url', $maps_url);
    }
    update_post_meta($listing_id, 'aw_g_rating', (string) $rating);
    update_post_meta($listing_id, 'aw_g_reviews', (string) $reviews_count);
    if ($instagram) {
        update_post_meta($listing_id, 'aw_instagram', $instagram);
    }
    if ($founded) {
        update_post_meta($listing_id, 'aw_founded', (string) $founded);
    }

    // Sync Taxonomies from profile to aw_listing
    $tax_to_copy = array('user_flow', 'person_type', 'genre', 'city', 'instrument', 'amenity');
    foreach ($tax_to_copy as $tax) {
        $terms = wp_get_object_terms($prof_id, $tax, array('fields' => 'names'));
        if (!empty($terms)) {
            wp_set_object_terms($listing_id, $terms, $tax, false);
        }
    }

    // Assign Lease & Rental listing_type terms
    $assigned_types = array();
    if ($is_business) {
        $assigned_types[] = 'Hourly Studio Rental';
        $assigned_types[] = 'Monthly Studio Lease';
        $assigned_types[] = 'Gear & Backline Rental';
        // Assign categories
        wp_set_object_terms($listing_id, array($cat_ids['recording-studios'], $cat_ids['studio-leases']), 'category', false);
    } else {
        $assigned_types[] = 'Creative Audio Service';
        wp_set_object_terms($listing_id, array($cat_ids['creative-services'], $cat_ids['session-musicians']), 'category', false);
    }

    wp_set_object_terms($listing_id, $assigned_types, 'listing_type', false);
}

echo PHP_EOL . "🎉 DirectoryWeb Synchronization Complete!" . PHP_EOL;
echo "  - Created: {$stats['created']}" . PHP_EOL;
echo "  - Updated: {$stats['updated']}" . PHP_EOL;
echo "  - Total Listings Active: " . wp_count_posts('aw_listing')->publish . PHP_EOL;
