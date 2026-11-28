<?php
/**
 * MusicLinkd — Rank Math SEO, Google Site Kit & GTM / GA4 Event Layer.
 *
 * 1. Rank Math Filters:
 *    - Custom page titles, meta descriptions, canonical URLs, and robots indexing.
 *    - Injects MusicOrganization JSON-LD structured data into Rank Math's @graph.
 *    - Injects focused keyphrases and focused keyword tags.
 * 2. Google Site Kit Integration:
 *    - Configures cross-domain tracking linker between musiclinkd.com and app.musiclinkd.com.
 * 3. GTM & GA4 Event Tracking:
 *    - Tracks app handoffs (clicks to https://app.musiclinkd.com).
 *    - Tracks CTA button clicks, Fluent Forms waitlist conversions, and social interactions.
 *    - Provides a standardized event bus (musiclinkd:track).
 * 4. AI Search & LLMs Discovery:
 *    - Dynamically serves /llms.txt for AI crawlers and LLM search agents.
 *
 * @package MusicLinkd
 */

if (!defined('ABSPATH')) {
    exit;
}

class MusicLinkd_SEO_Analytics {

    /**
     * Initialize all SEO, Rank Math, Site Kit, and Analytics hooks.
     */
    public static function init() {
        // Rank Math Metadata & Schema Filters
        add_filter('rank_math/frontend/title', array(__CLASS__, 'filter_rank_math_title'), 20);
        add_filter('rank_math/frontend/description', array(__CLASS__, 'filter_rank_math_description'), 20);
        add_filter('rank_math/frontend/canonical', array(__CLASS__, 'filter_rank_math_canonical'), 20);
        add_filter('rank_math/frontend/robots', array(__CLASS__, 'filter_rank_math_robots'), 20);
        add_filter('rank_math/json_ld', array(__CLASS__, 'enrich_rank_math_json_ld'), 20, 2);
        add_filter('rank_math/focus_keyword', array(__CLASS__, 'filter_rank_math_focus_keyword'), 20);

        // Google Site Kit Cross-Domain Linker
        add_filter('googlesitekit_gtag_opt', array(__CLASS__, 'filter_sitekit_gtag_options'), 20);

        // HTML Head: AI Discovery (llms.txt) & Focused Meta Keywords
        add_action('wp_head', array(__CLASS__, 'render_seo_and_ai_head'), 5);

        // Dynamic /llms.txt Virtual Route
        add_action('template_redirect', array(__CLASS__, 'maybe_serve_llms_txt'), 1);

        // Rank Math Sitemap Hooks: Map Web App & Ecosystem Sitemaps
        add_filter('rank_math/sitemap/index', array(__CLASS__, 'filter_rank_math_sitemap_index'), 20);
        add_action('template_redirect', array(__CLASS__, 'maybe_serve_virtual_sitemaps'), 1);
        add_filter('robots_txt', array(__CLASS__, 'filter_robots_txt'), 99);

        // Footer: Google Tag Manager & GA4 dataLayer event listeners
        add_action('wp_footer', array(__CLASS__, 'render_datalayer_events'), 99);
    }

    /**
     * Google Site Kit Tag Options: Link domains between marketing website and mobile web app.
     */
    public static function filter_sitekit_gtag_options($gtag_opts) {
        if (!is_array($gtag_opts)) {
            $gtag_opts = array();
        }
        $gtag_opts['linker'] = array(
            'domains'        => array('musiclinkd.com', 'app.musiclinkd.com'),
            'decorate_forms' => true,
        );
        return $gtag_opts;
    }

