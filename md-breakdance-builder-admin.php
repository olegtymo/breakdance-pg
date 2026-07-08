<?php

if (!defined('ABSPATH')) {
    exit;
}

function mdbb_register_menu()
{
    add_menu_page(
        'Breakdance PG',
        'Breakdance PG',
        'manage_options',
        'md-breakdance-builder',
        'mdbb_render_admin_page',
        'dashicons-media-text'
    );

    add_submenu_page(
        'md-breakdance-builder',
        'Breakdance PG Logs',
        'Logs',
        'manage_options',
        'md-breakdance-builder-logs',
        'mdbb_render_logs_page'
    );

    add_submenu_page(
        'md-breakdance-builder',
        'Breakdance PG Info',
        'Info',
        'manage_options',
        'md-breakdance-builder-info',
        'mdbb_render_info_page'
    );
}


function mdbb_generate_header_grid_json_string($locations_raw) {
    if (empty($locations_raw)) {
        return '';
    }
    if (!function_exists('mdbb_prepare_locations_groups')) {
        return '';
    }
    $locGroups = mdbb_prepare_locations_groups($locations_raw);
    $template_path = plugin_dir_path(__FILE__) . 'templates/header-locations.json';
    if (!file_exists($template_path)) {
        return '';
    }
    $json_content = file_get_contents($template_path);
    if ($json_content === false) {
        return '';
    }
    $data = json_decode($json_content, true);
    if ($data === null) {
        return '';
    }
    if (!function_exists('mdbb_recursive_replace')) {
        return '';
    }
    $replacements = array(
        'locations group 1' => $locGroups['group1'],
        'locations group 2' => $locGroups['group2']
    );
    $modified_data = mdbb_recursive_replace($data, $replacements);
    return wp_json_encode($modified_data);
}

function mdbb_generate_header_services_json_string($services) {
    if (empty($services)) {
        return '';
    }
    $template_path = plugin_dir_path(__FILE__) . 'templates/header-services.json';
    if (!file_exists($template_path)) {
        return '';
    }
    $json_content = file_get_contents($template_path);
    if ($json_content === false) {
        return '';
    }
    $data = json_decode($json_content, true);
    if ($data === null) {
        return '';
    }
    if (!isset($data['element']['data']['properties']['content']['content']['columns'][0]['links'])) {
        return '';
    }
    $new_links = array();
    foreach ($services as $slug => $info) {
        $text = isset($info['page_name']) ? $info['page_name'] : '';
        if (empty($text)) {
             $text = isset($info['primary_keyword']) ? $info['primary_keyword'] : trim($slug, '/');
        }
        $url = isset($info['url']) ? $info['url'] : $slug;
        $new_links[] = array(
            'text' => $text,
            'url' => array(
                'type' => 'url',
                'url' => $url
            )
        );
    }
    $data['element']['data']['properties']['content']['content']['columns'][0]['links'] = $new_links;
    return wp_json_encode($data);
}


add_action('wp_ajax_mdbb_get_header_grid_json', 'mdbb_ajax_get_header_grid_json');

function mdbb_ajax_get_header_grid_json() {
    check_ajax_referer('mdbb_validate_nonce', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }

    $locations_raw = isset($_POST['locations']) ? sanitize_textarea_field(wp_unslash($_POST['locations'])) : '';
    if (empty($locations_raw)) {
        $locations_raw = get_option('mdbb_locations_raw', '');
    }
    
    if (empty($locations_raw)) {
        wp_send_json_error('Please configure locations first.');
    }

    $new_json = mdbb_generate_header_grid_json_string($locations_raw);
    if (empty($new_json)) {
        wp_send_json_error('Failed to generate grid JSON');
    }

    wp_send_json_success(array('json' => $new_json));
}

add_action('wp_ajax_mdbb_get_header_services_json', 'mdbb_ajax_get_header_services_json');

function mdbb_ajax_get_header_services_json() {
    check_ajax_referer('mdbb_validate_nonce', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }

    if (!function_exists('mdbb_get_service_pages')) {
        wp_send_json_error('Function mdbb_get_service_pages not found');
    }

    $services = mdbb_get_service_pages();
    if (empty($services)) {
        wp_send_json_error('No service pages found');
    }

    $new_json = mdbb_generate_header_services_json_string($services);
    if (empty($new_json)) {
        wp_send_json_error('Failed to generate services JSON');
    }

    wp_send_json_success(array('json' => $new_json));
}

add_action('wp_ajax_mdbb_check_existing_pages', 'mdbb_ajax_check_existing_pages');

function mdbb_ajax_check_existing_pages() {
    check_ajax_referer('mdbb_validate_nonce', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }

    $selected_targets = isset($_POST['mdbb_generate_targets']) ? array_map('sanitize_key', (array) wp_unslash($_POST['mdbb_generate_targets'])) : array();
    $selected_targets = array_values(array_unique($selected_targets));
    $generate_markdown_pages = in_array('markdown', $selected_targets, true);
    $generate_home = in_array('home', $selected_targets, true);
    $generate_about_us = in_array('about-us', $selected_targets, true);
    $generate_privacy_policy = in_array('privacy-policy', $selected_targets, true);
    $generate_mobile_terms = in_array('mobile-terms', $selected_targets, true);
    $generate_service_areas = in_array('service-areas', $selected_targets, true);
    $generate_sitemap = in_array('sitemap', $selected_targets, true);

    $slugs_to_check = array();

    if ($generate_home) {
        $slugs_to_check['home'] = 'Home';
    }
    if ($generate_about_us) {
        $slugs_to_check['about-us'] = 'About Us';
    }
    if ($generate_privacy_policy) {
        $slugs_to_check['privacy-policy'] = 'Privacy Policy';
    }
    if ($generate_mobile_terms) {
        $slugs_to_check['mobile-terms'] = 'Mobile Terms of Service';
    }
    if ($generate_service_areas) {
        $slugs_to_check['service-areas'] = 'Service Areas';
    }
    if ($generate_sitemap) {
        $slugs_to_check['sitemap'] = 'Sitemap';
    }

    if ($generate_markdown_pages) {
        $files = isset($_FILES['mdbb_md_files']) ? mdbb_normalize_files_array($_FILES['mdbb_md_files']) : array();
        $md_selection_mode = isset($_POST['mdbb_md_selection_mode']) ? sanitize_key(wp_unslash($_POST['mdbb_md_selection_mode'])) : 'all';
        if ($md_selection_mode === 'custom') {
            $selected_md_indexes = isset($_POST['mdbb_generate_md_files']) ? array_map('intval', (array) wp_unslash($_POST['mdbb_generate_md_files'])) : array();
            $selected_md_indexes = array_values(array_unique(array_filter($selected_md_indexes, function ($index) {
                return $index >= 0;
            })));
            $selected_files = array();
            foreach ($selected_md_indexes as $index) {
                if (isset($files[$index])) {
                    $selected_files[] = $files[$index];
                }
            }
            $files = $selected_files;
        }

        if (!empty($files)) {
            foreach ($files as $file) {
                $pages_to_add = mdbb_parse_uploaded_file($file);
                if (is_wp_error($pages_to_add)) {
                    continue;
                }

                foreach ($pages_to_add as $parsed) {
                    $slug = mdbb_resolve_existing_slug($parsed);
                    if ($slug) {
                        $slugs_to_check[$slug] = $parsed['meta']['page_name'] ?: ucwords(str_replace('-', ' ', $slug));
                    }
                }
            }
        }

        $service_pages_tsv = isset($_POST['mdbb_service_pages_textarea']) ? trim((string)wp_unslash($_POST['mdbb_service_pages_textarea'])) : '';
        if (!empty($service_pages_tsv)) {
            $rows = BDPG_Parser::parse_tsv_string($service_pages_tsv);
            if (!empty($rows)) {
                $parsed_tsv = BDPG_Parser::parse_rows($rows, 'service-page');
                if (!is_wp_error($parsed_tsv)) {
                    $selected_tsv_indexes = isset($_POST['mdbb_generate_tsv_rows']) ? array_map('intval', (array) wp_unslash($_POST['mdbb_generate_tsv_rows'])) : null;
                    foreach ($parsed_tsv as $idx => $parsed) {
                        if (!mdbb_row_is_selected($idx, $md_selection_mode, $selected_tsv_indexes)) {
                            continue;
                        }
                        $slug = mdbb_resolve_existing_slug($parsed);
                        if ($slug) {
                            $slugs_to_check[$slug] = $parsed['meta']['page_name'] ?: ucwords(str_replace('-', ' ', $slug));
                        }
                    }
                }
            }
        }

        $supporting_pages_tsv = isset($_POST['mdbb_supporting_pages_textarea']) ? trim((string)wp_unslash($_POST['mdbb_supporting_pages_textarea'])) : '';
        if (!empty($supporting_pages_tsv)) {
            $rows = BDPG_Parser::parse_tsv_string($supporting_pages_tsv);
            if (!empty($rows)) {
                $parsed_supporting = BDPG_Parser::parse_rows($rows, 'supporting-page');
                if (!is_wp_error($parsed_supporting)) {
                    $selected_supporting_indexes = isset($_POST['mdbb_generate_supporting_tsv_rows']) ? array_map('intval', (array) wp_unslash($_POST['mdbb_generate_supporting_tsv_rows'])) : null;
                    foreach ($parsed_supporting as $idx => $parsed) {
                        if (!mdbb_row_is_selected($idx, $md_selection_mode, $selected_supporting_indexes)) {
                            continue;
                        }
                        $slug = mdbb_resolve_existing_slug($parsed, false);
                        if ($slug) {
                            $slugs_to_check[$slug] = $parsed['meta']['page_name'] ?: ucwords(str_replace('-', ' ', $slug));
                        }
                    }
                }
            }
        }
    }

    $existing_pages = array();
    foreach ($slugs_to_check as $slug => $title) {
        $existing = get_posts(array(
            'name' => $slug,
            'post_type' => 'page',
            'post_status' => array('publish', 'pending', 'future', 'private', 'draft'),
            'posts_per_page' => 1
        ));
        if (!empty($existing)) {
            $existing_pages[] = array(
                'slug' => $slug,
                'title' => $existing[0]->post_title ?: $title,
                'url' => get_permalink($existing[0]->ID)
            );
        }
    }

    wp_send_json_success(array('existing' => $existing_pages));
}

add_action('wp_ajax_mdbb_ajax_get_log_json', 'mdbb_ajax_get_log_json');
add_action('wp_ajax_mdbb_ajax_clear_all_logs', 'mdbb_ajax_clear_all_logs');

function mdbb_ajax_get_log_json() {
    check_ajax_referer('mdbb_validate_nonce', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }
    $filename = isset($_POST['log_file']) ? sanitize_file_name(wp_unslash($_POST['log_file'])) : '';
    if (empty($filename)) {
        wp_send_json_error('Missing file name');
    }
    $file_path = MDBB_LOG_DIR . DIRECTORY_SEPARATOR . $filename;
    if (!file_exists($file_path)) {
        wp_send_json_error('Log file not found');
    }
    $contents = file_get_contents($file_path);
    if ($contents === false) {
        wp_send_json_error('Could not read log file');
    }
    $decoded = json_decode($contents, true);
    if ($decoded === null) {
        wp_send_json_error('Invalid JSON content in log file');
    }
    $pretty = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    wp_send_json_success(array('json' => $pretty));
}

