<?php
/**
 * Static / auxiliary pages
 *
 * Generators for fixed/auxiliary pages (privacy, terms, service areas, sitemap, SEO, static home).
 *
 * Part of the Breakdance PG plugin; loaded by md-breakdance-builder.php.
 */
if (!defined('ABSPATH')) {
    exit;
}


function mdbb_generate_privacy_policy()
{
    $template = mdbb_load_template(MDBB_PRIVACY_POLICY_TEMPLATE_PATH);
    if (is_wp_error($template)) {
        return 0;
    }

    $site_title = get_bloginfo('name');
    $phone = get_option('mdbb_phone_number', '');
    $digits = preg_replace('/\D+/', '', $phone);
    $phone_link = '<a href="tel:+1' . $digits . '">' . $phone . '</a>';
    
    $email = get_option('mdbb_privacy_email', '');
    // Ensure no mailto: prefix in the email string itself
    $email = str_replace('mailto:', '', $email);
    $email_link = '<a href="mailto:' . $email . '">' . $email . '</a>';
    
    $address = get_option('mdbb_privacy_address', '');

    $replacements = array(
        '[Name of Company]' => $site_title,
        '[company phone number]' => $phone_link,
        '[designated company email]' => $email_link,
        '[company address]' => $address
    );

    $processed_template = mdbb_recursive_replace($template, $replacements);

    $slug = 'privacy-policy';
    mdbb_trash_existing_pages_by_slug($slug);

    $post_id = wp_insert_post(array(
        'post_title' => 'Privacy Policy',
        'post_name' => $slug,
        'post_status' => 'publish',
        'post_type' => 'page',
        'post_content' => ''
    ), true);

    if (!is_wp_error($post_id)) {
        update_post_meta($post_id, '_yoast_wpseo_meta-robots-noindex', '1');
        update_post_meta($post_id, '_yoast_wpseo_meta-robots-nofollow', '1');
        if (isset($processed_template)) {
            $payload = array(
                'tree_json_string' => wp_json_encode($processed_template)
            );
            update_post_meta($post_id, '_breakdance_data', wp_slash(wp_json_encode($payload)));
        }
    }
    if (is_wp_error($post_id)) {
        return 0;
    }
    return (int) $post_id;
}


function mdbb_generate_mobile_terms()
{
    $template = mdbb_load_template(MDBB_MOBILE_TERMS_TEMPLATE_PATH);
    if (is_wp_error($template)) {
        return 0;
    }

    $site_title = get_bloginfo('name');
    
    $email = get_option('mdbb_privacy_email', '');
    $email = str_replace('mailto:', '', $email);
    $email_link = '<a href="mailto:' . $email . '">' . $email . '</a>';

    $replacements = array(
        '(COMPANY NAME)' => $site_title,
        '(Company Name)' => $site_title,
        '[designated company email]' => $email_link
    );

    $processed_template = mdbb_recursive_replace($template, $replacements);

    $slug = 'mobile-terms-of-service';
    mdbb_trash_existing_pages_by_slug($slug);

    $post_id = wp_insert_post(array(
        'post_title' => 'Mobile Terms of Service',
        'post_name' => $slug,
        'post_status' => 'publish',
        'post_type' => 'page',
        'post_content' => ''
    ), true);

    if (!is_wp_error($post_id)) {
        update_post_meta($post_id, '_yoast_wpseo_meta-robots-noindex', '1');
        update_post_meta($post_id, '_yoast_wpseo_meta-robots-nofollow', '1');
        if (isset($processed_template)) {
            $payload = array(
                'tree_json_string' => wp_json_encode($processed_template)
            );
            update_post_meta($post_id, '_breakdance_data', wp_slash(wp_json_encode($payload)));
        }
    }
    if (is_wp_error($post_id)) {
        return 0;
    }
    return (int) $post_id;
}