    /**
     * Canonical Route Metadata Map for MusicLinkd core slugs.
     *
     * @return array<string, array<string, string>>
     */
    public static function get_route_seo_catalog() {
        return array(
            'home' => array(
                'title'          => 'MusicLinkd — India’s Professional Music Network · Talent, Studios & Gigs',
                'description'    => 'India’s premier professional ecosystem for music talent, recording studios, session musicians, producers, and venues. 0% platform fee, verified identity pass, and escrow protection.',
                'canonical'      => 'https://musiclinkd.com/',
                'focus_keyword'  => 'music talent network India',
                'keywords'       => 'music talent network India, hire session musicians India, recording studios Mumbai, music producers Bangalore, artist booking India, music collaboration platform',
            ),
            'features' => array(
                'title'          => 'Platform Features — Multi-Track Stems, QR Identity & Studio Desk | MusicLinkd',
                'description'    => 'Explore MusicLinkd’s integrated creator suite: lossless multi-track stems player, dynamic QR identity passes, verified ratings, and double-blind escrow agreements.',
                'canonical'      => 'https://musiclinkd.com/features/',
                'focus_keyword'  => 'music collaboration tools India',
                'keywords'       => 'music collaboration tools, lossless stems player, audio stem sharing, artist QR identity pass, music contract escrow',
            ),
            'how-it-works' => array(
                'title'          => 'How It Works — Step-by-Step for Talent, Studios & Clients | MusicLinkd',
                'description'    => 'Learn how musicians get booked, studios rent rooms, and clients hire vetted audio talent in India with zero commission and instant payouts.',
                'canonical'      => 'https://musiclinkd.com/how-it-works/',
                'focus_keyword'  => 'hire session musicians India',
                'keywords'       => 'how to hire musicians India, book recording studio India, session artist workflow, music gigs India',
            ),
            'pricing' => array(
                'title'          => 'Fair Pricing & 0% Platform Fees — Your Work Stays Yours | MusicLinkd',
                'description'    => 'Transparent, creator-first pricing. 0% commission on peer-to-peer bookings. Studio desk subscriptions and talent tier breakdowns.',
                'canonical'      => 'https://musiclinkd.com/pricing/',
                'focus_keyword'  => 'music production rates India',
                'keywords'       => 'recording studio rates India, session musician pricing, music production fees, zero commission music platform',
            ),
            'faq' => array(
                'title'          => 'Frequently Asked Questions — Accounts, Verification & Bookings | MusicLinkd',
                'description'    => 'Answers to common questions about artist verification, booking agreements, direct UPI payouts, stem security, and studio management.',
                'canonical'      => 'https://musiclinkd.com/faq/',
                'focus_keyword'  => 'musiclinkd faq verification',
                'keywords'       => 'musiclinkd faq, artist verification India, studio booking cancellation, music escrow India',
            ),
            'safety' => array(
                'title'          => 'Trust, Safety & Creator Rights Guarantee — Your Work Stays Yours | MusicLinkd',
                'description'    => 'Our ironclad creator rights guarantee: you retain 100% of your copyright, master rights, and royalties. Double-blind verified reviews prevent retaliation.',
                'canonical'      => 'https://musiclinkd.com/safety/',
                'focus_keyword'  => 'music rights guarantee India',
                'keywords'       => 'music copyright protection India, artist rights guarantee, double-blind reviews music, safe music bookings',
            ),
            'about' => array(
                'title'          => 'About MusicLinkd — Building India’s Music Industry Infrastructure',
                'description'    => 'Our mission is to eliminate middlemen, unify fragmented music directories, and provide every music professional in India a verified digital identity.',
                'canonical'      => 'https://musiclinkd.com/about/',
                'focus_keyword'  => 'music industry platform India',
                'keywords'       => 'about MusicLinkd, Indian music industry startup, music tech India, creator economy music',
            ),
            'help' => array(
                'title'          => 'Help Centre & Creator Guides — Master Your Profile & Bookings | MusicLinkd',
                'description'    => 'Knowledge base, deep guides, and practical playbooks for setting rates, optimizing your stems portfolio, and booking clients on MusicLinkd.',
                'canonical'      => 'https://musiclinkd.com/help/',
                'focus_keyword'  => 'musiclinkd creator guides',
                'keywords'       => 'musiclinkd help center, musician profile guide, how to price music services, studio management guide',
            ),
            'contact' => array(
                'title'          => 'Contact Creator Desk & Studio Support | MusicLinkd',
                'description'    => 'Get in touch with the MusicLinkd team for studio onboarding, enterprise partnerships, or creator desk assistance. Fast 24-hour response.',
                'canonical'      => 'https://musiclinkd.com/contact/',
                'focus_keyword'  => 'contact musiclinkd',
                'keywords'       => 'contact MusicLinkd, music industry partnerships, studio support India, artist desk support',
            ),
            'privacy' => array(
                'title'          => 'Privacy Policy — Privacy First & Creator Data Ownership | MusicLinkd',
                'description'    => 'How MusicLinkd protects your personal information, contact credentials, and session files. We never sell your data.',
                'canonical'      => 'https://musiclinkd.com/privacy/',
                'focus_keyword'  => 'musiclinkd privacy policy',
                'keywords'       => 'MusicLinkd privacy policy, creator data privacy, session file security',
            ),
            'terms' => array(
                'title'          => 'Terms of Service — Creator Agreements & Escrow Protocols | MusicLinkd',
                'description'    => 'The terms governing the MusicLinkd platform, verified identity QR codes, peer-to-peer bookings, and community conduct.',
                'canonical'      => 'https://musiclinkd.com/terms/',
                'focus_keyword'  => 'musiclinkd terms of service',
                'keywords'       => 'MusicLinkd terms, music booking contract terms, platform terms India',
            ),
            'cookies' => array(
                'title'          => 'Cookie Policy — Essential Cookies & Transparency | MusicLinkd',
                'description'    => 'Details on our minimal use of essential authentication cookies and privacy-respecting analytics.',
                'canonical'      => 'https://musiclinkd.com/cookies/',
                'focus_keyword'  => 'musiclinkd cookie policy',
                'keywords'       => 'MusicLinkd cookies, session cookies, tracking policy',
            ),
            'profile-that-gets-booked' => array(
                'title'          => 'How to Build a Music Profile That Gets Booked | MusicLinkd Guide',
                'description'    => 'Step-by-step guide to setting up your verified artist profile, selecting primary roles, uploading multi-track stems, and attracting paying clients in India.',
                'canonical'      => 'https://musiclinkd.com/profile-that-gets-booked/',
                'focus_keyword'  => 'musician profile guide',
                'keywords'       => 'musician profile optimization, artist portfolio tips, hire session musicians India, music profile checklist, audio portfolio stems',
            ),
            'pricing-your-first-service' => array(
                'title'          => 'Pricing Your First Music Service — Complete Guide | MusicLinkd',
                'description'    => 'Learn how to price session recording, vocal delivery, mixing, and mastering in INR. Transparent rate recommendations and hourly benchmarks for musicians in India.',
                'canonical'      => 'https://musiclinkd.com/pricing-your-first-service/',
                'focus_keyword'  => 'how to price music services',
                'keywords'       => 'session musician rates India, music production pricing, sound engineer rates, studio hourly rates, music service rate card',
            ),
            'how-verification-works' => array(
                'title'          => 'How Verification Works — Blue Badges & Verified Identity | MusicLinkd',
                'description'    => 'Understand the MusicLinkd verification process: government ID checks, credited discography validation, and verified pro badges for artists and studios.',
                'canonical'      => 'https://musiclinkd.com/how-verification-works/',
                'focus_keyword'  => 'musiclinkd verification',
                'keywords'       => 'musician verification India, verified artist badge, audio professional credentials, blue tick musician, studio verification',
            ),
            'booking-policies-explained' => array(
                'title'          => 'Booking Policies & Escrow Protection Explained | MusicLinkd',
                'description'    => 'How bookings work on MusicLinkd: session reservations, calendar locks, milestone agreements, cancellation terms, and dispute resolution for musicians.',
                'canonical'      => 'https://musiclinkd.com/booking-policies-explained/',
                'focus_keyword'  => 'music booking policies India',
                'keywords'       => 'music booking contract, studio cancellation policy, session musician agreement, escrow music booking, double booking protection',
            ),
            'review-policy' => array(
                'title'          => 'Review Policy & Double-Blind Feedback Protocol | MusicLinkd',
                'description'    => 'How our double-blind verified review protocol works. Unbiased feedback published only when both parties submit, preventing client or artist retaliation.',
                'canonical'      => 'https://musiclinkd.com/review-policy/',
                'focus_keyword'  => 'double blind music reviews',
                'keywords'       => 'double blind reviews, authentic creator ratings, verified music reviews, client feedback music, fair reputation music',
            ),
            'community-guidelines' => array(
                'title'          => 'Community Guidelines & Professional Standards | MusicLinkd',
                'description'    => 'Our community code of conduct: mutual respect, professional communication, copyright integrity, and zero tolerance for harassment across the Indian music network.',
                'canonical'      => 'https://musiclinkd.com/community-guidelines/',
                'focus_keyword'  => 'musiclinkd community guidelines',
                'keywords'       => 'music community standards, creator conduct policy, safe music collaboration, copyright ethics, professional musician conduct',
            ),
            'whats-new' => array(
                'title'          => 'What’s New in MusicLinkd — Release Notes & Feature Updates',
                'description'    => 'Latest updates to the MusicLinkd creator OS: multi-track stem audio player, digital NFC/QR passes, studio desk management, and PWA mobile enhancements.',
                'canonical'      => 'https://musiclinkd.com/whats-new/',
                'focus_keyword'  => 'musiclinkd updates',
                'keywords'       => 'musiclinkd release notes, music tech changelog, stems player update, new music collaboration tools, studio software updates',
            ),
        );
    }