function mdbb_ajax_clear_all_logs() {
    check_ajax_referer('mdbb_validate_nonce', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }
    if (file_exists(MDBB_LOG_DIR) && is_dir(MDBB_LOG_DIR)) {
        $files = glob(MDBB_LOG_DIR . DIRECTORY_SEPARATOR . '*.json');
        if (is_array($files)) {
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
    wp_send_json_success();
}

add_action('wp_ajax_mdbb_ajax_get_existing_pages', 'mdbb_ajax_get_existing_pages');

function mdbb_ajax_get_existing_pages() {
    check_ajax_referer('mdbb_validate_nonce', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }

    $all_pages = get_posts(array(
        'post_type' => 'page',
        'post_status' => array('publish', 'pending', 'future', 'private', 'draft'),
        'posts_per_page' => -1,
    ));
    $existing_pages = array();
    if (is_array($all_pages)) {
        foreach ($all_pages as $p) {
            $existing_pages[] = array(
                'title' => html_entity_decode($p->post_title, ENT_QUOTES, 'UTF-8'),
                'url' => wp_make_link_relative(get_permalink($p->ID))
            );
        }
    }
    wp_send_json_success(array('existing_pages' => $existing_pages));
}

add_action('wp_ajax_mdbb_ajax_update_sitemap_menu', 'mdbb_ajax_update_sitemap_menu');

function mdbb_ajax_update_sitemap_menu() {
    check_ajax_referer('mdbb_validate_nonce', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }

    $structure = isset($_POST['structure']) ? sanitize_textarea_field(wp_unslash($_POST['structure'])) : '';
    if (trim($structure) === '') {
        wp_send_json_error('Please enter menu structure.');
    }
    if (!function_exists('mdbb_update_sitemap_services_menu')) {
        wp_send_json_error('Sitemap updater unavailable.');
    }

    // Manually-entered URLs from the unmatched-pages modal (title => URL).
    $manual_urls = array();
    if (isset($_POST['manual_urls'])) {
        $decoded = json_decode(wp_unslash($_POST['manual_urls']), true);
        if (is_array($decoded)) {
            foreach ($decoded as $title => $url) {
                $url = trim((string) $url);
                if ($url === '') {
                    continue;
                }
                $manual_urls[(string) $title] = ($url === '#') ? '#' : esc_url_raw($url);
            }
        }
    }

    $result = mdbb_update_sitemap_services_menu($structure, $manual_urls);
    if (is_wp_error($result)) {
        wp_send_json_error($result->get_error_message());
    }
    wp_send_json_success(array('count' => (int) $result));
}

// Autosave the Custom Nav Dropdown Generator structure so it survives reloads.
add_action('wp_ajax_mdbb_ajax_save_nav_structure', 'mdbb_ajax_save_nav_structure');

function mdbb_ajax_save_nav_structure() {
    check_ajax_referer('mdbb_validate_nonce', 'nonce');

    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }

    $structure = isset($_POST['structure']) ? sanitize_textarea_field(wp_unslash($_POST['structure'])) : '';
    if ($structure === '') {
        delete_option('mdbb_nav_dropdown_structure');
    } else {
        update_option('mdbb_nav_dropdown_structure', $structure);
    }
    wp_send_json_success();
}

add_action('wp_ajax_mdbb_ajax_search_icons', 'mdbb_ajax_search_icons');

function mdbb_ajax_search_icons() {
    check_ajax_referer('mdbb_validate_nonce', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }
    if (!function_exists('mdbb_search_icons')) {
        wp_send_json_error('Icon library unavailable.');
    }

    $search = isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';
    $set = isset($_POST['set']) ? sanitize_text_field(wp_unslash($_POST['set'])) : '';
    $offset = isset($_POST['offset']) ? (int) $_POST['offset'] : 0;

    $data = mdbb_search_icons($search, $set, $offset, 60);
    if (empty($data['available'])) {
        wp_send_json_error('Breakdance icon library not found. Is Breakdance installed?');
    }
    wp_send_json_success($data);
}

function mdbb_admin_assets($hook)
{
    if (strpos($hook, 'md-breakdance-builder') === false) {
        return;
    }
    // Version by file mtime so browsers always fetch the latest CSS/JS after edits.
    $css_path = plugin_dir_path(__FILE__) . 'admin.css';
    $js_path = plugin_dir_path(__FILE__) . 'admin.js';
    wp_enqueue_style(
        'mdbb-admin-css',
        plugin_dir_url(__FILE__) . 'admin.css',
        array(),
        file_exists($css_path) ? filemtime($css_path) : '1.0.0'
    );
    wp_enqueue_script(
        'mdbb-admin',
        plugin_dir_url(__FILE__) . 'admin.js',
        array('jquery'),
        file_exists($js_path) ? filemtime($js_path) : '1.0.0',
        true
    );
    wp_enqueue_media();

    $all_pages = get_posts(array(
        'post_type' => 'page',
        'post_status' => array('publish', 'pending', 'future', 'private', 'draft'),
        'posts_per_page' => -1,
    ));
    $existing_pages = array();
    if (is_array($all_pages)) {
        foreach ($all_pages as $p) {
            $existing_pages[] = array(
                'title' => html_entity_decode($p->post_title, ENT_QUOTES, 'UTF-8'),
                'url' => wp_make_link_relative(get_permalink($p->ID))
            );
        }
    }

    file_put_contents(plugin_dir_path(__FILE__) . 'scratch_existing_pages.json', json_encode($existing_pages, JSON_PRETTY_PRINT));

    $md_file_order = get_option('mdbb_md_file_order', array());
    if (!is_array($md_file_order)) {
        $md_file_order = array();
    }

    wp_localize_script('mdbb-admin', 'mdbb_ajax', array(
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('mdbb_validate_nonce'),
        'existing_pages' => $existing_pages,
        'md_file_order' => array_values($md_file_order),
        // Design-system color variables resolved to concrete hex, so the Why
        // Choose icon color pickers can preview a chosen variable's color.
        'color_vars' => function_exists('mdbb_get_color_variable_values') ? mdbb_get_color_variable_values() : array()
    ));
}

function mdbb_render_admin_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $active_tab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'general';
    
    // Handle Hard Reset before headers/notices
    if (isset($_POST['mdbb_hard_reset'])) {
        check_admin_referer('mdbb_hard_reset_nonce', 'mdbb_hard_reset_nonce_field');
        if (current_user_can('manage_options')) {
            delete_option('mdbb_phone_number');
            delete_option('mdbb_button_text');
            delete_option('mdbb_locations_raw');
            delete_option('mdbb_locations_url');
            delete_option('mdbb_home_cta_bg_url');
            delete_option('mdbb_home_cta_bg_type');
            delete_option('mdbb_why_choose_icon');
            delete_option('mdbb_why_choose_icon_bg');
            delete_option('mdbb_why_choose_icon_color');
            delete_option('mdbb_nav_dropdown_structure');
            delete_option('mdbb_service_areas_heading');
            delete_option('mdbb_service_pages');
            delete_option('mdbb_supporting_pages');
            delete_option('mdbb_privacy_email');
            delete_option('mdbb_privacy_address');
            update_option('mdbb_seo_company_name', '');
            delete_option('mdbb_seo_services');
            delete_option('mdbb_seo_city_state');
            update_option('mdbb_seo_cta', '');
            delete_option('mdbb_seo_list_services');
            delete_option('mdbb_home_cta_title');
            delete_option('mdbb_home_cta_text');
            delete_option('mdbb_md_file_order');
            delete_option('mdbb_upload_type');
            
            // Delete all log files
            if (file_exists(MDBB_LOG_DIR) && is_dir(MDBB_LOG_DIR)) {
                $log_files = glob(MDBB_LOG_DIR . DIRECTORY_SEPARATOR . '*.json');
                if (is_array($log_files)) {
                    foreach ($log_files as $f) {
                        if (is_file($f)) {
                            unlink($f);
                        }
                    }
                }
            }
            echo '<div class="notice notice-success is-dismissible" style="max-width: 1000px; margin: 20px auto 0;"><p>Hard reset completed successfully. All options cleared and log files deleted.</p></div>';
            $_POST = array(); // Clear post variables
        }
    }
    
    echo '<div id="bdpg-wrap" class="wrap mdbb-dashboard-wrap" style="position: relative;">';
    
    // Hard Reset absolute positioned button top right
    echo '<form method="post" id="mdbb_hard_reset_form" style="position: absolute; top: 20px; right: 20px; z-index: 100;">';
    wp_nonce_field('mdbb_hard_reset_nonce', 'mdbb_hard_reset_nonce_field');
    echo '<button type="submit" name="mdbb_hard_reset" id="mdbb_hard_reset_btn" class="button mdbb-btn-danger">Hard Reset</button>';
    echo '</form>';
    
    echo '<h1>Breakdance PG</h1>';
    
    echo '<h2 class="nav-tab-wrapper">';
    echo '<a href="?page=md-breakdance-builder&tab=general" class="nav-tab ' . ($active_tab == 'general' ? 'nav-tab-active' : '') . '">General</a>';
    echo '<a href="?page=md-breakdance-builder&tab=seo" class="nav-tab ' . ($active_tab == 'seo' ? 'nav-tab-active' : '') . '">SEO Settings</a>';
    echo '</h2>';

    if ($active_tab === 'seo') {
        mdbb_render_seo_tab();
    } else {
        mdbb_render_general_tab();
    }
    
    // Add Overwrite Confirmation Modal
    echo '<div id="mdbb-overwrite-modal" class="mdbb-modal-overlay" style="display:none;">';
    echo '  <div class="mdbb-modal-card">';
    echo '    <h3 class="mdbb-modal-title">⚠️ Duplicate Pages Found</h3>';
    echo '    <p class="mdbb-modal-text">Some of the selected pages already exist on the site. If you proceed, these pages will be overwritten (old versions will be renamed and moved to Trash):</p>';
    echo '    <div class="mdbb-modal-list-wrapper">';
    echo '      <ul id="mdbb-existing-pages-list" class="mdbb-modal-list"></ul>';
    echo '    </div>';
    echo '    <div class="mdbb-modal-actions">';
    echo '      <button type="button" id="mdbb-modal-confirm-btn" class="button mdbb-btn-danger">Overwrite</button>';
    echo '      <button type="button" id="mdbb-modal-cancel-btn" class="button button-secondary">Cancel</button>';
    echo '    </div>';
    echo '  </div>';
    echo '</div>';

    // Add Unmatched Pages URL Modal
    echo '<div id="mdbb-unmatched-modal" class="mdbb-modal-overlay" style="display:none;">';
    echo '  <div class="mdbb-modal-card" style="max-width: 600px;">';
    echo '    <h3 class="mdbb-modal-title" style="color: #4f46e5;">🔗 Unmatched Pages Found</h3>';
    echo '    <p class="mdbb-modal-text" style="color: #475569;">The following pages were not found on the site. Please enter URLs manually, or click "Decline & use #" to default to "#":</p>';
    echo '    <div class="mdbb-modal-list-wrapper" style="max-height: 280px; padding: 20px;">';
    echo '      <div id="mdbb-unmatched-pages-list"></div>';
    echo '    </div>';
    echo '    <div class="mdbb-modal-actions">';
    echo '      <button type="button" id="mdbb-unmatched-confirm-btn" class="button button-primary">Apply URLs & Copy</button>';
    echo '      <button type="button" id="mdbb-unmatched-decline-btn" class="button button-secondary">Decline & use "#"</button>';
    echo '    </div>';
    echo '  </div>';
    echo '</div>';

    echo '</div>';
}