function mdbb_generate_service_areas()
{
    $template = mdbb_load_template(MDBB_SERVICE_AREAS_TEMPLATE_PATH);
    if (is_wp_error($template)) {
        return 0;
    }

    $raw_locations = get_option('mdbb_locations_raw', '');
    $locGroups = mdbb_prepare_locations_groups($raw_locations);
    
    $loc_url = get_option('mdbb_locations_url', '');
    $cta_title = get_option('mdbb_home_cta_title', '');
    $cta_text = get_option('mdbb_home_cta_text', '');

    $replacements = array(
        'Locations group 1' => $locGroups['group1'],
        'Locations group 2' => $locGroups['group2'],
        'locationURL' => $loc_url,
        'ctaTitle' => $cta_title,
        'ctaText' => $cta_text
    );

    // Optional custom page heading (empty option keeps the template default).
    $areas_heading = get_option('mdbb_service_areas_heading', '');
    if ($areas_heading !== '') {
        $replacements['Proudly Serving the Following Areas'] = $areas_heading;
    }

    $processed_template = mdbb_recursive_replace($template, $replacements);

    $cta_bg_url = get_option('mdbb_home_cta_bg_url', '');
    $cta_bg_type = get_option('mdbb_home_cta_bg_type', 'image');
    if ($cta_bg_url && isset($processed_template['root'])) {
        BDPG_Generator::replace_home_cta_background($processed_template['root'], $cta_bg_url, $cta_bg_type);
    }

    $btn_text = get_option('mdbb_button_text', 'Get A Free Estimate!');
    if (isset($processed_template['root'])) {
        BDPG_Generator::replace_button_text($processed_template['root'], $btn_text);
    }

    mdbb_trash_existing_pages_by_slug('service-areas');
    mdbb_trash_existing_pages_by_slug('service-area');

    $slug = 'service-areas';
    $post_id = wp_insert_post(array(
        'post_title' => 'Service Areas',
        'post_name' => $slug,
        'post_status' => 'publish',
        'post_type' => 'page',
        'post_content' => ''
    ), true);

    if (!is_wp_error($post_id) && isset($processed_template)) {
        $payload = array(
            'tree_json_string' => wp_json_encode($processed_template)
        );
        update_post_meta($post_id, '_breakdance_data', wp_slash(wp_json_encode($payload)));
    }
    if (is_wp_error($post_id)) {
        return 0;
    }
    return (int) $post_id;
}


function mdbb_generate_sitemap_page()
{
    $template = mdbb_load_template(MDBB_SITEMAP_TEMPLATE_PATH);
    if (is_wp_error($template)) {
        return 0;
    }

    $cta_title = get_option('mdbb_home_cta_title', '');
    $cta_text = get_option('mdbb_home_cta_text', '');

    $replacements = array(
        'ctaTitle' => $cta_title,
        'ctaText' => $cta_text
    );

    $processed_template = mdbb_recursive_replace($template, $replacements);

    $cta_bg_url = get_option('mdbb_home_cta_bg_url', '');
    $cta_bg_type = get_option('mdbb_home_cta_bg_type', 'image');
    if ($cta_bg_url && isset($processed_template['root'])) {
        BDPG_Generator::replace_home_cta_background($processed_template['root'], $cta_bg_url, $cta_bg_type);
    }

    $slug = 'sitemap';
    $btn_text = get_option('mdbb_button_text', 'Get A Free Estimate!');
    if (isset($processed_template['root'])) {
        BDPG_Generator::replace_button_text($processed_template['root'], $btn_text);
    }

    // Bind the Sitemap element to the plugin's own "Sitemap" nav menu instead
    // of the id hard-coded in the template, so the page shows the single menu
    // the plugin builds (and Update Sitemap edits) — not a stale/other menu.
    $sitemap_menu = wp_get_nav_menu_object('Sitemap');
    if ($sitemap_menu && isset($processed_template['root'])) {
        BDPG_Generator::set_sitemap_menu($processed_template['root'], (string) $sitemap_menu->term_id);
    }

    mdbb_trash_existing_pages_by_slug($slug);

    $post_id = wp_insert_post(array(
        'post_title' => 'Sitemap',
        'post_name' => $slug,
        'post_status' => 'publish',
        'post_type' => 'page',
        'post_content' => ''
    ), true);

    if (!is_wp_error($post_id) && isset($processed_template)) {
        $payload = array(
            'tree_json_string' => wp_json_encode($processed_template)
        );
        update_post_meta($post_id, '_breakdance_data', wp_slash(wp_json_encode($payload)));
    }
    if (is_wp_error($post_id)) {
        return 0;
    }
    return (int) $post_id;
}


function mdbb_create_sitemap_menu()
{
    $menu_name = 'Sitemap';
    $menu_exists = wp_get_nav_menu_object($menu_name);
    if (!$menu_exists) {
        $menu_id = wp_create_nav_menu($menu_name);
    } else {
        $menu_id = $menu_exists->term_id;
        $items = wp_get_nav_menu_items($menu_id);
        if ($items) {
            foreach ($items as $item) {
                wp_delete_post($item->ID);
            }
        }
    }

    wp_update_nav_menu_item($menu_id, 0, array(
        'menu-item-title' => 'Home',
        'menu-item-url' => '/',
        'menu-item-status' => 'publish'
    ));

    $services_page = get_page_by_path('services');
    $services_url = $services_page ? wp_make_link_relative(get_permalink($services_page->ID)) : '#';

    $services_id = wp_update_nav_menu_item($menu_id, 0, array(
        'menu-item-title' => 'Services',
        'menu-item-url' => $services_url,
        'menu-item-status' => 'publish'
    ));

    $services = mdbb_get_service_pages();
    if (is_array($services)) {
        foreach ($services as $slug => $info) {
            $url = isset($info['url']) ? $info['url'] : $slug;
            $name = isset($info['page_name']) ? $info['page_name'] : $slug;
            wp_update_nav_menu_item($menu_id, 0, array(
                'menu-item-title' => $name,
                'menu-item-url' => '/' . trim($url, '/') . '/',
                'menu-item-parent-id' => $services_id,
                'menu-item-status' => 'publish'
            ));
        }
    }

    $pages = array('About Us', 'Reviews', 'Service Areas', 'Contact Us');
    foreach ($pages as $p) {
        $slug = sanitize_title($p);
        $page_obj = get_page_by_path($slug);
        $url = $page_obj ? wp_make_link_relative(get_permalink($page_obj->ID)) : '/' . $slug . '/';

        wp_update_nav_menu_item($menu_id, 0, array(
            'menu-item-title' => $p,
            'menu-item-url' => $url,
            'menu-item-status' => 'publish'
        ));
    }
}