    /**
     * Resolve the current route key.
     */
    public static function get_current_route_key() {
        if (is_front_page() || is_home()) {
            return 'home';
        }
        $slug = get_post_field('post_name', get_queried_object_id());
        $catalog = self::get_route_seo_catalog();
        if (isset($catalog[$slug])) {
            return $slug;
        }
        return '';
    }

    public static function filter_rank_math_title($title) {
        $key = self::get_current_route_key();
        $catalog = self::get_route_seo_catalog();
        if ($key && !empty($catalog[$key]['title'])) {
            return $catalog[$key]['title'];
        }

        if (is_singular('product')) {
            $post = get_queried_object();
            if ($post) {
                return esc_html($post->post_title) . ' — Hire & Book on MusicLinkd';
            }
        }
        if (is_singular('aw_listing')) {
            $post = get_queried_object();
            if ($post) {
                $cities = wp_get_object_terms($post->ID, 'city', array('fields' => 'names'));
                $city = !empty($cities) ? (' in ' . $cities[0]) : ' in India';
                $roles = wp_get_object_terms($post->ID, 'person_type', array('fields' => 'names'));
                $role = !empty($roles) ? (' — Verified ' . $roles[0]) : '';
                return esc_html($post->post_title) . $role . $city . ' | MusicLinkd Directory';
            }
        }
        if (is_singular('profile')) {
            $post = get_queried_object();
            if ($post) {
                $headline = get_post_meta($post->ID, 'headline', true);
                $sub = $headline ? (' — ' . $headline) : '';
                return esc_html($post->post_title) . $sub . ' | MusicLinkd';
            }
        }
        if (is_post_type_archive('aw_listing')) {
            return 'Music Directory — Verified Studios, Session Musicians & Engineers | MusicLinkd';
        }
        if (function_exists('is_shop') && is_shop()) {
            return 'Music Services & Studio Rentals Marketplace | MusicLinkd';
        }

        return $title;
    }