function mdbb_render_seo_tab()
{
    // Handle manual SEO generation and Saving
    if (isset($_POST['mdbb_generate_seo_descriptions_manual']) || isset($_POST['mdbb_save_seo'])) {
        check_admin_referer('mdbb_save_seo');
        
        update_option('mdbb_seo_company_name', sanitize_text_field(wp_unslash($_POST['mdbb_seo_company_name'])));
        update_option('mdbb_seo_services', sanitize_text_field(wp_unslash($_POST['mdbb_seo_services'])));
        update_option('mdbb_seo_city_state', sanitize_text_field(wp_unslash($_POST['mdbb_seo_city_state'])));
        update_option('mdbb_seo_cta', sanitize_text_field(wp_unslash($_POST['mdbb_seo_cta'])));
        update_option('mdbb_seo_list_services', sanitize_textarea_field(wp_unslash($_POST['mdbb_seo_list_services'])));
        
        if (isset($_POST['mdbb_generate_seo_descriptions_manual'])) {
            if (function_exists('mdbb_generate_seo_descriptions')) {
                mdbb_generate_seo_descriptions();
                echo '<div class="notice notice-success"><p>SEO Settings saved and descriptions generated.</p></div>';
            }
        } else {
            echo '<div class="notice notice-success"><p>SEO Settings saved.</p></div>';
        }
    }

    // Default values logic
    // [Company Name] falls back to the WordPress Site Title from global settings
    // whenever it is unset or blank.
    $company_name = get_option('mdbb_seo_company_name');
    if ($company_name === false || $company_name === '') {
        $company_name = get_bloginfo('name');
    }

    $services_val = get_option('mdbb_seo_services', '');

    $city_state = get_option('mdbb_seo_city_state', '');

    // [CTA] defaults to the General tab "Button Text" value, then to the literal.
    $cta = get_option('mdbb_seo_cta');
    if ($cta === false || $cta === '') {
        $button_text = get_option('mdbb_button_text', '');
        $cta = ($button_text !== '') ? $button_text : 'Schedule A Free Estimate!';
    }

    // [List of a few Services] is pulled in the order the service pages were
    // created (oldest post_date first), matching how they are ordered on the site.
    $list_services = get_option('mdbb_seo_list_services', '');
    if (empty($list_services)) {
        $services_arr = function_exists('mdbb_get_service_pages') ? mdbb_get_service_pages() : get_option('mdbb_service_pages', []);
        $service_rows = [];
        if (is_array($services_arr)) {
            foreach ($services_arr as $slug => $info) {
                if (empty($info['page_name'])) {
                    continue;
                }
                $post = (!empty($info['post_id']) && function_exists('get_post')) ? get_post((int) $info['post_id']) : null;
                $service_rows[] = [
                    'name' => $info['page_name'],
                    'date' => ($post && isset($post->post_date)) ? $post->post_date : '',
                ];
            }
            usort($service_rows, function ($a, $b) {
                return strcmp($a['date'], $b['date']);
            });
        }
        $service_names = array_map(function ($row) {
            return $row['name'];
        }, $service_rows);
        $list_services = implode(', ', $service_names);
    }

    echo '<form method="post">';
    wp_nonce_field('mdbb_save_seo');
    echo '<table class="form-table"><tbody>';
    
    echo '<tr><th scope="row"><label for="mdbb_seo_company_name">[Company Name]</label></th>';
    echo '<td><input name="mdbb_seo_company_name" id="mdbb_seo_company_name" type="text" class="regular-text" value="' . esc_attr($company_name) . '"></td></tr>';

    echo '<tr><th scope="row"><label for="mdbb_seo_services">[Services]</label></th>';
    echo '<td><input name="mdbb_seo_services" id="mdbb_seo_services" type="text" class="regular-text" value="' . esc_attr($services_val) . '"></td></tr>';

    echo '<tr><th scope="row"><label for="mdbb_seo_city_state">[City, State]</label></th>';
    echo '<td><input name="mdbb_seo_city_state" id="mdbb_seo_city_state" type="text" class="regular-text" value="' . esc_attr($city_state) . '"></td></tr>';

    echo '<tr><th scope="row"><label for="mdbb_seo_cta">[CTA]</label></th>';
    echo '<td><input name="mdbb_seo_cta" id="mdbb_seo_cta" type="text" class="regular-text" value="' . esc_attr($cta) . '"></td></tr>';

    echo '<tr><th scope="row"><label for="mdbb_seo_list_services">[List of a few Services]</label></th>';
    echo '<td><textarea name="mdbb_seo_list_services" id="mdbb_seo_list_services" rows="5" class="large-text">' . esc_textarea($list_services) . '</textarea></td></tr>';

    echo '</tbody></table>';
    
    echo '<p class="submit">';
    submit_button('Add SEO info', 'primary', 'mdbb_generate_seo_descriptions_manual', false);
    echo '</p>';
    
    echo '</form>';
}