/**
 * Parse the Custom Nav Dropdown structure (service title on its own line,
 * supporting pages prefixed with ">") into a list of services with children.
 *
 * @param string $text Raw textarea content.
 * @return array List of ['title' => string, 'children' => string[]].
 */
function mdbb_parse_menu_structure($text)
{
    $lines = preg_split('/\r\n|\r|\n/', (string) $text);
    $items = array();
    $current = null;

    foreach ($lines as $line) {
        $t = trim($line);
        if ($t === '') {
            continue;
        }
        if ($t[0] === '>') {
            if ($current !== null) {
                // Strip the leading ">" prefix (tolerate a legacy ">>").
                $child = trim(ltrim($t, '>'));
                if ($child !== '') {
                    $current['children'][] = $child;
                }
            }
        } else {
            if ($current !== null) {
                $items[] = $current;
            }
            $current = array('title' => $t, 'children' => array());
        }
    }
    if ($current !== null) {
        $items[] = $current;
    }
    return $items;
}


/**
 * Build a map of normalized page title => relative permalink, mirroring the
 * case-insensitive title matching used by the Custom Nav Dropdown JS.
 *
 * @return array
 */
function mdbb_build_page_url_map()
{
    $pages = get_posts(array(
        'post_type' => 'page',
        'post_status' => array('publish', 'pending', 'future', 'private', 'draft'),
        'posts_per_page' => -1,
    ));
    $map = array();
    foreach ((array) $pages as $p) {
        $key = strtolower(trim(preg_replace('/\s+/', ' ', $p->post_title)));
        if ($key !== '' && !isset($map[$key])) {
            $map[$key] = wp_make_link_relative(get_permalink($p->ID));
        }
    }
    return $map;
}


/**
 * Resolve a page title to its relative URL. Priority: matched page (url_map) →
 * manually-entered URL (from the modal) → '#'. Mirrors the JS logic.
 */
function mdbb_resolve_title_url($title, $url_map, $manual_map = array())
{
    $key = strtolower(trim(preg_replace('/\s+/', ' ', (string) $title)));
    if (isset($url_map[$key])) {
        return $url_map[$key];
    }
    if (is_array($manual_map) && isset($manual_map[$key])) {
        return $manual_map[$key];
    }
    return '#';
}


/**
 * Collect all descendant menu-item post IDs of a given parent item.
 *
 * @param array $menu_items Items from wp_get_nav_menu_items().
 * @param int   $parent_id  Parent menu-item ID.
 * @return int[]
 */
function mdbb_collect_menu_descendants($menu_items, $parent_id)
{
    $result = array();
    $stack = array((int) $parent_id);
    while (!empty($stack)) {
        $pid = array_pop($stack);
        foreach ($menu_items as $mi) {
            if ((int) $mi->menu_item_parent === (int) $pid) {
                $result[] = (int) $mi->ID;
                $stack[] = (int) $mi->ID;
            }
        }
    }
    return $result;
}


/**
 * Rebuild only the "Services" block of the "Sitemap" nav menu from the
 * Custom Nav Dropdown structure. Top-level lines become children of the
 * "Services" item; ">"-prefixed lines become children of their service.
 * Other top-level menu items (Home, About Us, ...) are left untouched.
 *
 * @param string $structure_text Raw textarea content.
 * @return int|WP_Error Number of service/supporting items added, or WP_Error.
 */