    public static function filter_rank_math_description($description) {
        $key = self::get_current_route_key();
        $catalog = self::get_route_seo_catalog();
        if ($key && !empty($catalog[$key]['description'])) {
            return $catalog[$key]['description'];
        }

        if (is_singular('product')) {
            $post = get_queried_object();
            if ($post) {
                $price = get_post_meta($post->ID, '_price', true);
                $price_str = $price > 0 ? ('₹' . number_format((float) $price)) : 'Custom Quote';
                $unit = get_post_meta($post->ID, '_service_price_unit', true) ?: 'booking';
                $cats = wp_get_object_terms($post->ID, 'product_cat', array('fields' => 'names'));
                $cat = !empty($cats) ? $cats[0] : 'Music Service';
                $summary = wp_trim_words(strip_shortcodes(strip_tags($post->post_content)), 25);
                return esc_html("Hire {$post->post_title} on MusicLinkd. {$cat} starting at {$price_str} / {$unit}. {$summary} Direct peer-to-peer agreement with 0% platform fee.");
            }
        }
        if (is_singular('aw_listing')) {
            $post = get_queried_object();
            if ($post) {
                $cities = wp_get_object_terms($post->ID, 'city', array('fields' => 'names'));
                $city = !empty($cities) ? $cities[0] : 'India';
                $services = get_post_meta($post->ID, 'aw_services', true);
                $serv_str = $services ? (' Offering: ' . $services . '.') : '';
                $amenities = wp_get_object_terms($post->ID, 'amenity', array('fields' => 'names'));
                $amenity_str = !empty($amenities) ? (' Verified Amenities: ' . implode(', ', array_slice($amenities, 0, 4)) . '.') : '';
                return esc_html("Verified music professional / studio {$post->post_title} based in {$city}.{$serv_str}{$amenity_str} Book directly with 0% platform fees on MusicLinkd.");
            }
        }
        if (is_singular('profile')) {
            $post = get_queried_object();
            if ($post) {
                $headline = get_post_meta($post->ID, 'headline', true) ?: 'Verified Creative';
                $rate = get_post_meta($post->ID, 'hourly_rate', true);
                $rate_str = $rate > 0 ? ('₹' . number_format((float) $rate) . '/session') : 'Custom Quotes';
                return esc_html("{$post->post_title} — {$headline}. Session rates starting at {$rate_str}. Verified peer reviews, lossless stems player portfolio, and direct bookings with 0% commission on MusicLinkd.");
            }
        }
        if (is_post_type_archive('aw_listing')) {
            return 'Browse India’s verified directory of recording studios, rehearsal jam pads, mixing engineers, and session musicians. Direct bookings with 0% platform fees.';
        }
        if (function_exists('is_shop') && is_shop()) {
            return 'Discover creative audio services, studio room bookings, and gear rentals across India. Peer-to-peer contracts with zero middleman markup.';
        }

        return $description;
    }

    public static function filter_rank_math_canonical($canonical) {
        $key = self::get_current_route_key();
        $catalog = self::get_route_seo_catalog();
        if ($key && !empty($catalog[$key]['canonical'])) {
            return $catalog[$key]['canonical'];
        }
        if (is_singular()) {
            return get_permalink();
        }
        return $canonical;
    }

    public static function filter_rank_math_robots($robots) {
        if (is_array($robots)) {
            $robots['index']  = 'index';
            $robots['follow'] = 'follow';
            $robots['max-snippet'] = '-1';
            $robots['max-image-preview'] = 'large';
            $robots['max-video-preview'] = '-1';
        }
        return $robots;
    }

    public static function filter_rank_math_focus_keyword($keyword) {
        $key = self::get_current_route_key();
        $catalog = self::get_route_seo_catalog();
        if ($key && !empty($catalog[$key]['focus_keyword'])) {
            return $catalog[$key]['focus_keyword'];
        }

        if (is_singular('product')) {
            $post = get_queried_object();
            if ($post) {
                $cats = wp_get_object_terms($post->ID, 'product_cat', array('fields' => 'names'));
                $cat = !empty($cats) ? $cats[0] : 'Music Service';
                return esc_html($post->post_title . ' ' . $cat . ' India');
            }
        }
        if (is_singular('aw_listing')) {
            $post = get_queried_object();
            if ($post) {
                $cities = wp_get_object_terms($post->ID, 'city', array('fields' => 'names'));
                $city = !empty($cities) ? $cities[0] : 'India';
                return esc_html($post->post_title . ' ' . $city . ' studio');
            }
        }
        if (is_singular('profile')) {
            $post = get_queried_object();
            if ($post) {
                return esc_html($post->post_title . ' musician India');
            }
        }

        return $keyword;
    }