function mdbb_render_general_tab()
{
    $result = null;
    if (isset($_POST['mdbb_generate_pages']) || isset($_POST['mdbb_replace_pages'])) {
        check_admin_referer('mdbb_generate_pages');
        $result = mdbb_handle_generate_pages();
    }

    $locations_raw = '';
    if (isset($_POST['mdbb_locations'])) {
        $locations_raw = sanitize_textarea_field(wp_unslash($_POST['mdbb_locations']));
    } else {
        $locations_raw = get_option('mdbb_locations_raw', '');
    }

    $locations_url = '';
    if (isset($_POST['mdbb_locations_url'])) {
        $locations_url = esc_url_raw(wp_unslash($_POST['mdbb_locations_url']));
    } else {
        $locations_url = get_option('mdbb_locations_url', '');
    }

    $home_cta_bg_url = '';
    if (isset($_POST['mdbb_home_cta_bg_url'])) {
        $home_cta_bg_url = esc_url_raw(wp_unslash($_POST['mdbb_home_cta_bg_url']));
    } else {
        $home_cta_bg_url = get_option('mdbb_home_cta_bg_url', '');
    }

    $home_cta_bg_type = '';
    if (isset($_POST['mdbb_home_cta_bg_type'])) {
        $home_cta_bg_type = sanitize_key(wp_unslash($_POST['mdbb_home_cta_bg_type']));
    } else {
        $home_cta_bg_type = get_option('mdbb_home_cta_bg_type', 'image');
    }
    if (!in_array($home_cta_bg_type, array('image', 'video'), true)) {
        $home_cta_bg_type = 'image';
    }

    // Global "Why Choose" icon (stored as JSON {slug,name,svgCode,iconSetSlug}).
    $why_choose_icon = array();
    $why_choose_icon_json = get_option('mdbb_why_choose_icon', '');
    if ($why_choose_icon_json) {
        $decoded_icon = json_decode($why_choose_icon_json, true);
        if (is_array($decoded_icon)) {
            $why_choose_icon = $decoded_icon;
        }
    }
    $why_choose_icon_slug = isset($why_choose_icon['slug']) ? $why_choose_icon['slug'] : '';
    $why_choose_icon_set = isset($why_choose_icon['iconSetSlug']) ? $why_choose_icon['iconSetSlug'] : '';
    $why_choose_icon_svg = isset($why_choose_icon['svgCode']) ? $why_choose_icon['svgCode'] : '';
    $why_choose_icon_name = isset($why_choose_icon['name']) ? $why_choose_icon['name'] : '';
    $why_choose_icon_bg = get_option('mdbb_why_choose_icon_bg', '');
    $why_choose_icon_bg_picker = preg_match('/^#([0-9a-f]{6}|[0-9a-f]{3})$/i', $why_choose_icon_bg) ? $why_choose_icon_bg : '#4f46e5';
    $why_choose_icon_color = get_option('mdbb_why_choose_icon_color', '');
    $why_choose_icon_color_picker = preg_match('/^#([0-9a-f]{6}|[0-9a-f]{3})$/i', $why_choose_icon_color) ? $why_choose_icon_color : '#ffffff';

    $privacy_email = get_option('mdbb_privacy_email', '');
    $privacy_address = get_option('mdbb_privacy_address', '');
    $stored_button_text = get_option('mdbb_button_text', '');

    $locations_preview_group1 = '';
    $locations_preview_group2 = '';
    $locations_preview_main = '';
    
    if (!empty($locations_raw) && function_exists('mdbb_prepare_locations_groups')) {
        $locations_groups = mdbb_prepare_locations_groups($locations_raw);
        if (is_array($locations_groups)) {
            $locations_preview_group1 = isset($locations_groups['group1']) ? $locations_groups['group1'] : '';
            $locations_preview_group2 = isset($locations_groups['group2']) ? $locations_groups['group2'] : '';
            $locations_preview_main = isset($locations_groups['main_group']) ? $locations_groups['main_group'] : '';
        }
    }

    if (is_array($result)) {
        if (!empty($result['errors'])) {
            echo '<div class="notice notice-error"><p>';
            echo esc_html(implode(' | ', $result['errors']));
            echo '</p></div>';
        }
        if (!empty($result['warnings'])) {
            echo '<div class="notice notice-warning"><p><strong>Warnings (pages generated anyway):</strong></p>';
            echo '<p class="mdbb-prelines">' . esc_html(implode("\n", $result['warnings'])) . '</p></div>';
        }
        if (!empty($result['created'])) {
            echo '<div class="notice notice-success"><p>';
            echo esc_html('Created pages: ' . count($result['created']));
            echo '</p></div>';
        }
    }
    
    // Current phone value (the "Current Phone Configuration" display lives in
    // the Post-Generation Setup section below the Generated pages overview).
    $stored_phone = get_option('mdbb_phone_number', '');

    echo '<form method="post" enctype="multipart/form-data" id="mdbb-generator-form">';
    wp_nonce_field('mdbb_generate_pages');
    // ── Section 1: Business Info ──────────────────────────────────────────────
    echo '<div class="mdbb-section">';
    echo '<h3 class="mdbb-section__title">Business Info</h3>';
    echo '<div class="mdbb-grid">';
    echo '<div class="mdbb-field"><label for="mdbb_phone">Phone</label>';
    echo '<input name="mdbb_phone" id="mdbb_phone" type="text" class="regular-text" pattern="\d{3}-\d{3}-\d{4}" placeholder="123-456-7890" value="' . esc_attr($stored_phone) . '" required></div>';
    echo '<div class="mdbb-field"><label for="mdbb_privacy_email">Email</label>';
    echo '<input name="mdbb_privacy_email" id="mdbb_privacy_email" type="email" class="regular-text" placeholder="email@example.com" value="' . esc_attr($privacy_email) . '"></div>';
    echo '<div class="mdbb-field"><label for="mdbb_locations_url">Iframe URL</label>';
    echo '<input name="mdbb_locations_url" id="mdbb_locations_url" type="url" class="regular-text" placeholder="https://maps.google.com/..." value="' . esc_attr($locations_url) . '"></div>';
    echo '<div class="mdbb-field"><label for="mdbb_privacy_address">Address For Privacy Policy</label>';
    echo '<input name="mdbb_privacy_address" id="mdbb_privacy_address" type="text" class="regular-text" placeholder="123 Main St, City, State" value="' . esc_attr($privacy_address) . '"></div>';
    echo '<div class="mdbb-field mdbb-field--full"><label for="mdbb_button_text">Button Text</label>';
    echo '<input name="mdbb_button_text" id="mdbb_button_text" type="text" class="regular-text" placeholder="Get A Free Estimate!" value="' . esc_attr($stored_button_text) . '" required>';
    echo '<p class="description">This text will be used for all CTA buttons across all generated pages.</p></div>';
    $service_areas_heading = get_option('mdbb_service_areas_heading', '');
    echo '<div class="mdbb-field mdbb-field--full"><label for="mdbb_service_areas_heading">Service Areas Heading</label>';
    echo '<input name="mdbb_service_areas_heading" id="mdbb_service_areas_heading" type="text" class="regular-text" value="' . esc_attr($service_areas_heading) . '">';
    echo '<p class="description">Replaces &ldquo;Proudly Serving the Following Areas&rdquo; on the generated Service Areas page. Leave empty to keep the template default.</p></div>';
    echo '</div>'; // .mdbb-grid
    echo '</div>'; // Section 1

    echo '<div class="mdbb-divider"></div>';

    // ── Section 2: Media & Branding ───────────────────────────────────────────
    echo '<div class="mdbb-section">';
    echo '<h3 class="mdbb-section__title">Media &amp; Branding</h3>';
    echo '<div class="mdbb-grid">';
    echo '<div class="mdbb-field mdbb-field--full"><label for="mdbb_home_cta_bg_url">Global CTA Background</label>';
    echo '<div class="mdbb-radio-group" id="mdbb_home_cta_bg_type_toggle" role="radiogroup" aria-label="CTA background type">';
    echo '<span class="mdbb-radio-button">';
    echo '<input type="radio" class="mdbb-radio-button__input" name="mdbb_home_cta_bg_type" id="mdbb_cta_bg_type_image" value="image"' . checked($home_cta_bg_type, 'image', false) . '>';
    echo '<label class="mdbb-radio-button__label" for="mdbb_cta_bg_type_image">Image</label>';
    echo '</span>';
    echo '<span class="mdbb-radio-button">';
    echo '<input type="radio" class="mdbb-radio-button__input" name="mdbb_home_cta_bg_type" id="mdbb_cta_bg_type_video" value="video"' . checked($home_cta_bg_type, 'video', false) . '>';
    echo '<label class="mdbb-radio-button__label" for="mdbb_cta_bg_type_video">Video</label>';
    echo '</span>';
    echo '</div>';
    echo '<input name="mdbb_home_cta_bg_url" id="mdbb_home_cta_bg_url" type="text" class="regular-text" placeholder="https://example.com/background.jpg" value="' . esc_attr($home_cta_bg_url) . '">';
    echo ' <button type="button" id="mdbb_home_cta_bg_select" class="button button-secondary">Select Media</button>';
    echo '<p class="description" id="mdbb_home_cta_bg_hint">Choose whether the CTA background is an image or a video, then pick the media or paste a URL.</p>';
    echo '<img id="mdbb_home_cta_bg_preview" class="mdbb-media-preview" src="' . esc_attr($home_cta_bg_url) . '" style="display: ' . ($home_cta_bg_url && $home_cta_bg_type !== 'video' ? 'block' : 'none') . ';">';
    echo '<video id="mdbb_home_cta_bg_preview_video" class="mdbb-media-preview" src="' . esc_attr($home_cta_bg_url) . '" muted loop playsinline style="display: ' . ($home_cta_bg_url && $home_cta_bg_type === 'video' ? 'block' : 'none') . ';"></video>';
    echo '</div>'; // Global CTA Background field

    // Global "Why Choose" item icon picker (applies to Home, Service, Supporting).
    // Reorganised as a segmented source switcher (Default / From set / Custom)
    // with a shared, collapsible "Icon styles" section below it.
    echo '<div class="mdbb-field mdbb-field--full"><label>Why Choose Icon</label>';
    echo '<input type="hidden" name="mdbb_why_choose_icon_slug" id="mdbb_why_choose_icon_slug" value="' . esc_attr($why_choose_icon_slug) . '">';
    echo '<input type="hidden" name="mdbb_why_choose_icon_set" id="mdbb_why_choose_icon_set" value="' . esc_attr($why_choose_icon_set) . '">';

    // Default icon defined in the template (shown so the user can see what will be
    // generated when no custom icon is picked).
    $default_icon = function_exists('mdbb_get_default_why_choose_icon') ? mdbb_get_default_why_choose_icon() : null;
    $default_icon_svg = (is_array($default_icon) && isset($default_icon['svgCode'])) ? $default_icon['svgCode'] : '';
    $default_icon_name = (is_array($default_icon) && isset($default_icon['name'])) ? $default_icon['name'] : '';
    $default_icon_bg = (is_array($default_icon) && isset($default_icon['background'])) ? $default_icon['background'] : '';
    // Breakdance palette variables aren't defined in wp-admin, so append a concrete
    // fallback colour to keep the template's default background visible in the preview.
    $default_icon_bg_css = mdbb_css_var_fallback($default_icon_bg, '#000000');
    $default_icon_color = (is_array($default_icon) && isset($default_icon['color'])) ? $default_icon['color'] : '';
    $default_icon_color_css = mdbb_css_var_fallback($default_icon_color, '#ffffff');

    // Active source tab: a pasted custom SVG, a picked stock icon, or the template
    // default. This single value is the source of truth used when generating.
    $is_custom_icon = ($why_choose_icon_set === 'Custom');
    $has_icon_selection = ($why_choose_icon_slug !== '' || $is_custom_icon);
    $icon_source = $is_custom_icon ? 'custom' : ($why_choose_icon_slug !== '' ? 'set' : 'default');
    echo '<input type="hidden" name="mdbb_why_choose_icon_source" id="mdbb_why_choose_icon_source" value="' . esc_attr($icon_source) . '">';
    echo '<input type="hidden" name="mdbb_why_choose_icon_custom" id="mdbb_why_choose_icon_custom" value="' . esc_attr($is_custom_icon ? $why_choose_icon_svg : '') . '">';

    // Effective-icon preview (glyph + shared background/glyph colour).
    $preview_svg = $has_icon_selection ? $why_choose_icon_svg : $default_icon_svg;
    $preview_name = $has_icon_selection ? $why_choose_icon_name : $default_icon_name;
    $preview_bg = ($why_choose_icon_bg !== '') ? $why_choose_icon_bg : $default_icon_bg_css;
    $preview_color = ($why_choose_icon_color !== '') ? $why_choose_icon_color : $default_icon_color_css;
    $preview_style_parts = array();
    if ($preview_bg !== '') { $preview_style_parts[] = 'background:' . $preview_bg; }
    if ($preview_color !== '') { $preview_style_parts[] = 'color:' . $preview_color; }
    $preview_style = !empty($preview_style_parts) ? ' style="' . esc_attr(implode(';', $preview_style_parts)) . ';"' : '';

    echo '<div id="mdbb_icon_current" class="mdbb-icon-current" data-default-svg="' . esc_attr($default_icon_svg) . '" data-default-name="' . esc_attr($default_icon_name) . '" data-default-bg="' . esc_attr($default_icon_bg_css) . '" data-default-color="' . esc_attr($default_icon_color_css) . '">';
    echo '<span id="mdbb_icon_current_label" class="mdbb-icon-current__label">' . ($has_icon_selection ? 'Selected:' : 'Template default:') . '</span> ';
    echo '<span id="mdbb_icon_current_preview" class="mdbb-icon-current__preview"' . $preview_style . '>' . $preview_svg . '</span> ';
    echo '<span id="mdbb_icon_current_name" class="mdbb-icon-current__name">' . esc_html($preview_name) . '</span>';
    echo '</div>';

    // ── Source switcher (segmented tabs) ──────────────────────────────────────
    echo '<div class="mdbb-segmented" role="tablist" aria-label="Why Choose icon source">';
    $icon_sources = array('default' => 'Default', 'set' => 'From set', 'custom' => 'Custom');
    foreach ($icon_sources as $src_val => $src_label) {
        $active = ($icon_source === $src_val);
        echo '<button type="button" class="mdbb-segmented__btn' . ($active ? ' is-active' : '') . '" data-icon-source="' . esc_attr($src_val) . '" aria-pressed="' . ($active ? 'true' : 'false') . '">' . esc_html($src_label) . '</button>';
    }
    echo '</div>';

    // Panel: Default (no controls — uses each template's built-in icon).
    echo '<div class="mdbb-icon-panel" data-icon-panel="default"' . ($icon_source === 'default' ? '' : ' style="display:none;"') . '>';
    echo '<p class="description">Uses each template\'s built-in Why Choose icon. Nothing to configure here &mdash; switch to &ldquo;From set&rdquo; or &ldquo;Custom&rdquo; to override it.</p>';
    echo '</div>';

    // Panel: From set (Breakdance icon-library search).
    echo '<div class="mdbb-icon-panel" data-icon-panel="set"' . ($icon_source === 'set' ? '' : ' style="display:none;"') . '>';
    echo '<div class="mdbb-icon-controls">';
    // Always default to "All icon sets": preselecting the saved icon's set
    // silently narrowed searches (e.g. "Check" lives in FontAwesome Solid and
    // was invisible while the filter sat on IcoMoon).
    $icon_filter_default = '';
    echo '<select id="mdbb_icon_set_filter" class="mdbb-icon-set-filter">';
    echo '<option value=""' . selected($icon_filter_default, '', false) . '>All icon sets</option>';
    if (function_exists('mdbb_icon_sets')) {
        foreach (mdbb_icon_sets() as $set_name) {
            echo '<option value="' . esc_attr($set_name) . '"' . selected($icon_filter_default, $set_name, false) . '>' . esc_html($set_name) . '</option>';
        }
    }
    echo '</select> ';
    echo '<input type="text" id="mdbb_icon_search" class="regular-text" placeholder="Search icons (e.g. check, phone, star)...">';
    echo ' <button type="button" id="mdbb_icon_search_btn" class="button button-secondary">Search</button>';
    echo '</div>';
    echo '<div id="mdbb_icon_results" class="mdbb-icon-grid"></div>';
    echo '<div id="mdbb_icon_status" class="description" style="display:none;"></div>';
    echo '<button type="button" id="mdbb_icon_load_more" class="button button-secondary" style="display:none; margin-top:10px;">Load more</button>';
    echo '</div>';

    // Panel: Custom SVG (paste markup or upload an .svg file).
    echo '<div class="mdbb-icon-panel" data-icon-panel="custom"' . ($icon_source === 'custom' ? '' : ' style="display:none;"') . '>';
    echo '<div class="mdbb-stack mdbb-stack--sm">';
    echo '<textarea id="mdbb_icon_custom_svg" class="large-text" rows="4" placeholder="Paste &lt;svg&gt; … &lt;/svg&gt; markup">' . ($is_custom_icon ? esc_textarea($why_choose_icon_svg) : '') . '</textarea>';
    echo '<div class="mdbb-row">';
    echo '<input type="file" id="mdbb_icon_custom_file" accept=".svg,image/svg+xml">';
    echo '<button type="button" id="mdbb_icon_custom_apply" class="button button-secondary">Use this SVG</button>';
    echo '</div>';
    echo '<p class="description">Raster art embedded via &lt;image&gt; is allowed; scripts, event handlers and external references are stripped on save.</p>';
    echo '</div>';
    echo '</div>';

    // ── Shared icon styles (background & glyph colour), collapsed by default ───
    // Variable suggestions for the colour inputs (any value can still be typed).
    $color_vars = function_exists('mdbb_get_color_variables') ? mdbb_get_color_variables() : array();
    // Offer every design-system variable that resolves to an actual color in
    // Breakdance's palette CSS (not just the ones referenced by the page
    // templates). This also drops dangling references to deleted palette
    // entries. If the palette CSS can't be read, fall back to the
    // template-scraped list.
    if (function_exists('mdbb_get_color_variable_values')) {
        $resolved_var_values = mdbb_get_color_variable_values();
        if (!empty($resolved_var_values)) {
            $color_vars = array_keys($resolved_var_values);
            sort($color_vars);
        }
    }
    if (!empty($color_vars)) {
        echo '<datalist id="mdbb_color_vars_list">';
        foreach ($color_vars as $var_name) {
            echo '<option value="var(' . esc_attr($var_name) . ')">';
        }
        echo '</datalist>';
    }

    $bg_active = ($why_choose_icon_bg !== '');
    $color_active = ($why_choose_icon_color !== '');
    // Open the styles section automatically when a custom colour is already set.
    $styles_open = ($bg_active || $color_active) ? ' open' : '';
    echo '<details class="mdbb-accordion mdbb-icon-styles"' . $styles_open . '>';
    echo '<summary class="mdbb-accordion__summary">Icon styles (background &amp; color)</summary>';
    echo '<div class="mdbb-accordion__body">';

    echo '<div class="mdbb-icon-bg-row mdbb-stack mdbb-stack--sm">';
    echo '<label class="mdbb-checkline"><input type="checkbox" id="mdbb_icon_bg_toggle"' . checked($bg_active, true, false) . '> Set a custom icon background color</label>';
    echo '<div class="mdbb-row mdbb-icon-bg-controls" id="mdbb_icon_bg_controls"' . ($bg_active ? '' : ' style="display:none;"') . '>';
    echo '<input type="color" id="mdbb_why_choose_icon_bg_picker" class="mdbb-color-swatch" value="' . esc_attr($why_choose_icon_bg_picker) . '">';
    // The submitted value lives in a hidden field; it's driven by the color
    // picker (custom color) or the variable dropdown (design-system color).
    echo '<input type="hidden" name="mdbb_why_choose_icon_bg" id="mdbb_why_choose_icon_bg" value="' . esc_attr($why_choose_icon_bg) . '">';
    $bg_var_prefill = (strpos($why_choose_icon_bg, 'var(') === 0) ? $why_choose_icon_bg : '';
    echo '<input type="text" id="mdbb_icon_bg_var" class="mdbb-color-var" list="mdbb_color_vars_list" autocomplete="off" spellcheck="false" value="' . esc_attr($bg_var_prefill) . '" placeholder="Choose variable" aria-label="Use a design-system color variable">';
    echo '</div>';
    echo '<p class="description">Leave unchecked to keep the icon background defined in the template.</p>';
    echo '</div>';

    echo '<div class="mdbb-icon-color-row mdbb-stack mdbb-stack--sm">';
    echo '<label class="mdbb-checkline"><input type="checkbox" id="mdbb_icon_color_toggle"' . checked($color_active, true, false) . '> Set a custom icon color</label>';
    echo '<div class="mdbb-row mdbb-icon-color-controls" id="mdbb_icon_color_controls"' . ($color_active ? '' : ' style="display:none;"') . '>';
    echo '<input type="color" id="mdbb_why_choose_icon_color_picker" class="mdbb-color-swatch" value="' . esc_attr($why_choose_icon_color_picker) . '">';
    echo '<input type="hidden" name="mdbb_why_choose_icon_color" id="mdbb_why_choose_icon_color" value="' . esc_attr($why_choose_icon_color) . '">';
    $color_var_prefill = (strpos($why_choose_icon_color, 'var(') === 0) ? $why_choose_icon_color : '';
    echo '<input type="text" id="mdbb_icon_color_var" class="mdbb-color-var" list="mdbb_color_vars_list" autocomplete="off" spellcheck="false" value="' . esc_attr($color_var_prefill) . '" placeholder="Choose variable" aria-label="Use a design-system color variable">';
    echo '</div>';
    echo '<p class="description">Leave unchecked to keep the icon color defined in the template.</p>';
    echo '</div>';

    echo '</div>'; // .mdbb-accordion__body
    echo '</details>';

    echo '<p class="description">Pick one icon used for every Why Choose item on Home, Service and Supporting pages.</p>';
    echo '</div>'; // Why Choose Icon field
    echo '</div>'; // .mdbb-grid
    echo '</div>'; // Section 2

    echo '<div class="mdbb-divider"></div>';

    // ── Section 3: Locations ──────────────────────────────────────────────────
    // (Footer Locations and the Navigation & Sitemap tools live in the
    // Post-Generation Setup section below the Generated pages overview.)
    echo '<div class="mdbb-section">';
    echo '<h3 class="mdbb-section__title">Locations</h3>';
    echo '<div class="mdbb-grid">';
    echo '<div class="mdbb-field mdbb-field--full"><label for="mdbb_locations">Locations (one per line)</label>';
    echo '<textarea name="mdbb_locations" id="mdbb_locations" rows="8" class="large-text" placeholder="Rock Hill, SC&#10;Fort Mill, SC&#10;Monroe, NC&#10;Indian Land, SC&#10;Waxhaw, NC">' . esc_textarea($locations_raw) . '</textarea></div>';
    echo '</div>'; // .mdbb-grid
    echo '</div>'; // Section 3

    echo '<div class="mdbb-divider"></div>';

    // ── Section 4: Page Content ───────────────────────────────────────────────
    echo '<div class="mdbb-section">';
    echo '<h3 class="mdbb-section__title">Page Content</h3>';
    echo '<div class="mdbb-stack">';
    echo '<div class="mdbb-field"><label for="mdbb_md_files" id="mdbb_files_label">Upload Files (.md, .xlsx, .tsv)</label>';
    echo '<div class="mdbb-row">';
    echo '<input name="mdbb_md_files[]" id="mdbb_md_files" type="file" accept=".md,.xlsx,.tsv" multiple>';
    echo '<button type="button" id="mdbb_md_files_clear" class="button button-secondary" style="display:none;">Clear files</button>';
    echo '</div>';
    echo '<p class="description">Select Markdown (.md), Excel (.xlsx), or Tab-Separated (.tsv) files.</p>';
    echo '</div>'; // Upload Files field

    // Rarely-used text-input alternatives, tucked into a collapsed accordion so
    // they don't clutter/confuse the main flow (the .md/.xlsx/.tsv upload above is
    // the primary path).
    // echo '<details class="mdbb-accordion mdbb-accordion--wide">';
    // echo '<summary class="mdbb-accordion__summary">Paste page data as text instead (Home / About / Service TSV) — advanced, rarely needed</summary>';
    // echo '<div class="mdbb-accordion__body">';

    // echo '<p><label for="mdbb_home_textarea"><strong>Home Page Data (Textarea)</strong></label></p>';
    // echo '<textarea name="mdbb_home_textarea" id="mdbb_home_textarea" rows="6" class="large-text" placeholder="Enter Home Page content..."></textarea>';

    // echo '<p style="margin-top:14px;"><label for="mdbb_about_textarea"><strong>About Us Page Data (Textarea)</strong></label></p>';
    // echo '<textarea name="mdbb_about_textarea" id="mdbb_about_textarea" rows="6" class="large-text" placeholder="Enter About Us Page content..."></textarea>';

    // echo '<p style="margin-top:14px;"><label for="mdbb_service_pages_textarea"><strong>Service Pages Data (Textarea - TSV format)</strong></label></p>';
    // echo '<textarea name="mdbb_service_pages_textarea" id="mdbb_service_pages_textarea" rows="10" class="large-text" placeholder="PageTitle&#9;SeoTitle&#9;SeoMeta&#9;..."></textarea>';
    // echo '<p class="description">Paste tab-separated values (TSV) where the first row contains column headers.</p>';

    // echo '</div>'; // .mdbb-accordion__body
    // echo '</details>';

    echo '<div class="mdbb-field"><label for="mdbb_supporting_pages_textarea">Supporting Pages Data (Textarea - TSV format)</label>';
    echo '<textarea name="mdbb_supporting_pages_textarea" id="mdbb_supporting_pages_textarea" rows="10" class="large-text" placeholder="Page Title&#9;SEO Title Tag&#9;SEO Meta Description&#9;URL Slug&#9;H1&#9;..."></textarea><p class="description">Paste tab-separated values (TSV) for supporting pages. First row = column headers. Supports dynamic Benefit/Why Choose/Service/FAQ items.</p></div>';
    echo '</div>'; // .mdbb-stack (Page Content)
    echo '</div>'; // Section 4

    echo '<div class="mdbb-divider"></div>';

    // ── Section 5: Generate ───────────────────────────────────────────────────
    echo '<div class="mdbb-section">';
    echo '<h3 class="mdbb-section__title">Generate</h3>';
    echo '<div class="mdbb-field">';
    echo '<input type="hidden" name="mdbb_md_selection_mode" id="mdbb_md_selection_mode" value="all">';
    echo '<p><label><input type="checkbox" id="mdbb_select_all_pages" checked> Select all</label></p>';
    echo '<fieldset class="mdbb-fieldset">';
    echo '<legend><strong>Choose pages to generate</strong></legend>';
    echo '<p><label><input type="checkbox" class="mdbb-page-target" name="mdbb_generate_targets[]" value="markdown" checked> Pages (from markdown files / textarea)</label></p>';
    echo '<div id="mdbb_md_pages_list" class="mdbb-indent"></div>';
    echo '<div class="mdbb-divider mdbb-divider--tight"></div>';
    echo '<p><label><input type="checkbox" class="mdbb-page-target" name="mdbb_generate_targets[]" value="privacy-policy" checked> Privacy Policy</label></p>';
    echo '<p><label><input type="checkbox" class="mdbb-page-target" name="mdbb_generate_targets[]" value="mobile-terms" checked> Mobile Terms of Service</label></p>';
    echo '<p><label><input type="checkbox" class="mdbb-page-target" name="mdbb_generate_targets[]" value="service-areas" checked> Service Areas</label></p>';
    echo '<p><label><input type="checkbox" class="mdbb-page-target" name="mdbb_generate_targets[]" value="sitemap" checked> Sitemap</label></p>';
    echo '</fieldset>';
    echo '</div>'; // Page Generation Control field
    echo '</div>'; // Section 5
    echo '<div style="display: flex; gap: 15px; margin-top: 20px;">';
    submit_button('Generate Pages', 'primary', 'mdbb_generate_pages_btn', false);
    echo '<input type="hidden" name="mdbb_generate_pages" value="1">';
    echo '<input type="hidden" name="mdbb_replace_pages" id="mdbb_replace_pages_input" value="">';
    echo '</div>';
    echo '</form>';

    $services = mdbb_get_service_pages();

    $supporting = mdbb_get_supporting_pages();
    echo '<h2>Generated pages</h2>';
    mdbb_render_pages_overview_table($services, $supporting);

    // ── Post-Generation Setup ─────────────────────────────────────────────────
    // Everything the user needs AFTER pages are generated, in one place: the
    // phone values to paste into the header, the ordered footer locations, and
    // the navigation/sitemap tools.
    echo '<div class="mdbb-divider"></div>';
    echo '<div class="mdbb-section">';
    echo '<h3 class="mdbb-section__title">Post-Generation Setup</h3>';
    echo '<div class="mdbb-grid">';

    // Current phone configuration (User Input + the tel: format used in links).
    echo '<div class="mdbb-field"><label>Current Phone Configuration</label>';
    if ($stored_phone) {
        $digits = preg_replace('/\D/', '', $stored_phone);
        // Assuming US number, ensure +1 prefix if 10 digits.
        if (strlen($digits) === 10) {
            $digits = '1' . $digits;
        }
        $formatted_tel = 'tel:+' . $digits;
        echo '<p style="margin: 0;"><strong>User Input:</strong> ' . esc_html($stored_phone) . '</p>';
        echo '<p style="margin: 0;"><strong>Formatted:</strong> <code>' . esc_html($formatted_tel) . '</code></p>';
    } else {
        echo '<p class="description">Not configured yet &mdash; fill in the Phone field above and generate pages.</p>';
    }
    echo '</div>';

    // Footer Locations: ordered copy source for the footer.
    echo '<div class="mdbb-field"><label for="mdbb_locations_main_preview">Footer Locations</label>';
    echo '<textarea readonly rows="8" class="large-text" id="mdbb_locations_main_preview">' . esc_textarea($locations_preview_main) . '</textarea></div>';

    // Navigation & Sitemap tools (locked until pages have been generated).
    echo '<div class="mdbb-field mdbb-field--full">';
    $grid_disabled = empty($locations_raw) ? ' disabled' : '';
    $services_list = $services;
    $services_disabled = empty($services_list) ? ' disabled' : '';

    // These tools only make sense once pages exist: before generation there is
    // no sitemap structure and no service page URLs to match. Keep them in a
    // locked, non-expandable accordion until then (unlocks automatically on the
    // post-generate reload).
    $nav_tools_locked = empty($services_list);
    echo '<details class="mdbb-accordion mdbb-nav-tools' . ($nav_tools_locked ? ' is-locked' : '') . '" id="mdbb_nav_tools">';
    if ($nav_tools_locked) {
        echo '<summary class="mdbb-accordion__summary">Navigation &amp; Sitemap tools <span class="mdbb-nav-tools__hint">— available after you generate pages (the sitemap and service page URLs don\'t exist yet)</span></summary>';
    } else {
        echo '<summary class="mdbb-accordion__summary">Navigation &amp; Sitemap tools (header dropdown, Service Areas, sitemap)</summary>';
    }
    echo '<div class="mdbb-accordion__body">';

    $pre_rendered_grid_json = '';
    if (empty($grid_disabled)) {
        $pre_rendered_grid_json = mdbb_generate_header_grid_json_string($locations_raw);
    }
    $pre_rendered_services_json = '';
    if (empty($services_disabled)) {
        $pre_rendered_services_json = mdbb_generate_header_services_json_string($services_list);
    }

    echo '<textarea id="mdbb_header_grid_json_val" style="display:none;">' . esc_textarea($pre_rendered_grid_json) . '</textarea>';
    echo '<textarea id="mdbb_header_services_json_val" style="display:none;">' . esc_textarea($pre_rendered_services_json) . '</textarea>';

    echo '<div class="mdbb-stack actions">';
    echo '<div class="mdbb-row"><button type="button" id="mdbb_copy_header_grid_json" class="button button-secondary"' . $grid_disabled . '>Copy Service Areas</button><span id="mdbb_copy_status" class="mdbb-status" style="display: none;"></span></div>';
    echo '<div class="mdbb-row"><button type="button" id="mdbb_copy_header_services_json" class="button button-secondary"' . $services_disabled . '>Copy Header Services</button><span id="mdbb_copy_services_status" class="mdbb-status" style="display: none;"></span></div>';
    echo '</div>';

    // Custom Nav Dropdown Generator
    $template_path = plugin_dir_path(__FILE__) . 'templates/header-services-supporting.json';
    $custom_nav_base_json = '';
    if (file_exists($template_path)) {
        $custom_nav_base_json = file_get_contents($template_path);
    }
    echo '<textarea id="mdbb_custom_nav_base_json" style="display:none;">' . esc_textarea($custom_nav_base_json) . '</textarea>';
    echo '<div class="mdbb-divider"></div>';
    echo '<h4 class="mdbb-subhead">Custom Nav Dropdown Generator</h4>';
    echo '<p class="description">Format: Service Title on one line, followed by its Supporting Pages prefixed with <code>&gt; </code>.</p>';
    echo '<div class="mdbb-stack">';
    // Pre-fill from the saved option so the structure survives page reloads
    // (autosaved via AJAX as the user types).
    $nav_structure_saved = get_option('mdbb_nav_dropdown_structure', '');
    echo '<textarea id="mdbb_services_supporting_menu_structure" rows="6" class="large-text" placeholder="EV Chargers&#10;> Dedicated Circuit Installation for EV Chargers&#10;> Level 2 EV Charger Installation&#10;Panel Troubleshooting&#10;> Electrical Panel Upgrade Services">' . esc_textarea($nav_structure_saved) . '</textarea>';
    echo '<div class="mdbb-row">';
    echo '<button type="button" id="mdbb_generate_custom_nav_dropdown" class="button button-primary" disabled>Generate & Copy JSON</button>';
    echo '<button type="button" id="mdbb_update_sitemap_menu" class="button button-secondary" disabled>Update Sitemap</button>';
    echo '</div>';
    echo '<div class="mdbb-row">';
    echo '<span id="mdbb_custom_nav_status" class="mdbb-status" style="display: none;"></span>';
    echo '<span id="mdbb_update_sitemap_status" class="mdbb-status" style="display: none;"></span>';
    echo '</div>';
    echo '</div>';

    echo '</div>'; // .mdbb-accordion__body
    echo '</details>'; // #mdbb_nav_tools
    echo '</div>'; // Navigation tools field
    echo '</div>'; // .mdbb-grid
    echo '</div>'; // Post-Generation Setup section
}