function mdbb_update_sitemap_services_menu($structure_text, $manual_urls = array())
{
    $items = mdbb_parse_menu_structure($structure_text);
    if (empty($items)) {
        return new WP_Error('mdbb_empty_structure', 'No menu structure provided.');
    }

    // Normalize manual URLs (from the unmatched-pages modal) by title, so they
    // can override the '#' fallback for pages that weren't found automatically.
    $manual_map = array();
    if (is_array($manual_urls)) {
        foreach ($manual_urls as $title => $url) {
            $key = strtolower(trim(preg_replace('/\s+/', ' ', (string) $title)));
            if ($key !== '' && trim((string) $url) !== '') {
                $manual_map[$key] = trim((string) $url);
            }
        }
    }

    $menu_name = 'Sitemap';
    $menu = wp_get_nav_menu_object($menu_name);
    if (!$menu) {
        $menu_id = wp_create_nav_menu($menu_name);
        if (is_wp_error($menu_id)) {
            return $menu_id;
        }
    } else {
        $menu_id = (int) $menu->term_id;
    }

    $menu_items = wp_get_nav_menu_items($menu_id);
    $menu_items = is_array($menu_items) ? $menu_items : array();

    // Locate (or create) the top-level "Services" item.
    $services_item_id = 0;
    foreach ($menu_items as $mi) {
        if ((int) $mi->menu_item_parent === 0 && strcasecmp($mi->title, 'Services') === 0) {
            $services_item_id = (int) $mi->ID;
            break;
        }
    }

    $url_map = mdbb_build_page_url_map();
    $services_page = get_page_by_path('services');
    $services_url = $services_page ? wp_make_link_relative(get_permalink($services_page->ID)) : '#';

    if ($services_item_id) {
        // Remove existing descendants so the block is fully rebuilt.
        $descendants = mdbb_collect_menu_descendants($menu_items, $services_item_id);
        foreach ($descendants as $del_id) {
            wp_delete_post($del_id, true);
        }
        wp_update_nav_menu_item($menu_id, $services_item_id, array(
            'menu-item-title' => 'Services',
            'menu-item-url' => $services_url,
            'menu-item-status' => 'publish'
        ));
    } else {
        $services_item_id = wp_update_nav_menu_item($menu_id, 0, array(
            'menu-item-title' => 'Services',
            'menu-item-url' => $services_url,
            'menu-item-status' => 'publish'
        ));
        if (is_wp_error($services_item_id)) {
            return $services_item_id;
        }
    }

    $count = 0;
    foreach ($items as $svc) {
        $svc_item_id = wp_update_nav_menu_item($menu_id, 0, array(
            'menu-item-title' => $svc['title'],
            'menu-item-url' => mdbb_resolve_title_url($svc['title'], $url_map, $manual_map),
            'menu-item-parent-id' => $services_item_id,
            'menu-item-status' => 'publish'
        ));
        if (is_wp_error($svc_item_id)) {
            continue;
        }
        $count++;

        foreach ($svc['children'] as $child_title) {
            $child_id = wp_update_nav_menu_item($menu_id, 0, array(
                'menu-item-title' => $child_title,
                'menu-item-url' => mdbb_resolve_title_url($child_title, $url_map, $manual_map),
                'menu-item-parent-id' => $svc_item_id,
                'menu-item-status' => 'publish'
            ));
            if (!is_wp_error($child_id)) {
                $count++;
            }
        }
    }

    return $count;
}


function mdbb_generate_seo_descriptions()
{
    $company_name = get_option('mdbb_seo_company_name', '');
    $services_val = get_option('mdbb_seo_services', '');
    $city_state = get_option('mdbb_seo_city_state', '');
    $cta = get_option('mdbb_seo_cta', '');
    $list_services = get_option('mdbb_seo_list_services', '');

    $replacements = array(
        '[Company Name]' => $company_name,
        '[Services]' => $services_val,
        '[City, State]' => $city_state,
        '[CTA]' => $cta,
        '[List of a few Services]' => $list_services
    );

    $templates = array(
        'privacy-policy' => 'Learn more about our privacy policy. [Company Name] provides high-quality [Services] to [City, State] and surrounding areas.',
        'contact-us' => 'We offer professional [Services] in [City, State]. Contact us [CTA]',
        'reviews' => 'Read real reviews from our satisfied customers who have praised our services for [List of a few Services]',
        'gallery' => '[Company Name] provides high-quality [Services] to [City, State] and surrounding areas. View our work!',
        'sitemap' => 'View our sitemap. [Company Name] provides high-quality [Services] in [City, State] and surrounding areas.'
    );

    foreach ($templates as $slug => $tpl) {
        $desc = strtr($tpl, $replacements);
        $page = get_page_by_path($slug);
        if ($page) {
            update_post_meta($page->ID, '_yoast_wpseo_metadesc', $desc);
        }
    }
}


function mdbb_set_static_home_page()
{
    $home_page = get_page_by_path('home');
    if (!$home_page) {
        $args = array(
            'post_type' => 'page',
            'name' => 'home',
            'posts_per_page' => 1
        );
        $query = new WP_Query($args);
        if ($query->have_posts()) {
            $home_page = $query->posts[0];
        }
    }

    if ($home_page) {
        update_option('show_on_front', 'page');
        update_option('page_on_front', $home_page->ID);
    }
}