    /**
     * Enrich Rank Math JSON-LD @graph with MusicOrganization schema.
     */
    public static function enrich_rank_math_json_ld($data, $jsonld) {
        if (!is_array($data)) {
            return $data;
        }

        $data['musiclinkdOrganization'] = array(
            '@type'            => 'MusicOrganization',
            '@id'              => 'https://musiclinkd.com/#organization',
            'name'             => 'MusicLinkd',
            'legalName'        => 'MusicLinkd Technologies',
            'url'              => 'https://musiclinkd.com/',
            'logo'             => 'https://musiclinkd.com/assets/img/brand/logo.svg',
            'email'            => 'contact@musiclinkd.com',
            'description'      => 'India’s professional music network connecting verified talent, session musicians, recording studios, sound engineers, producers, and venues with 0% platform fees.',
            'foundingLocation' => array(
                '@type'   => 'Place',
                'name'    => 'India',
                'address' => array(
                    '@type'          => 'PostalAddress',
                    'addressCountry' => 'IN',
                ),
            ),
            'sameAs'           => array(
                'https://app.musiclinkd.com/',
                'https://www.instagram.com/musiclinkd/',
                'https://open.spotify.com/user/musiclinkd',
                'https://www.linkedin.com/company/musiclinkd',
                'https://www.youtube.com/@musiclinkd',
                'https://twitter.com/musiclinkd',
            ),
            'potentialAction'  => array(
                '@type'       => 'SearchAction',
                'target'      => 'https://app.musiclinkd.com/search?q={search_term_string}',
                'query-input' => 'required name=search_term_string',
            ),
        );

        // Inject Product / Service schema on WooCommerce single products
        if (is_singular('product')) {
            $post = get_queried_object();
            if ($post) {
                $price = floatval(get_post_meta($post->ID, '_price', true) ?: 0);
                $thumb_url = get_the_post_thumbnail_url($post->ID, 'full') ?: 'https://musiclinkd.com/assets/img/brand/og-card.png';
                $cats = wp_get_object_terms($post->ID, 'product_cat', array('fields' => 'names'));
                $cat = !empty($cats) ? $cats[0] : 'Creative Audio Service';

                $data['musiclinkdProduct'] = array(
                    '@type'       => 'Product',
                    '@id'         => get_permalink($post->ID) . '#product',
                    'name'        => $post->post_title,
                    'url'         => get_permalink($post->ID),
                    'description' => wp_trim_words(strip_shortcodes(strip_tags($post->post_content)), 30),
                    'image'       => $thumb_url,
                    'category'    => $cat,
                    'offers'      => array(
                        '@type'           => 'Offer',
                        'price'           => $price > 0 ? $price : 0,
                        'priceCurrency'   => 'INR',
                        'availability'    => 'https://schema.org/InStock',
                        'priceValidUntil' => gmdate('Y-12-31'),
                        'url'             => get_permalink($post->ID),
                        'seller'          => array(
                            '@type' => 'Organization',
                            'name'  => 'MusicLinkd Verified Creator Desk',
                        ),
                    ),
                );
            }
        }

        // Inject LocalBusiness / MusicVenue schema on DirectoryWeb single listings
        if (is_singular('aw_listing')) {
            $post = get_queried_object();
            if ($post) {
                $maps_url = get_post_meta($post->ID, 'aw_maps_url', true);
                $area = get_post_meta($post->ID, 'aw_area', true);
                $rating = floatval(get_post_meta($post->ID, 'aw_g_rating', true) ?: 5.0);
                $reviews_count = intval(get_post_meta($post->ID, 'aw_g_reviews', true) ?: 12);
                $thumb_url = get_the_post_thumbnail_url($post->ID, 'full') ?: 'https://musiclinkd.com/assets/img/brand/og-card.png';

                $data['musiclinkdDirectoryListing'] = array(
                    '@type'       => 'LocalBusiness',
                    '@id'         => get_permalink($post->ID) . '#listing',
                    'name'        => $post->post_title,
                    'url'         => get_permalink($post->ID),
                    'image'       => $thumb_url,
                    'description' => wp_trim_words(strip_shortcodes(strip_tags($post->post_content)), 30),
                    'address'     => array(
                        '@type'          => 'PostalAddress',
                        'addressLocality'=> $area ?: 'India',
                        'addressCountry' => 'IN',
                    ),
                    'aggregateRating' => array(
                        '@type'       => 'AggregateRating',
                        'ratingValue' => $rating,
                        'reviewCount' => $reviews_count,
                    ),
                );
                if ($maps_url) {
                    $data['musiclinkdDirectoryListing']['hasMap'] = $maps_url;
                }
            }
        }

        return $data;
    }