/**
 * Normalize a registered-pages map (slug => info) into a flat list of
 * ['name' => ..., 'url' => ...] rows.
 */
function mdbb_normalize_pages_list($pages)
{
    $rows = array();
    if (!is_array($pages)) {
        return $rows;
    }
    foreach ($pages as $slug => $info) {
        if (!is_array($info)) {
            continue;
        }
        if (!empty($info['page_name'])) {
            $name = $info['page_name'];
        } elseif (!empty($info['primary_keyword'])) {
            $name = $info['primary_keyword'];
        } else {
            $name = trim($slug, '/');
        }
        $path = !empty($info['url']) ? $info['url'] : $slug;
        $rows[] = array('name' => $name, 'url' => '/' . trim($path, '/'));
    }
    return $rows;
}

/**
 * Render Service and Supporting pages side by side, but column-major so each
 * column is its own vertical block — that lets the user select/copy a single
 * column's values (a normal <table> would select whole rows).
 */
function mdbb_render_pages_overview_table($services, $supporting)
{
    $svc = mdbb_normalize_pages_list($services);
    $sup = mdbb_normalize_pages_list($supporting);

    if (empty($svc) && empty($sup)) {
        echo '<p>No service or supporting pages registered yet.</p>';
        return;
    }

    $count = max(count($svc), count($sup));

    // Each column: header, whether it starts the Supporting group, whether its
    // values are URLs, and the values padded to $count for aligned rows.
    $columns = array(
        array('head' => 'Service page name', 'group' => false, 'url' => false, 'source' => $svc, 'key' => 'name'),
        array('head' => 'Service page URL', 'group' => false, 'url' => true, 'source' => $svc, 'key' => 'url'),
        array('head' => 'Supporting page name', 'group' => true, 'url' => false, 'source' => $sup, 'key' => 'name'),
        array('head' => 'Supporting page URL', 'group' => false, 'url' => true, 'source' => $sup, 'key' => 'url'),
    );

    // Explicit row tracks (header + data rows) so each column can join them
    // via subgrid — keeps names and URLs on the same visual row even when a
    // long value wraps to multiple lines.
    echo '<div class="mdbb-cols" style="grid-template-rows: repeat(' . (int) ($count + 1) . ', auto);">';
    foreach ($columns as $col) {
        $class = 'mdbb-col' . ($col['group'] ? ' mdbb-col--group-start' : '');
        echo '<div class="' . $class . '">';
        echo '<div class="mdbb-col__head">' . esc_html($col['head']) . '</div>';
        for ($i = 0; $i < $count; $i++) {
            $row = isset($col['source'][$i]) ? $col['source'][$i] : null;
            $value = $row ? $row[$col['key']] : '';
            echo '<div class="mdbb-col__cell">';
            if ($value === '') {
                echo '&nbsp;';
            } elseif ($col['url']) {
                echo '<code>' . esc_html($value) . '</code>';
            } else {
                // Page names link to the generated page for a quick check.
                $href = ($row && !empty($row['url'])) ? $row['url'] : '';
                if ($href !== '') {
                    echo '<a class="mdbb-col__pagelink" href="' . esc_url($href) . '" target="_blank" rel="noopener">' . esc_html($value) . '</a>';
                } else {
                    echo esc_html($value);
                }
            }
            echo '</div>';
        }
        echo '</div>';
    }
    echo '</div>';
}

function mdbb_render_logs_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }

    echo '<div id="bdpg-wrap" class="wrap mdbb-dashboard-wrap" style="position: relative;">';
    echo '<h1>Breakdance PG Logs</h1>';
    
    // Add "Clear All Logs" button next to heading or below
    echo '<div style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center;">';
    echo '<h2>Log files</h2>';
    echo '<button type="button" id="mdbb_clear_all_logs_btn" class="button mdbb-btn-danger">Clear All Logs</button>';
    echo '</div>';

    $files = array();
    if (file_exists(MDBB_LOG_DIR) && is_dir(MDBB_LOG_DIR)) {
        $files = glob(MDBB_LOG_DIR . DIRECTORY_SEPARATOR . '*.json');
    }

    if (empty($files)) {
        echo '<p id="mdbb_no_logs_msg">No log files found.</p>';
        echo '<table class="wp-list-table widefat fixed striped" id="mdbb_logs_table" style="display: none; width: 100%; border-collapse: collapse; margin-top: 20px;">';
    } else {
        echo '<p id="mdbb_no_logs_msg" style="display: none;">No log files found.</p>';
        echo '<table class="wp-list-table widefat fixed striped" id="mdbb_logs_table" style="width: 100%; border-collapse: collapse; margin-top: 20px;">';
    }

    // Render table headers
    echo '<thead><tr style="background: #e8eaed; border-bottom: 2px solid #c5c7ca;">';
    echo '<th style="padding: 15px; text-align: left; font-weight: 600; color: #475569;">Log File Name</th>';
    echo '<th style="padding: 15px; text-align: left; font-weight: 600; color: #475569; width: 250px;">Actions</th>';
    echo '</tr></thead>';
    echo '<tbody>';

    if (!empty($files)) {
        usort(
            $files,
            function ($a, $b) {
                return strcmp($b, $a);
            }
        );
        foreach ($files as $file) {
            $basename = basename($file);
            $slug = pathinfo($basename, PATHINFO_FILENAME);
            echo '<tr data-basename="' . esc_attr($basename) . '" data-slug="' . esc_attr($slug) . '" style="border-bottom: 1px solid #cbd5e1;">';
            echo '<td style="padding: 15px; font-weight: 500; color: #1e293b;">' . esc_html($basename) . '</td>';
            echo '<td style="padding: 15px; display: flex; gap: 10px;">';
            echo '<button type="button" class="button button-secondary mdbb-view-json-btn">View JSON</button>';
            echo '<button type="button" class="button button-secondary mdbb-copy-json-btn">Copy JSON</button>';
            echo '</td>';
            echo '</tr>';
            // Hidden details row for inline previewing
            echo '<tr class="mdbb-log-preview-row" data-basename="' . esc_attr($basename) . '" style="display: none; background: #f1f5f9;">';
            echo '<td colspan="2" style="padding: 20px;">';
            echo '<div class="mdbb-log-preview-container" style="position: relative;">';
            echo '<button type="button" class="button button-small mdbb-close-preview-btn">Close</button>';
            echo '<pre class="mdbb-log-json-pre" style="max-height: 400px; overflow: auto; background: #e8eaed; box-shadow: inset 3px 3px 7px #c5c7ca, inset -3px -3px 7px #ffffff; border-radius: 8px; padding: 20px; margin: 0; font-family: monospace; font-size: 12px; white-space: pre-wrap; word-wrap: break-word; color: #334155; border: none;"></pre>';
            echo '</div>';
            echo '</td>';
            echo '</tr>';
        }
    }
    echo '</tbody>';
    echo '</table>';

    echo '</div>';
}