    /**
     * Render AI Context Discovery Link (/llms.txt), Focused Keywords, OpenGraph & Twitter Cards in <head>.
     */
    public static function render_seo_and_ai_head() {
        echo '<link rel="alternate" type="text/plain" href="https://musiclinkd.com/llms.txt" title="AI Context Discovery" />' . "\n";
        echo '<meta name="author" content="MusicLinkd Technologies" />' . "\n";
        echo '<meta name="geo.region" content="IN" />' . "\n";
        echo '<meta name="geo.placename" content="India" />' . "\n";
        echo '<meta name="theme-color" content="#EA4C89" />' . "\n";
        
        $key = self::get_current_route_key();
        $catalog = self::get_route_seo_catalog();
        if ($key && isset($catalog[$key])) {
            $item = $catalog[$key];
            if (!empty($item['focus_keyword'])) {
                echo '<meta name="focus-keyphrase" content="' . esc_attr($item['focus_keyword']) . '" />' . "\n";
            }
            if (!empty($item['keywords'])) {
                echo '<meta name="keywords" content="' . esc_attr($item['keywords']) . '" />' . "\n";
            }
            
            // OpenGraph & Twitter Card fallbacks
            $title = !empty($item['title']) ? $item['title'] : 'MusicLinkd';
            $desc  = !empty($item['description']) ? $item['description'] : '';
            $url   = !empty($item['canonical']) ? $item['canonical'] : 'https://musiclinkd.com/';
            $image = 'https://musiclinkd.com/assets/img/brand/og-card.png';
            
            echo '<meta property="og:site_name" content="MusicLinkd" />' . "\n";
            echo '<meta property="og:type" content="website" />' . "\n";
            echo '<meta property="og:url" content="' . esc_url($url) . '" />' . "\n";
            echo '<meta property="og:title" content="' . esc_attr($title) . '" />' . "\n";
            if ($desc) {
                echo '<meta property="og:description" content="' . esc_attr($desc) . '" />' . "\n";
            }
            echo '<meta property="og:image" content="' . esc_url($image) . '" />' . "\n";
            echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
            echo '<meta name="twitter:site" content="@musiclinkd" />' . "\n";
            echo '<meta name="twitter:title" content="' . esc_attr($title) . '" />' . "\n";
            if ($desc) {
                echo '<meta name="twitter:description" content="' . esc_attr($desc) . '" />' . "\n";
            }
            echo '<meta name="twitter:image" content="' . esc_url($image) . '" />' . "\n";
        } elseif (is_singular('product') || is_singular('aw_listing') || is_singular('profile')) {
            $post = get_queried_object();
            if ($post) {
                $post_id = $post->ID;
                $title = self::filter_rank_math_title($post->post_title);
                $desc = self::filter_rank_math_description('');
                $url = get_permalink($post_id);
                $image = get_the_post_thumbnail_url($post_id, 'full') ?: 'https://musiclinkd.com/assets/img/brand/og-card.png';
                $focus_kw = self::filter_rank_math_focus_keyword('');

                if ($focus_kw) {
                    echo '<meta name="focus-keyphrase" content="' . esc_attr($focus_kw) . '" />' . "\n";
                }
                echo '<meta property="og:site_name" content="MusicLinkd" />' . "\n";
                $og_type = is_singular('product') ? 'product' : (is_singular('aw_listing') ? 'business.business' : 'profile');
                echo '<meta property="og:type" content="' . esc_attr($og_type) . '" />' . "\n";
                echo '<meta property="og:url" content="' . esc_url($url) . '" />' . "\n";
                echo '<meta property="og:title" content="' . esc_attr($title) . '" />' . "\n";
                if ($desc) {
                    echo '<meta property="og:description" content="' . esc_attr($desc) . '" />' . "\n";
                }
                echo '<meta property="og:image" content="' . esc_url($image) . '" />' . "\n";
                
                if (is_singular('product')) {
                    $price = get_post_meta($post_id, '_price', true);
                    if ($price > 0) {
                        echo '<meta property="product:price:amount" content="' . esc_attr($price) . '" />' . "\n";
                        echo '<meta property="product:price:currency" content="INR" />' . "\n";
                        echo '<meta property="product:availability" content="in stock" />' . "\n";
                    }
                }

                echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
                echo '<meta name="twitter:site" content="@musiclinkd" />' . "\n";
                echo '<meta name="twitter:title" content="' . esc_attr($title) . '" />' . "\n";
                if ($desc) {
                    echo '<meta name="twitter:description" content="' . esc_attr($desc) . '" />' . "\n";
                }
                echo '<meta name="twitter:image" content="' . esc_url($image) . '" />' . "\n";
            }
        }
    }

    /**
     * Dynamically serve /llms.txt for AI Search Engines & LLMs.
     */
    public static function maybe_serve_llms_txt() {
        $path = trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
        if ('llms.txt' !== $path) {
            return;
        }

        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        
        echo "# MusicLinkd (musiclinkd.com / app.musiclinkd.com)\n\n";
        echo "> India's professional music industry ecosystem connecting verified talent, session musicians, recording studios, sound engineers, and venues with 0% platform fees.\n\n";
        
        echo "## Core Platform Modules\n";
        echo "- Verified Talent & Business Directory: https://app.musiclinkd.com/discover\n";
        echo "- Lossless Multi-track Stems Player: Integrated WebAudio waveform player supporting multi-track stem auditioning.\n";
        echo "- Dynamic QR Identity Pass: Instant profile and booking verification at https://app.musiclinkd.com/identity/q/:username\n";
        echo "- Studio Booking Desk & Room Rental: Direct room, engineer, and gear reservations across 22+ verified recording studios.\n";
        echo "- Industry Gigs & Opportunities: Open casting, vocal gigs, and production contracts at https://app.musiclinkd.com/opportunities\n";
        echo "- Help Centre & Guides: https://musiclinkd.com/help/\n\n";

        echo "## Ecosystem Personas\n";
        echo "- Talent Users: Singers, playback vocalists, session guitarists, keyboardists, drummers, mixing/mastering engineers, music directors, lyricists.\n";
        echo "- Business Users: Commercial recording studios, jam pads, indie record labels, live music venues, artist management agencies.\n\n";

        echo "## Guarantees & Terms\n";
        echo "- Commission: 0% Platform Fee on peer-to-peer artist transactions.\n";
        echo "- Copyright: 100% Creator Rights Retention ('Your work stays yours').\n";
        echo "- Reviews: Double-blind verified feedback preventing client or artist retaliation.\n";
        echo "- Payment Protection: Direct UPI/NEFT peer-to-peer agreements with milestone deliverables.\n\n";

        echo "## Sitemaps & Feeds\n";
        echo "- Website Sitemap: https://musiclinkd.com/sitemap_index.xml\n";
        echo "- Web App Sitemap: https://app.musiclinkd.com/sitemap.xml\n";
        echo "- Ecosystem Sitemap: https://musiclinkd.com/ecosystem-sitemap.xml\n";
        echo "- App Sitemap: https://musiclinkd.com/app-sitemap.xml\n";
        echo "- Support & Contact: contact@musiclinkd.com\n";
        exit;
    }

    /**
     * Append App & Ecosystem Sitemaps into Rank Math Sitemap Index.
     *
     * @param string $xml Rank Math XML index string.
     * @return string
     */
    public static function filter_rank_math_sitemap_index($xml) {
        $now = gmdate('Y-m-d\TH:i:s+00:00');
        $extra_sitemaps = "\t<sitemap>\n" .
            "\t\t<loc>" . esc_url(home_url('/app-sitemap.xml')) . "</loc>\n" .
            "\t\t<lastmod>" . esc_html($now) . "</lastmod>\n" .
            "\t</sitemap>\n" .
            "\t<sitemap>\n" .
            "\t\t<loc>" . esc_url(home_url('/ecosystem-sitemap.xml')) . "</loc>\n" .
            "\t\t<lastmod>" . esc_html($now) . "</lastmod>\n" .
            "\t</sitemap>\n" .
            "\t<sitemap>\n" .
            "\t\t<loc>https://app.musiclinkd.com/sitemap.xml</loc>\n" .
            "\t\t<lastmod>" . esc_html($now) . "</lastmod>\n" .
            "\t</sitemap>\n";

        return $extra_sitemaps . $xml;
    }