function mdbb_render_info_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }

    echo '<div id="bdpg-wrap" class="wrap mdbb-dashboard-wrap" style="position: relative;">';
    echo '<h1>Breakdance PG Info</h1>';
    echo '<p class="description">Technical reference manual, database options schema, and empty JSON blueprints for each page type.</p>';

    // Neomorphic Navigation Tabs
    echo '<div class="mdbb-info-tabs-wrapper" style="margin-top: 30px; display: flex; gap: 15px; border-bottom: 2px solid #e2e8f0; padding-bottom: 10px; margin-bottom: 30px;">';
    echo '  <button class="button mdbb-info-tab-btn active" data-tab="schemas" style="padding: 10px 20px; font-weight: 600; border: none; cursor: pointer; background: #e2e8f0; color: #1e293b; transition: all 0.2s;">Empty JSON Schemas</button>';
    echo '  <button class="button mdbb-info-tab-btn" data-tab="tsv-columns" style="padding: 10px 20px; font-weight: 600; border: none; cursor: pointer; background: transparent; color: #64748b; transition: all 0.2s;">Expected TSV Columns</button>';
    echo '  <button class="button mdbb-info-tab-btn" data-tab="database" style="padding: 10px 20px; font-weight: 600; border: none; cursor: pointer; background: transparent; color: #64748b; transition: all 0.2s;">Database Reference</button>';
    echo '</div>';

    // ── TAB: Empty JSON Schemas ──────────────────────────────────────────
    echo '<div id="mdbb-info-tab-content-schemas" class="mdbb-info-tab-content">';
    echo '  <div class="mdbb-card" style="margin-bottom: 30px; background: #f8fafc; border-radius: 12px; padding: 25px; box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);">';
    echo '    <h3 style="margin-top: 0; color: #0f172a; font-size: 1.25rem;">JSON Blueprints by Page Type</h3>';
    echo '    <p style="color: #475569; margin-bottom: 20px;">Use the switcher below to view and copy empty schemas. You can use these layouts to format your TSV or JSON log files for page generation.</p>';
    
    // Subtabs for page types
    echo '    <div style="display: flex; gap: 10px; margin-bottom: 20px; background: #e2e8f0; padding: 6px; border-radius: 8px; width: fit-content;">';
    echo '      <button class="mdbb-schema-subtab active" data-subtab="service" style="padding: 6px 12px; font-size: 12px; font-weight: 600; border: none; border-radius: 6px; background: #ffffff; color: #0f172a; cursor: pointer; transition: all 0.15s;">Service Page</button>';
    echo '      <button class="mdbb-schema-subtab" data-subtab="supporting" style="padding: 6px 12px; font-size: 12px; font-weight: 600; border: none; border-radius: 6px; background: transparent; color: #475569; cursor: pointer; transition: all 0.15s;">Supporting Page</button>';
    echo '      <button class="mdbb-schema-subtab" data-subtab="home" style="padding: 6px 12px; font-size: 12px; font-weight: 600; border: none; border-radius: 6px; background: transparent; color: #475569; cursor: pointer; transition: all 0.15s;">Home Page</button>';
    echo '      <button class="mdbb-schema-subtab" data-subtab="about" style="padding: 6px 12px; font-size: 12px; font-weight: 600; border: none; border-radius: 6px; background: transparent; color: #475569; cursor: pointer; transition: all 0.15s;">About Us Page</button>';
    echo '    </div>';

    // Subtab Content: Service
    echo '    <div id="mdbb-schema-content-service" class="mdbb-schema-content-block" style="position: relative;">';
    echo '      <button class="button button-small mdbb-copy-schema-btn" data-clipboard-target="#service-schema-code">Copy Blueprint</button>';
    echo '      <pre id="service-schema-code" style="background: #0f172a; color: #e2e8f0; padding: 20px; border-radius: 8px; max-height: 450px; overflow: auto; font-family: monospace; font-size: 12px; margin: 0; line-height: 1.5; white-space: pre-wrap;">' . esc_html(wp_json_encode(array(
        array(
            'page_type' => 'service',
            'page_title' => '',
            'primary_keyword' => '',
            'seo_title' => '',
            'seo_meta' => '',
            'slug' => '',
            'intro_section_heading' => '',
            'intro_section_body' => array("Paragraph 1 text", "Paragraph 2 text"),
            'solution_section_heading' => '',
            'solution_section_body' => array("Paragraph 1 text", "Paragraph 2 text"),
            'benefits_section_heading' => '',
            'benefits_section_body' => '',
            'benefit_items' => array(
                array('title' => 'Benefit 1 title', 'text' => 'Benefit 1 body text')
            ),
            'why_choose_section_heading' => '',
            'why_choose_body' => '',
            'why_choose_items' => array(
                array('title' => 'Why Choose 1 title', 'text' => 'Why Choose 1 body text')
            ),
            'services_section_heading' => '',
            'services' => array(
                array('title' => 'Service 1 title', 'text' => 'Service 1 body text')
            ),
            'cta_section_heading' => '',
            'cta_section_body' => '',
            'faq_section_heading' => '',
            'faq_body' => '',
            'faq_items' => array(
                array('question' => 'FAQ 1 question?', 'answer' => 'FAQ 1 answer')
            )
        )
    ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) . '</pre>';
    echo '    </div>';

    // Subtab Content: Supporting
    echo '    <div id="mdbb-schema-content-supporting" class="mdbb-schema-content-block" style="position: relative; display: none;">';
    echo '      <button class="button button-small mdbb-copy-schema-btn" data-clipboard-target="#supporting-schema-code">Copy Blueprint</button>';
    echo '      <pre id="supporting-schema-code" style="background: #0f172a; color: #e2e8f0; padding: 20px; border-radius: 8px; max-height: 450px; overflow: auto; font-family: monospace; font-size: 12px; margin: 0; line-height: 1.5; white-space: pre-wrap;">' . esc_html(wp_json_encode(array(
        array(
            'page_type' => 'supporting-page',
            'page_title' => '',
            'primary_keyword' => '',
            'seo_title' => '',
            'seo_meta' => '',
            'slug' => '',
            'intro_section_heading' => '',
            'intro_section_body' => array("Paragraph 1 text"),
            'solution_section_heading' => '',
            'solution_section_body' => array("Paragraph 1 text"),
            'benefits_section_heading' => '',
            'benefits_section_body' => '',
            'benefit_items' => array(
                array('title' => 'Benefit 1 title', 'text' => 'Benefit 1 body text')
            ),
            'why_choose_section_heading' => '',
            'why_choose_body' => '',
            'why_choose_items' => array(
                array('title' => 'Why Choose 1 title', 'text' => 'Why Choose 1 body text')
            ),
            'services_section_heading' => '',
            'services_section_body' => '',
            'services' => array(
                array('title' => 'Service 1 title', 'text' => 'Service 1 body text')
            ),
            'cta_section_heading' => '',
            'cta_section_body' => '',
            'faq_section_heading' => '',
            'faq_body' => '',
            'faq_items' => array(
                array('question' => 'FAQ 1 question?', 'answer' => 'FAQ 1 answer')
            )
        )
    ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) . '</pre>';
    echo '    </div>';

    // Subtab Content: Home
    echo '    <div id="mdbb-schema-content-home" class="mdbb-schema-content-block" style="position: relative; display: none;">';
    echo '      <button class="button button-small mdbb-copy-schema-btn" data-clipboard-target="#home-schema-code">Copy Blueprint</button>';
    echo '      <pre id="home-schema-code" style="background: #0f172a; color: #e2e8f0; padding: 20px; border-radius: 8px; max-height: 450px; overflow: auto; font-family: monospace; font-size: 12px; margin: 0; line-height: 1.5; white-space: pre-wrap;">' . esc_html(wp_json_encode(array(
        array(
            'page_type' => 'home',
            'page_title' => '',
            'primary_keyword' => '',
            'seo_title' => '',
            'seo_meta' => '',
            'slug' => '/',
            'hero_heading' => '',
            'hero_body' => '',
            'welcome_heading' => '',
            'welcome_body' => '',
            'reviews_heading' => '',
            'reviews_body' => '',
            'services_section_heading' => '',
            'services' => array(
                array('service_heading' => 'Service item title', 'service_link' => '', 'service_body' => 'Service item text')
            ),
            'locations_heading' => '',
            'locations_body' => '',
            'general_seo_heading' => '',
            'general_seo_body' => '',
            'why_choose_section_heading' => '',
            'why_choose_body' => '',
            'why_choose_items' => array(
                array('why_choose_item_heading' => 'Why Choose item title', 'why_choose_item_body' => 'Why Choose item text')
            ),
            'faq_section_heading' => '',
            'faq_body' => '',
            'faq_items' => array(
                array('question' => 'FAQ question?', 'answer' => 'FAQ answer')
            ),
            'cta_section_heading' => '',
            'cta_section_body' => ''
        )
    ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) . '</pre>';
    echo '    </div>';

    // Subtab Content: About Us
    echo '    <div id="mdbb-schema-content-about" class="mdbb-schema-content-block" style="position: relative; display: none;">';
    echo '      <button class="button button-small mdbb-copy-schema-btn" data-clipboard-target="#about-schema-code">Copy Blueprint</button>';
    echo '      <pre id="about-schema-code" style="background: #0f172a; color: #e2e8f0; padding: 20px; border-radius: 8px; max-height: 450px; overflow: auto; font-family: monospace; font-size: 12px; margin: 0; line-height: 1.5; white-space: pre-wrap;">' . esc_html(wp_json_encode(array(
        array(
            'page_type' => 'about-us',
            'page_title' => '',
            'primary_keyword' => '',
            'seo_title' => '',
            'seo_meta' => '',
            'slug' => 'about-us',
            'intro_section_heading' => '',
            'intro_section_body' => array("Paragraph 1 text"),
            'services_section_heading' => '',
            'services' => array(
                array('title' => 'Service item title', 'text' => 'Service item text')
            ),
            'why_choose_section_heading' => '',
            'why_choose_body' => '',
            'why_choose_items' => array(
                array('why_choose_item_heading' => 'Why Choose item title', 'why_choose_item_body' => 'Why Choose item text')
            ),
            'cta_section_heading' => '',
            'cta_section_body' => ''
        )
    ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) . '</pre>';
    echo '    </div>';
    
    echo '  </div>';
    echo '</div>';

    // ── TAB: Database Reference ──────────────────────────────────────────
    echo '<div id="mdbb-info-tab-content-database" class="mdbb-info-tab-content" style="display: none;">';
    
    // Custom Options Card
    echo '  <div class="mdbb-card" style="margin-bottom: 30px; background: #ffffff; border-radius: 12px; padding: 25px; box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1);">';
    echo '    <h3 style="margin-top: 0; color: #0f172a; font-size: 1.25rem;">WP Database Options List</h3>';
    echo '    <p style="color: #64748b;">The plugin writes to the following keys in the global <code>wp_options</code> table:</p>';
    echo '    <table class="wp-list-table widefat fixed striped" style="width: 100%; border-collapse: collapse; margin-top: 15px;">';
    echo '      <thead><tr style="background: #f1f5f9;"><th style="padding: 12px; text-align: left; font-weight: 600; color: #475569;">Option Key</th><th style="padding: 12px; text-align: left; font-weight: 600; color: #475569;">Data Format</th><th style="padding: 12px; text-align: left; font-weight: 600; color: #475569;">Description</th></tr></thead>';
    echo '      <tbody>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_service_pages</td><td style="padding: 12px;">Array</td><td style="padding: 12px;">Registry mapping service page slugs to their post ID, keywords, and URLs. Useful for interlinking.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_supporting_pages</td><td style="padding: 12px;">Array</td><td style="padding: 12px;">Registry mapping supporting page slugs to their post ID, keywords, and URLs.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_phone_number</td><td style="padding: 12px;">String</td><td style="padding: 12px;">Configured commercial telephone number across all pages.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_button_text</td><td style="padding: 12px;">String</td><td style="padding: 12px;">The generic call-to-action button label.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_locations_raw</td><td style="padding: 12px;">Text</td><td style="padding: 12px;">Original text feed of service areas listed one per line.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_locations_url</td><td style="padding: 12px;">String (URL)</td><td style="padding: 12px;">Link directing the user to a Google Maps location.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_home_cta_bg_url</td><td style="padding: 12px;">String (URL)</td><td style="padding: 12px;">Media attachment URL for the global CTA background.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_home_cta_bg_type</td><td style="padding: 12px;">String</td><td style="padding: 12px;">Whether the global CTA background is an "image" or a "video".</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_why_choose_icon</td><td style="padding: 12px;">JSON</td><td style="padding: 12px;">Global Why Choose item icon {slug, name, svgCode, iconSetSlug}; empty keeps the template default.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_why_choose_icon_bg</td><td style="padding: 12px;">String (CSS color)</td><td style="padding: 12px;">Global Why Choose icon background color; empty keeps the template default.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_why_choose_icon_color</td><td style="padding: 12px;">String (CSS color)</td><td style="padding: 12px;">Global Why Choose icon (glyph) color; empty keeps the template default.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_privacy_email</td><td style="padding: 12px;">String (Email)</td><td style="padding: 12px;">The support email address written to dynamic Legal Pages.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_privacy_address</td><td style="padding: 12px;">String</td><td style="padding: 12px;">The physical address written to dynamic Legal Pages.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_home_cta_title</td><td style="padding: 12px;">String</td><td style="padding: 12px;">CTA heading captured from the parsed Home page; reused on static pages (Privacy, Terms, etc.).</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_home_cta_text</td><td style="padding: 12px;">String</td><td style="padding: 12px;">CTA body text captured from the parsed Home page; reused on static pages.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_nav_dropdown_structure</td><td style="padding: 12px;">Text</td><td style="padding: 12px;">Autosaved Custom Nav Dropdown Generator structure (survives page reloads).</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_service_areas_heading</td><td style="padding: 12px;">String</td><td style="padding: 12px;">Custom heading for the Service Areas page; empty keeps &ldquo;Proudly Serving the Following Areas&rdquo;.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_md_file_order</td><td style="padding: 12px;">Array</td><td style="padding: 12px;">Saved drag-and-drop order of uploaded service page files (drives post dates / site order).</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_upload_type</td><td style="padding: 12px;">String</td><td style="padding: 12px;">Input type used by the last generation run (file upload vs. textarea).</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_seo_company_name</td><td style="padding: 12px;">String</td><td style="padding: 12px;">SEO Settings: [Company Name] placeholder value.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_seo_services</td><td style="padding: 12px;">String</td><td style="padding: 12px;">SEO Settings: [Services] placeholder (the company\'s line of business).</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_seo_city_state</td><td style="padding: 12px;">String</td><td style="padding: 12px;">SEO Settings: [City, State] placeholder value.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_seo_cta</td><td style="padding: 12px;">String</td><td style="padding: 12px;">SEO Settings: [CTA] placeholder (call-to-action label).</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_seo_list_services</td><td style="padding: 12px;">Text</td><td style="padding: 12px;">SEO Settings: [List of a Few Services] placeholder value.</td></tr>';
    echo '      </tbody>';
    echo '    </table>';
    echo '  </div>';

    // Post Meta Card
    echo '  <div class="mdbb-card" style="margin-bottom: 30px; background: #ffffff; border-radius: 12px; padding: 25px; box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1);">';
    echo '    <h3 style="margin-top: 0; color: #0f172a; font-size: 1.25rem;">WordPress Post Metadata Keys</h3>';
    echo '    <p style="color: #64748b;">When a page is generated, the parser decomposes and saves its raw content as custom fields under these keys:</p>';
    echo '    <table class="wp-list-table widefat fixed striped" style="width: 100%; border-collapse: collapse; margin-top: 15px;">';
    echo '      <thead><tr style="background: #f1f5f9;"><th style="padding: 12px; text-align: left; font-weight: 600; color: #475569;">Metadata Key</th><th style="padding: 12px; text-align: left; font-weight: 600; color: #475569;">Description</th></tr></thead>';
    echo '      <tbody>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_page_type</td><td style="padding: 12px;">Identifies page routing (<code>service</code>, <code>supporting-page</code>, <code>home</code>, <code>about-us</code>).</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_FAQs</td><td style="padding: 12px;">The structured FAQs array (question/answer pairs) stored in the database for each page.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_BenefitItems</td><td style="padding: 12px;">The list of parsed Benefits items.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">mdbb_WhyChooseItems</td><td style="padding: 12px;">The list of parsed Why Choose Us items.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">_breakdance_data</td><td style="padding: 12px;">The final compiled Breakdance template markup JSON tree loaded by the page builder.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">_yoast_wpseo_focuskw</td><td style="padding: 12px;">Primary Focus Keyword passed to Yoast SEO.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">_yoast_wpseo_title</td><td style="padding: 12px;">SEO Title Tag passed to Yoast SEO.</td></tr>';
    echo '        <tr><td style="padding: 12px; font-family: monospace; font-weight: 600;">_yoast_wpseo_metadesc</td><td style="padding: 12px;">SEO Meta Description passed to Yoast SEO.</td></tr>';
    echo '      </tbody>';
    echo '    </table>';
    echo '  </div>';
    
    echo '</div>';

    // Helper to render TSV headers in beautiful bordered grid cells
    if (!function_exists('mdbb_render_tsv_headers_grid')) {
        function mdbb_render_tsv_headers_grid($headers_str, $id) {
            $cols = explode("\t", $headers_str);
            $html = '<div style="display: flex; gap: 8px; overflow-x: auto; padding: 16px; background: #0f172a; border-radius: 8px; border: 1px solid #1e293b; margin-bottom: 20px; scrollbar-width: thin; scrollbar-color: #38bdf8 #0f172a;">';
            foreach ($cols as $c) {
                $html .= '<div style="flex: 0 0 auto; padding: 6px 12px; background: #1e293b; border: 1px solid #38bdf8; border-radius: 6px; color: #38bdf8; font-family: monospace; font-size: 11px; font-weight: 600; white-space: nowrap; box-shadow: inset 1px 1px 2px rgba(0,0,0,0.5);">';
                $html .= esc_html($c);
                $html .= '</div>';
            }
            $html .= '</div>';
            $html .= '<textarea id="' . esc_attr($id) . '" style="display: none;">' . esc_textarea($headers_str) . '</textarea>';
            return $html;
        }
    }

    // ── TAB: Expected TSV Columns ──────────────────────────────────────────
    echo '<div id="mdbb-info-tab-content-tsv-columns" class="mdbb-info-tab-content" style="display: none;">';
    echo '  <div class="mdbb-card" style="margin-bottom: 30px; background: #f8fafc; border-radius: 12px; padding: 25px; box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);">';
    echo '    <h3 style="margin-top: 0; color: #0f172a; font-size: 1.25rem;">Expected TSV Column Headers by Page Type</h3>';
    echo '    <p style="color: #475569; margin-bottom: 20px;">When uploading data via tab-separated values (TSV), the table must include the exact column headers specified below so the parser can locate and process the content correctly.</p>';
    
    // Subtabs for TSV headers
    echo '    <div style="display: flex; gap: 10px; margin-bottom: 20px; background: #e2e8f0; padding: 6px; border-radius: 8px; width: fit-content;">';
    echo '      <button class="mdbb-tsv-subtab active" data-subtab="tsv-supporting" style="padding: 6px 12px; font-size: 12px; font-weight: 600; border: none; border-radius: 6px; background: #ffffff; color: #0f172a; cursor: pointer; transition: all 0.15s;">Supporting Page</button>';
    echo '      <button class="mdbb-tsv-subtab" data-subtab="tsv-service" style="padding: 6px 12px; font-size: 12px; font-weight: 600; border: none; border-radius: 6px; background: transparent; color: #475569; cursor: pointer; transition: all 0.15s;">Service Page</button>';
    echo '      <button class="mdbb-tsv-subtab" data-subtab="tsv-home" style="padding: 6px 12px; font-size: 12px; font-weight: 600; border: none; border-radius: 6px; background: transparent; color: #475569; cursor: pointer; transition: all 0.15s;">Home Page</button>';
    echo '      <button class="mdbb-tsv-subtab" data-subtab="tsv-about" style="padding: 6px 12px; font-size: 12px; font-weight: 600; border: none; border-radius: 6px; background: transparent; color: #475569; cursor: pointer; transition: all 0.15s;">About Us Page</button>';
    echo '    </div>';

    // Supporting Page TSV Content
    $supporting_cols = "Page Title\tSEO Title Tag\tSEO Meta Description\tURL Slug\tH1\tIntro Paragraph 1\tIntro Paragraph 2\tProblem Solution H2\tProblem Solution P1\tProblem Solution P2\tProblem Solution P3\tProblem Solution P4\tBenefits H2\tBenefits Intro\tBenefit 1 H3\tBenefit 1 Body\tBenefit 2 H3\tBenefit 2 Body\tBenefit 3 H3\tBenefit 3 Body\tBenefit 4 H3\tBenefit 4 Body\tBenefit 5 H3\tBenefit 5 Body\tWhy Choose H2\tWhy Choose Intro\tWhy Choose 1 H3\tWhy Choose 1 Body\tWhy Choose 2 H3\tWhy Choose 2 Body\tWhy Choose 3 H3\tWhy Choose 3 Body\tWhy Choose 4 H3\tWhy Choose 4 Body\tWhy Choose 5 H3\tWhy Choose 5 Body\tComp Services H2\tComp Services Intro\tService 1 H3\tService 1 Body\tService 2 H3\tService 2 Body\tService 3 H3\tService 3 Body\tCTA H2\tCTA Body\tFAQ H2\tQ1\tA1\tQ2\tA2\tQ3\tA3\tQ4\tA4\tQ5\tA5\tFAQs Reviewed By:";
    echo '    <div id="tsv-supporting" class="mdbb-tsv-content-block" style="position: relative;">';
    echo '      <button class="button button-small mdbb-copy-tsv-btn" data-clipboard-target="#supporting-tsv-headers">Copy Headers</button>';
    echo mdbb_render_tsv_headers_grid($supporting_cols, 'supporting-tsv-headers');
    echo '      <p style="color: #64748b; font-size: 12px; margin: 0;">Header matching is case-insensitive. The <code>FAQs Reviewed By:</code> column is also accepted as <code>FAQs Reviewed By</code>, <code>Reviewed By:</code> or <code>Reviewed By</code>. Benefit/Why Choose/Service/Q&amp;A columns are dynamic &mdash; add as many numbered pairs as needed.</p>';
    echo '    </div>';

    // Service Page TSV Content
    $service_cols_v2 = "PageTitle\tPrimaryKeyword\tSeoTitle\tSeoMeta\tPageSlug\tIntroSectionHeading\tIntroSectionBody\tSolutionSectionHeading\tSolutionSectionBody\tBenefitsSectionHeading\tBenefitsSectionBody\tBenefitItems\tWhyChooseSectionHeading\tWhyChooseBody\tWhyChooseItems\tServicesSectionHeading\tServices\tFAQHeading\tFAQs\tFAQBody\tCTAHeading\tCTABody";
    $service_cols_v1 = "Page Title\tSEO Title Tag\tSEO Meta Description\tURL Slug\tH1\tIntro Paragraph 1\tIntro Paragraph 2\tBenefits H2\tBenefits Intro\tBenefit 1 H3\tBenefit 1 Body\tBenefit 2 H3\tBenefit 2 Body\tBenefit 3 H3\tBenefit 3 Body\tBenefit 4 H3\tBenefit 4 Body\tBenefit 5 H3\tBenefit 5 Body\tWhy Choose H2\tWhy Choose Intro\tWhy Choose 1 H3\tWhy Choose 1 Body\tWhy Choose 2 H3\tWhy Choose 2 Body\tWhy Choose 3 H3\tWhy Choose 3 Body\tWhy Choose 4 H3\tWhy Choose 4 Body\tWhy Choose 5 H3\tWhy Choose 5 Body\tComp Services H2\tComp Services Intro\tService 1 H3\tService 1 Body\tService 2 H3\tService 2 Body\tService 3 H3\tService 3 Body\tService 4 H3\tService 4 Body\tService 5 H3\tService 5 Body\tService 6 H3\tService 6 Body\tService 7 H3\tService 7 Body\tService 8 H3\tService 8 Body\tService 9 H3\tService 9 Body\tService 10 H3\tService 10 Body\tService 11 H3\tService 11 Body\tService 12 H3\tService 12 Body\tCTA H2\tCTA Body\tFAQ H2\tQ1\tA1\tQ2\tA2\tQ3\tA3\tQ4\tA4\tQ5\tA5\tFAQs Reviewed By:";
    
    echo '    <div id="tsv-service" class="mdbb-tsv-content-block" style="display: none;">';
    
    echo '      <h4 style="margin-top: 0; margin-bottom: 10px; color: #334155;">#1</h4>';
    echo '      <div style="position: relative; margin-bottom: 30px;">';
    echo '        <button class="button button-small mdbb-copy-tsv-btn" data-clipboard-target="#service-tsv-headers-v2">Copy Headers</button>';
    echo mdbb_render_tsv_headers_grid($service_cols_v2, 'service-tsv-headers-v2');
    echo '      </div>';

    echo '      <h4 style="margin-top: 0; margin-bottom: 10px; color: #334155;">#2</h4>';
    echo '      <div style="position: relative; margin-bottom: 20px;">';
    echo '        <button class="button button-small mdbb-copy-tsv-btn" data-clipboard-target="#service-tsv-headers-v1">Copy Headers</button>';
    echo mdbb_render_tsv_headers_grid($service_cols_v1, 'service-tsv-headers-v1');
    echo '      </div>';

    echo '      <h4 style="margin-top: 0; color: #334155;">Brief Field Definitions:</h4>';
    echo '      <div style="background: #ffffff; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0; color: #475569; font-size: 13px; max-height: 250px; overflow-y: auto;">';
    echo '        <ul style="margin: 0; padding-left: 20px; line-height: 1.6;">';
    echo '          <li><strong>Variant 2 - Grouped Columns (BenefitItems, WhyChooseItems, Services):</strong> Columns containing multiple elements separated by double newlines. The start of each element is the title, and the <code>:</code> delimiter separates the title from the text of each element.</li>';
    echo '          <li><strong>Variant 2 - FAQs:</strong> Column containing multiple Q/A elements separated by double newlines. The first line of each block represents the question, and the subsequent lines contain the answer text.</li>';
    echo '          <li><strong>Variant 1 - Separated Columns:</strong> Uses separate columns for each item (e.g., Benefit 1 H3, Benefit 1 Body, Q1, A1, up to Service 12).</li>';
    echo '        </ul>';
    echo '      </div>';
    echo '    </div>';

    // Home Page TSV Content
    $home_cols = "PageTitle\tSeoTitle\tSeoMeta\tPageSlug\tHeroHeading\tHeroBody\tWelcomeHeading\tWelcomeBody\tReviewsHeading\tReviewsBody\tServicesSectionHeading\tServices\tLocationsHeading\tLocationsBody\tGeneralSeoHeading\tGeneralSeoBody\tWhyChooseSectionHeading\tWhyChooseBody\tWhyChooseItems\tFAQHeading\tFAQs\tFAQBody\tCTAHeading\tCTABody";
    echo '    <div id="tsv-home" class="mdbb-tsv-content-block" style="position: relative; display: none;">';
    echo '      <button class="button button-small mdbb-copy-tsv-btn" data-clipboard-target="#home-tsv-headers">Copy Headers</button>';
    echo mdbb_render_tsv_headers_grid($home_cols, 'home-tsv-headers');
    echo '      <h4 style="margin-top: 0; color: #334155;">Brief Field Definitions:</h4>';
    echo '      <div style="background: #ffffff; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0; color: #475569; font-size: 13px; max-height: 250px; overflow-y: auto;">';
    echo '        <ul style="margin: 0; padding-left: 20px; line-height: 1.6;">';
    echo '          <li><strong>Services / WhyChooseItems:</strong> Columns containing multiple elements separated by double newlines. The start of each element is the title, and the <code>:</code> delimiter separates the title from the text of each element.</li>';
    echo '          <li><strong>FAQs:</strong> Column containing multiple Q/A elements separated by double newlines. The first line of each block represents the question, and the subsequent lines contain the answer text.</li>';
    echo '        </ul>';
    echo '      </div>';
    echo '    </div>';

    // About Us Page TSV Content
    $about_cols = "PageTitle\tSeoTitle\tSeoMeta\tPageSlug\tIntroSectionHeading\tIntroSectionBody\tServicesSectionHeading\tServices\tWhyChooseSectionHeading\tWhyChooseBody\tWhyChooseItems\tCTAHeading\tCTABody";
    echo '    <div id="tsv-about" class="mdbb-tsv-content-block" style="position: relative; display: none;">';
    echo '      <button class="button button-small mdbb-copy-tsv-btn" data-clipboard-target="#about-tsv-headers">Copy Headers</button>';
    echo mdbb_render_tsv_headers_grid($about_cols, 'about-tsv-headers');
    echo '      <h4 style="margin-top: 0; color: #334155;">Brief Field Definitions:</h4>';
    echo '      <div style="background: #ffffff; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0; color: #475569; font-size: 13px; max-height: 250px; overflow-y: auto;">';
    echo '        <ul style="margin: 0; padding-left: 20px; line-height: 1.6;">';
    echo '          <li><strong>Services / WhyChooseItems:</strong> Columns containing multiple elements separated by double newlines. The start of each element is the title, and the <code>:</code> delimiter separates the title from the text of each element.</li>';
    echo '        </ul>';
    echo '      </div>';
    echo '    </div>';

    echo '  </div>';
    echo '</div>';
    
    // Inline Script to manage tab toggles and copy buttons
    ?>
    <script>
    jQuery(document).ready(function($) {
        // Handle TSV subtabs toggle
        $('.mdbb-tsv-subtab').on('click', function() {
            $('.mdbb-tsv-subtab').removeClass('active').css({
                'background': 'transparent',
                'color': '#475569'
            });
            $(this).addClass('active').css({
                'background': '#ffffff',
                'color': '#0f172a'
            });
            
            var subtab = $(this).data('subtab');
            $('.mdbb-tsv-content-block').hide();
            $('#' + subtab).fadeIn(150);
        });

        // Copy button action for TSV headers
        $('.mdbb-copy-tsv-btn').on('click', function() {
            var targetId = $(this).data('clipboard-target');
            var $target = $(targetId);
            var text = $target.is('textarea') ? $target.val() : ($target.text() || $target.val());
            
            var $temp = $('<textarea>');
            $('body').append($temp);
            $temp.val(text).select();
            document.execCommand('copy');
            $temp.remove();

            var $btn = $(this);
            var oldText = $btn.text();
            $btn.text('Copied!').css({ 'background': '#10b981', 'color': '#ffffff', 'border-color': '#10b981' });
            setTimeout(function() {
                $btn.text(oldText).css({ 'background': '#ffffff', 'color': '#1e293b', 'border-color': '#cbd5e1' });
            }, 1500);
        });
    });
    </script>
    <?php

    echo '</div>'; // wrap
}