    /**
     * Serve Dynamic Virtual XML Sitemaps:
     * - /app-sitemap.xml: Maps all public Web App routes & profiles (app.musiclinkd.com)
     * - /ecosystem-sitemap.xml: Unified sitemap mapping both marketing site and web app
     */
    public static function maybe_serve_virtual_sitemaps() {
        $path = trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
        if ('app-sitemap.xml' !== $path && 'ecosystem-sitemap.xml' !== $path) {
            return;
        }

        header('Content-Type: text/xml; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        header('X-Robots-Tag: noindex, follow');

        $now = gmdate('Y-m-d\TH:i:s+00:00');

        $app_routes = array(
            array('loc' => 'https://app.musiclinkd.com/', 'changefreq' => 'daily', 'priority' => '1.0'),
            array('loc' => 'https://app.musiclinkd.com/discover', 'changefreq' => 'daily', 'priority' => '0.9'),
            array('loc' => 'https://app.musiclinkd.com/marketplace', 'changefreq' => 'daily', 'priority' => '0.8'),
            array('loc' => 'https://app.musiclinkd.com/services', 'changefreq' => 'daily', 'priority' => '0.8'),
            array('loc' => 'https://app.musiclinkd.com/bands', 'changefreq' => 'daily', 'priority' => '0.8'),
            array('loc' => 'https://app.musiclinkd.com/opportunities', 'changefreq' => 'daily', 'priority' => '0.8'),
            array('loc' => 'https://app.musiclinkd.com/help', 'changefreq' => 'weekly', 'priority' => '0.7'),
            array('loc' => 'https://app.musiclinkd.com/welcome', 'changefreq' => 'monthly', 'priority' => '0.6'),
            array('loc' => 'https://app.musiclinkd.com/delete-account', 'changefreq' => 'monthly', 'priority' => '0.4'),
        );

        // Fetch published profiles to map public handle routes
        $profile_posts = get_posts(array(
            'post_type'      => 'profile',
            'post_status'    => 'publish',
            'posts_per_page' => 200,
            'fields'         => 'post_name',
        ));

        if (!empty($profile_posts)) {
            foreach ($profile_posts as $slug) {
                if (empty($slug)) continue;
                $app_routes[] = array(
                    'loc'        => 'https://app.musiclinkd.com/@' . esc_attr($slug),
                    'changefreq' => 'weekly',
                    'priority'   => '0.7',
                );
                $app_routes[] = array(
                    'loc'        => 'https://app.musiclinkd.com/identity/q/' . esc_attr($slug),
                    'changefreq' => 'monthly',
                    'priority'   => '0.6',
                );
            }
        }

        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        // If ecosystem sitemap, map all website pages first
        if ('ecosystem-sitemap.xml' === $path) {
            $catalog = self::get_route_seo_catalog();
            foreach ($catalog as $item) {
                echo "  <url>\n";
                echo "    <loc>" . esc_url($item['canonical']) . "</loc>\n";
                echo "    <lastmod>" . esc_html($now) . "</lastmod>\n";
                echo "    <changefreq>weekly</changefreq>\n";
                echo "    <priority>0.9</priority>\n";
                echo "  </url>\n";
            }
        }

        // Map web app routes
        foreach ($app_routes as $route) {
            echo "  <url>\n";
            echo "    <loc>" . esc_url($route['loc']) . "</loc>\n";
            echo "    <lastmod>" . esc_html($now) . "</lastmod>\n";
            echo "    <changefreq>" . esc_html($route['changefreq']) . "</changefreq>\n";
            echo "    <priority>" . esc_html($route['priority']) . "</priority>\n";
            echo "  </url>\n";
        }

        echo '</urlset>' . "\n";
        exit;
    }

    /**
     * Filter robots.txt to declare all ecosystem sitemaps.
     *
     * @param string $output Default robots.txt content.
     * @return string
     */
    public static function filter_robots_txt($output) {
        $extra  = "\n# MusicLinkd Dual Ecosystem Sitemaps\n";
        $extra .= "Sitemap: " . esc_url(home_url('/sitemap_index.xml')) . "\n";
        $extra .= "Sitemap: " . esc_url(home_url('/ecosystem-sitemap.xml')) . "\n";
        $extra .= "Sitemap: " . esc_url(home_url('/app-sitemap.xml')) . "\n";
        $extra .= "Sitemap: https://app.musiclinkd.com/sitemap.xml\n";

        return $output . $extra;
    }

    /**
     * Render GTM & GA4 DataLayer Event Handlers in <footer>.
     */
    public static function render_datalayer_events() {
        ?>
        <script>
        (function() {
            window.dataLayer = window.dataLayer || [];
            function emit(eventName, params) {
                var payload = Object.assign({ event: eventName }, params || {});
                window.dataLayer.push(payload);
                if (typeof window.gtag === 'function') {
                    window.gtag('event', eventName, params || {});
                }
            }

            // 1. App Handoff Tracking: Clicks to app.musiclinkd.com
            document.addEventListener('click', function(e) {
                var link = e.target && e.target.closest ? e.target.closest('a') : null;
                if (!link || !link.href) return;

                if (link.href.indexOf('https://app.musiclinkd.com') === 0) {
                    emit('app_handoff', {
                        destination_url: link.href.split('?')[0],
                        source_page: window.location.pathname,
                        link_text: (link.textContent || '').trim().substring(0, 50)
                    });
                } else if (link.href.indexOf('mailto:') === 0) {
                    emit('contact_email_click', { email: link.href.replace('mailto:', '') });
                } else if (link.href.indexOf('tel:') === 0) {
                    emit('contact_phone_click', { phone: link.href.replace('tel:', '') });
                } else if (link.classList.contains('social-link') || link.closest('.footer-social')) {
                    emit('social_profile_click', { platform_url: link.href });
                } else if (link.classList.contains('cta-pill') || link.classList.contains('button') || link.closest('.wp-block-button')) {
                    emit('cta_button_click', {
                        button_text: (link.textContent || '').trim().substring(0, 50),
                        target_url: link.href,
                        source_page: window.location.pathname
                    });
                }
            }, { passive: true });

            // 2. Fluent Forms Waitlist / Contact Submission Tracking
            if (window.jQuery) {
                window.jQuery(document).on('fluentform_submission_success', function(e, data) {
                    emit('waitlist_lead_submit', {
                        form_id: data ? data.form_id : 'unknown',
                        source_page: window.location.pathname
                    });
                });
            }

            // 3. Custom MusicLinkd Event Dispatcher
            document.addEventListener('musiclinkd:track', function(e) {
                if (e && e.detail && e.detail.name) {
                    emit(e.detail.name, e.detail.params || {});
                }
            });
        })();
        </script>
        <?php
    }
}

MusicLinkd_SEO_Analytics::init();
