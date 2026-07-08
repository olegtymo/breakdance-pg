<?php
/**
 * Page generation orchestration
 *
 * Main generation orchestrator: the multi-pass build invoked from the admin form.
 *
 * Part of the Breakdance PG plugin; loaded by md-breakdance-builder.php.
 */
if (!defined('ABSPATH')) {
    exit;
}


function mdbb_handle_generate_pages()
{
    $errors = array();
    $warnings = array();
    $created = array();
    $generated_home_page = false;
    $selected_targets = isset($_POST['mdbb_generate_targets']) ? array_map('sanitize_key', (array) wp_unslash($_POST['mdbb_generate_targets'])) : array();
    $selected_targets = array_values(array_unique($selected_targets));
    $generate_markdown_pages = in_array('markdown', $selected_targets, true);
    $generate_home = in_array('home', $selected_targets, true);
    $generate_about_us = in_array('about-us', $selected_targets, true);
    $generate_privacy_policy = in_array('privacy-policy', $selected_targets, true);
    $generate_mobile_terms = in_array('mobile-terms', $selected_targets, true);
    $generate_service_areas = in_array('service-areas', $selected_targets, true);
    $generate_sitemap = in_array('sitemap', $selected_targets, true);

    $phone = isset($_POST['mdbb_phone']) ? sanitize_text_field(wp_unslash($_POST['mdbb_phone'])) : '';
    $button_text = isset($_POST['mdbb_button_text']) ? sanitize_text_field(wp_unslash($_POST['mdbb_button_text'])) : '';

    if ($phone === '') {
        $errors[] = 'Phone number is required.';
    } elseif (!preg_match('/^\d{3}-\d{3}-\d{4}$/', $phone)) {
        $errors[] = 'Invalid phone format. Expected XXX-XXX-XXXX.';
    }

    if ($button_text === '') {
        $errors[] = 'CTA Button Text is required.';
    }

    if (!empty($errors)) {
        return array('errors' => $errors, 'warnings' => array(), 'created' => array());
    }

    update_option('mdbb_button_text', $button_text);

    // Optional heading override for the generated Service Areas page (empty =
    // keep the template's "Proudly Serving the Following Areas").
    $service_areas_heading = isset($_POST['mdbb_service_areas_heading']) ? sanitize_text_field(wp_unslash($_POST['mdbb_service_areas_heading'])) : '';
    if ($service_areas_heading === '') {
        delete_option('mdbb_service_areas_heading');
    } else {
        update_option('mdbb_service_areas_heading', $service_areas_heading);
    }

    // Persist the global "Why Choose" icon before generation so apply_content
    // can inject it. The admin UI's source switcher (Default / From set / Custom)
    // posts mdbb_why_choose_icon_source; that active tab is the single source of
    // truth for what we save. Custom SVGs are sanitized server-side; picked icons
    // are resolved from Breakdance's CSV (we never trust a posted SVG for those).
    $wc_icon_source = isset($_POST['mdbb_why_choose_icon_source']) ? sanitize_key(wp_unslash($_POST['mdbb_why_choose_icon_source'])) : '';
    $wc_icon_custom_raw = isset($_POST['mdbb_why_choose_icon_custom']) ? trim((string) wp_unslash($_POST['mdbb_why_choose_icon_custom'])) : '';
    $wc_icon_custom = ($wc_icon_custom_raw !== '' && function_exists('mdbb_sanitize_svg')) ? mdbb_sanitize_svg($wc_icon_custom_raw) : '';
    $wc_icon_slug = isset($_POST['mdbb_why_choose_icon_slug']) ? sanitize_text_field(wp_unslash($_POST['mdbb_why_choose_icon_slug'])) : '';
    $wc_icon_set = isset($_POST['mdbb_why_choose_icon_set']) ? sanitize_text_field(wp_unslash($_POST['mdbb_why_choose_icon_set'])) : '';

    // Back-compat: an older form without the source field falls back to inferring it.
    if ($wc_icon_source !== 'default' && $wc_icon_source !== 'set' && $wc_icon_source !== 'custom') {
        $wc_icon_source = ($wc_icon_custom_raw !== '') ? 'custom' : (($wc_icon_slug !== '' && $wc_icon_slug !== 'custom') ? 'set' : 'default');
    }

    if ($wc_icon_source === 'custom') {
        if ($wc_icon_custom !== '') {
            update_option('mdbb_why_choose_icon', wp_json_encode(array(
                'slug' => 'custom',
                'name' => 'Custom icon',
                'svgCode' => $wc_icon_custom,
                'iconSetSlug' => 'Custom',
            )));
        } elseif ($wc_icon_custom_raw !== '') {
            // Custom SVG provided but sanitized to nothing usable: warn and keep
            // any previously-saved icon instead of silently blanking it.
            $warnings[] = 'The custom Why Choose icon was ignored: no supported drawable content remained after sanitizing. Use a vector SVG (path/circle/rect/…) or a PNG/JPEG embedded via <image> with a base64 data: URI. The previously saved icon (if any) was kept.';
        } else {
            // Custom tab active but nothing entered — fall back to the default.
            delete_option('mdbb_why_choose_icon');
        }
    } elseif ($wc_icon_source === 'set') {
        if ($wc_icon_slug !== '' && $wc_icon_slug !== 'custom' && function_exists('mdbb_find_icon')) {
            $wc_icon = mdbb_find_icon($wc_icon_slug, $wc_icon_set);
            if (is_array($wc_icon) && !empty($wc_icon['svgCode'])) {
                update_option('mdbb_why_choose_icon', wp_json_encode($wc_icon));
            }
        } else {
            // Set tab active but no valid icon picked — keep the template default.
            delete_option('mdbb_why_choose_icon');
        }
    } else {
        // Default source: use each template's built-in icon.
        delete_option('mdbb_why_choose_icon');
    }

    // Global "Why Choose" icon background color (empty = keep template default).
    $wc_icon_bg = isset($_POST['mdbb_why_choose_icon_bg']) ? wp_unslash($_POST['mdbb_why_choose_icon_bg']) : '';
    $wc_icon_bg = function_exists('mdbb_sanitize_css_color') ? mdbb_sanitize_css_color($wc_icon_bg) : '';
    if ($wc_icon_bg === '') {
        delete_option('mdbb_why_choose_icon_bg');
    } else {
        update_option('mdbb_why_choose_icon_bg', $wc_icon_bg);
    }

    // Global "Why Choose" icon (glyph) color (empty = keep template default).
    $wc_icon_color = isset($_POST['mdbb_why_choose_icon_color']) ? wp_unslash($_POST['mdbb_why_choose_icon_color']) : '';
    $wc_icon_color = function_exists('mdbb_sanitize_css_color') ? mdbb_sanitize_css_color($wc_icon_color) : '';
    if ($wc_icon_color === '') {
        delete_option('mdbb_why_choose_icon_color');
    } else {
        update_option('mdbb_why_choose_icon_color', $wc_icon_color);
    }

    if (!$generate_markdown_pages && !$generate_home && !$generate_about_us && !$generate_privacy_policy && !$generate_mobile_terms && !$generate_service_areas && !$generate_sitemap) {
        return array('errors' => array('No pages selected for generation.'), 'warnings' => array(), 'created' => array());
    }

    // Detect upload mode: default to 'md' since JSON upload is removed
    $upload_type = 'md';
    update_option('mdbb_upload_type', $upload_type);

    $mode = isset($_POST['mdbb_replace_pages']) ? 'replace' : 'generate';

    $files = array();
    $service_pages_tsv = isset($_POST['mdbb_service_pages_textarea']) ? trim((string)wp_unslash($_POST['mdbb_service_pages_textarea'])) : '';
    $home_page_tsv = isset($_POST['mdbb_home_textarea']) ? trim((string)wp_unslash($_POST['mdbb_home_textarea'])) : '';
    $about_page_tsv = isset($_POST['mdbb_about_textarea']) ? trim((string)wp_unslash($_POST['mdbb_about_textarea'])) : '';
    $supporting_pages_tsv = isset($_POST['mdbb_supporting_pages_textarea']) ? trim((string)wp_unslash($_POST['mdbb_supporting_pages_textarea'])) : '';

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
        // Persist the submitted file order (drag-and-drop order in custom mode) so
        // the UI can restore it after generation when the same files are re-selected.
        if (!empty($files)) {
            $md_file_order = array();
            foreach ($files as $ordered_file) {
                if (isset($ordered_file['name']) && $ordered_file['name'] !== '') {
                    $md_file_order[] = $ordered_file['name'];
                }
            }
            update_option('mdbb_md_file_order', $md_file_order);
        }
        if (empty($files) && empty($service_pages_tsv) && empty($home_page_tsv) && empty($about_page_tsv) && empty($supporting_pages_tsv)) {
            $errors[] = 'No files or page data provided.';
        }
    }

    if (!empty($errors)) {
        return array('errors' => $errors, 'warnings' => array(), 'created' => array());
    }

    $parsed_entries = array();
    if ($generate_markdown_pages) {
        if (!empty($files)) {
            foreach ($files as $file) {
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                // Surface unrecognized TSV columns (misnamed headers are otherwise
                // silently ignored and the page generates with empty fields).
                if ($ext === 'tsv' && isset($file['tmp_name']) && is_readable($file['tmp_name'])) {
                    $first_line = (string) strtok((string) file_get_contents($file['tmp_name']), "\r\n");
                    if ($first_line !== '') {
                        $warnings = array_merge($warnings, mdbb_collect_unknown_header_warnings(explode("\t", $first_line), $file['name']));
                    }
                }
                $pages_to_add = mdbb_parse_uploaded_file($file);
                if (is_wp_error($pages_to_add)) {
                    $errors[] = $pages_to_add->get_error_message();
                    continue;
                }

                foreach ($pages_to_add as $parsed) {
                    $pageType = mdbb_normalize_page_type_label(
                        isset($parsed['meta']['page_type']) ? $parsed['meta']['page_type'] : ''
                    );
                    $valid_keys = mdbb_get_valid_keys_for_warnings($pageType);
                    $warnings = array_merge($warnings, mdbb_collect_empty_field_warnings($parsed, $valid_keys, $file['name']));

                    $parsed = mdbb_normalize_text_tree($parsed);
                    $parsed_entries[] = array('file' => $file, 'parsed' => $parsed, 'ext' => $ext);
                }
            }
        }

        // TSV Textarea Parser
        if (!empty($service_pages_tsv)) {
            $rows = BDPG_Parser::parse_tsv_string($service_pages_tsv);
            if (!empty($rows)) {
                $warnings = array_merge($warnings, mdbb_collect_unknown_header_warnings($rows[0], 'Service Pages Textarea'));
                $parsed_tsv = BDPG_Parser::parse_rows($rows, 'service-page');
                if (is_wp_error($parsed_tsv)) {
                    $errors[] = 'Textarea TSV Error: ' . $parsed_tsv->get_error_message();
                } else {
                    $mock_file = array('name' => 'Textarea Input');
                    $md_selection_mode = isset($_POST['mdbb_md_selection_mode']) ? sanitize_key(wp_unslash($_POST['mdbb_md_selection_mode'])) : 'all';
                    $selected_tsv_indexes = isset($_POST['mdbb_generate_tsv_rows']) ? array_map('intval', (array) wp_unslash($_POST['mdbb_generate_tsv_rows'])) : null;

                    foreach ($parsed_tsv as $idx => $parsed) {
                        if (!mdbb_row_is_selected($idx, $md_selection_mode, $selected_tsv_indexes)) {
                            continue;
                        }

                        $pageType = mdbb_normalize_page_type_label(
                            isset($parsed['meta']['page_type']) ? $parsed['meta']['page_type'] : ''
                        );
                        $valid_keys = mdbb_get_valid_keys_for_warnings($pageType);
                        $warnings = array_merge($warnings, mdbb_collect_empty_field_warnings($parsed, $valid_keys, 'Textarea'));

                        $parsed = mdbb_normalize_text_tree($parsed);
                        $parsed_entries[] = array('file' => $mock_file, 'parsed' => $parsed, 'ext' => 'tsv');
                    }
                }
            }
        }
    }

    // Home TSV Textarea Parser
    if (!empty($home_page_tsv) && $generate_home) {
            $rows = BDPG_Parser::parse_tsv_string($home_page_tsv);
            if (!empty($rows)) {
                $warnings = array_merge($warnings, mdbb_collect_unknown_header_warnings($rows[0], 'Home Textarea'));
                $parsed_home = BDPG_Parser::parse_rows($rows, 'Home');
                if (is_wp_error($parsed_home)) {
                    $errors[] = 'Home Page Textarea TSV Error: ' . $parsed_home->get_error_message();
                } else {
                    $mock_file = array('name' => 'Home Textarea Input');
                    foreach ($parsed_home as $parsed) {
                        // Force page type to Home and slug to '/'
                        $parsed['meta']['page_type'] = 'Home';
                        $parsed['meta']['url_slug'] = '/';
                        $parsed['content']['page_type'] = 'home';
                        $parsed['content']['PageSlug'] = '/';

                        $valid_keys = mdbb_get_valid_keys_for_warnings('Home');
                        $warnings = array_merge($warnings, mdbb_collect_empty_field_warnings($parsed, $valid_keys, 'Home Textarea'));

                        $parsed = mdbb_normalize_text_tree($parsed);
                        $parsed_entries[] = array('file' => $mock_file, 'parsed' => $parsed, 'ext' => 'tsv');
                    }
                }
            }
        }

        // About Us TSV Textarea Parser
        if (!empty($about_page_tsv) && $generate_about_us) {
            $rows = BDPG_Parser::parse_tsv_string($about_page_tsv);
            if (!empty($rows)) {
                $warnings = array_merge($warnings, mdbb_collect_unknown_header_warnings($rows[0], 'About Us Textarea'));
                $parsed_about = BDPG_Parser::parse_rows($rows, 'About Us');
                if (is_wp_error($parsed_about)) {
                    $errors[] = 'About Us Page Textarea TSV Error: ' . $parsed_about->get_error_message();
                } else {
                    $mock_file = array('name' => 'About Us Textarea Input');
                    foreach ($parsed_about as $parsed) {
                        // Force page type to About Us and slug to '/about-us/'
                        $parsed['meta']['page_type'] = 'About Us';
                        $parsed['meta']['url_slug'] = '/about-us/';
                        $parsed['content']['page_type'] = 'about us';
                        $parsed['content']['PageSlug'] = '/about-us/';

                        $valid_keys = mdbb_get_valid_keys_for_warnings('About Us');
                        $warnings = array_merge($warnings, mdbb_collect_empty_field_warnings($parsed, $valid_keys, 'About Us Textarea'));

                        $parsed = mdbb_normalize_text_tree($parsed);
                        $parsed_entries[] = array('file' => $mock_file, 'parsed' => $parsed, 'ext' => 'tsv');
                    }
                }
            }
        }

    // Supporting Pages TSV Textarea Parser
    if (!empty($supporting_pages_tsv)) {
        $rows = BDPG_Parser::parse_tsv_string($supporting_pages_tsv);
        if (!empty($rows)) {
            $warnings = array_merge($warnings, mdbb_collect_unknown_header_warnings($rows[0], 'Supporting Pages Textarea'));
            $parsed_supporting = BDPG_Parser::parse_rows($rows, 'supporting-page');
            if (is_wp_error($parsed_supporting)) {
                $errors[] = 'Supporting Pages Textarea TSV Error: ' . $parsed_supporting->get_error_message();
            } else {
                // Reverse the array to generate pages in reverse order as requested (last is created first)
                // Preserving keys keeps the original TSV rows indexes matching the front-end checkboxes targets.
                $parsed_supporting = array_reverse($parsed_supporting, true);
                
                $mock_file = array('name' => 'Supporting Pages Textarea Input');
                $md_selection_mode = isset($_POST['mdbb_md_selection_mode']) ? sanitize_key(wp_unslash($_POST['mdbb_md_selection_mode'])) : 'all';
                $selected_supporting_indexes = isset($_POST['mdbb_generate_supporting_tsv_rows']) ? array_map('intval', (array) wp_unslash($_POST['mdbb_generate_supporting_tsv_rows'])) : null;

                foreach ($parsed_supporting as $idx => $parsed) {
                    if (!mdbb_row_is_selected($idx, $md_selection_mode, $selected_supporting_indexes)) {
                        continue;
                    }

                    // Force page type to supporting-page
                    $parsed['meta']['page_type'] = 'supporting-page';
                    $parsed['content']['page_type'] = 'supporting-page';

                    $valid_keys = array(
                        'IntroSectionHeading', 'IntroSectionBody', 'SolutionSectionHeading', 'SolutionSectionBody',
                        'BenefitsSectionHeading', 'BenefitsSectionBody', 'BenefitItems',
                        'WhychooseSectionHeading', 'WhychooseBody', 'WhyChooseItems',
                        'ServicesSectionHeading', 'ServicesSectionBody', 'Services',
                        'CTAHeading', 'CTABody', 'FAQHeading', 'FAQs'
                    );
                    $warnings = array_merge($warnings, mdbb_collect_empty_field_warnings($parsed, $valid_keys, 'Supporting Pages Textarea', array()));

                    $parsed = mdbb_normalize_text_tree($parsed);
                    $parsed_entries[] = array('file' => $mock_file, 'parsed' => $parsed, 'ext' => 'tsv');
                }
            }
        }
    }

    $service_counter = 0;
    $base_local_timestamp = current_time('timestamp', 0);
    $base_gmt_timestamp = current_time('timestamp', 1);

    // Count service-type pages (everything that isn't Home/About) so we can date
    // them oldest-first: the first uploaded file gets the oldest post_date and the
    // last gets the newest. Sites list services oldest-first, so uploading files
    // top-to-bottom now yields the intended top-to-bottom order.
    $total_service_pages = 0;
    foreach ($parsed_entries as $entry) {
        $entryType = isset($entry['parsed']['meta']['page_type']) ? $entry['parsed']['meta']['page_type'] : '';
        if (stripos($entryType, 'home') === false && stripos($entryType, 'about') === false) {
            $total_service_pages++;
        }
    }

    foreach ($parsed_entries as $idx => $entry) {
        $parsed = $entry['parsed'];
        
        $pageType = isset($parsed['meta']['page_type']) ? $parsed['meta']['page_type'] : '';
        $slug = mdbb_resolve_existing_slug($parsed);
        if (stripos($pageType, 'home') !== false) {
            $parsed['meta']['url_slug'] = '/';
            $parsed['content']['PageSlug'] = '/';
        } else {
            $parsed['meta']['url_slug'] = '/' . $slug . '/';
            $parsed['content']['PageSlug'] = '/' . $slug . '/';
        }

        if ($slug === 'home') {
            $generated_home_page = true;
        }
        
        // Handle duplicate checking
        $action_result = mdbb_handle_existing_page_by_slug($slug, $mode);
        if ($action_result === 'skip') {
            $warnings[] = $entry['file']['name'] . ': Page with slug "' . $slug . '" already exists. Skipped.';
            unset($parsed_entries[$idx]);
            continue;
        }

        $post_args = array(
            'post_title' => $parsed['meta']['page_name'],
            'post_name' => $slug,
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_content' => ''
        );

        $is_service_page = (stripos($pageType, 'home') === false && stripos($pageType, 'about') === false);
        if ($is_service_page) {
            // Oldest-first: first uploaded service page is dated furthest in the past,
            // the last uploaded is dated closest to now.
            $offset = ($total_service_pages - 1 - $service_counter) * 60;
            if ($offset < 0) {
                $offset = 0;
            }
            $local_time = $base_local_timestamp - $offset;
            $gmt_time = $base_gmt_timestamp - $offset;
            $post_args['post_date'] = date('Y-m-d H:i:s', $local_time);
            $post_args['post_date_gmt'] = date('Y-m-d H:i:s', $gmt_time);
            // menu_order is the canonical WordPress ordering field: it makes the
            // user-defined order stick in the WP Pages list, nav menus and
            // Breakdance (post_date only orders date-sorted views).
            $post_args['menu_order'] = $service_counter + 1;
            $service_counter++;
        }

        $post_id = wp_insert_post($post_args, true);

        if (is_wp_error($post_id)) {
            $errors[] = $entry['file']['name'] . ': ' . $post_id->get_error_message();
            unset($parsed_entries[$idx]); // Remove from next pass
            continue;
        }

        $parsed_entries[$idx]['post_id'] = $post_id;
        $parsed_entries[$idx]['parsed'] = $parsed; // Update slug in stored parsed data

        // Register page immediately so subsequent pages can link to it
        if (isset($parsed['meta']['page_type']) && stripos($parsed['meta']['page_type'], 'supporting') !== false) {
            mdbb_register_supporting_page($post_id, $parsed['meta']);
        } else {
            mdbb_register_service_page($post_id, $parsed['meta']);
        }

        // File Service/Supporting pages into HappyFiles folders (created on demand).
        // Safe no-op when HappyFiles Pro / the Pages post type isn't enabled.
        if (function_exists('mdbb_happyfiles_assign_page')) {
            $hf_type = isset($parsed['meta']['page_type']) ? $parsed['meta']['page_type'] : '';
            if (stripos($hf_type, 'supporting') !== false) {
                mdbb_happyfiles_assign_page($post_id, 'Supporting Pages');
            } elseif (stripos($hf_type, 'service') !== false) {
                mdbb_happyfiles_assign_page($post_id, 'Services');
            }
        }

        $created[] = $post_id;
    }

    // Pass 3: Generate Content and Update Posts
    foreach ($parsed_entries as $entry) {
        $parsed = $entry['parsed'];
        $post_id = $entry['post_id'];
        $file = $entry['file'];
        $ext = $entry['ext'];

        // Perform linking
        if (isset($parsed['content']['servicesText'])) {
            // Task 2: servicesText is already HTML from mdbb_parse_services_html, so we don't wrap in paragraphs again
            $parsed['content']['servicesText'] = mdbb_autolink_services($parsed['content']['servicesText'], $parsed['meta']['url_slug']);
        }
        
        // Enrich Home page service items
        if (isset($parsed['meta']['page_type']) && stripos($parsed['meta']['page_type'], 'home') !== false) {
             if (isset($parsed['content']['serviceItems']) && is_array($parsed['content']['serviceItems'])) {
                 $parsed['content']['serviceItems'] = mdbb_enrich_service_items_with_links($parsed['content']['serviceItems']);
             }
             if (isset($parsed['content']['Services']) && is_array($parsed['content']['Services'])) {
                 $parsed['content']['Services'] = mdbb_enrich_services_v2_with_links($parsed['content']['Services']);
             }
             // Note: the SEO Settings [Services] field is intentionally left empty
             // by default and is not auto-populated from the home page keyword.
             if (isset($parsed['content']['ctaTitle'])) {
                 update_option('mdbb_home_cta_title', $parsed['content']['ctaTitle']);
             }
             if (isset($parsed['content']['ctaText'])) {
                 update_option('mdbb_home_cta_text', $parsed['content']['ctaText']);
             }
        }

        mdbb_log_parsed_markdown($file['name'], $parsed);

        $templatePath = MDBB_SERVICE_TEMPLATE_PATH;
        if (isset($parsed['meta']['page_type']) && stripos($parsed['meta']['page_type'], 'about us') !== false) {
            $templatePath = MDBB_ABOUT_TEMPLATE_PATH;
        } elseif (isset($parsed['meta']['page_type']) && stripos($parsed['meta']['page_type'], 'home') !== false) {
            $templatePath = MDBB_HOME_TEMPLATE_PATH;
        } elseif (isset($parsed['meta']['page_type']) && stripos($parsed['meta']['page_type'], 'supporting') !== false) {
            $templatePath = MDBB_SUPPORTING_TEMPLATE_PATH;
        }

        $template = mdbb_load_template($templatePath);
        if (is_wp_error($template)) {
            $errors[] = $file['name'] . ': ' . $template->get_error_message();
            continue;
        }

        $locationsRaw = isset($_POST['mdbb_locations']) ? sanitize_textarea_field(wp_unslash($_POST['mdbb_locations'])) : '';
        $locationsURL = isset($_POST['mdbb_locations_url']) ? esc_url_raw(wp_unslash($_POST['mdbb_locations_url'])) : '';
        $homeCtaBgUrl = isset($_POST['mdbb_home_cta_bg_url']) ? esc_url_raw(wp_unslash($_POST['mdbb_home_cta_bg_url'])) : '';
        $homeCtaBgType = isset($_POST['mdbb_home_cta_bg_type']) ? sanitize_key(wp_unslash($_POST['mdbb_home_cta_bg_type'])) : 'image';
        if (!in_array($homeCtaBgType, array('image', 'video'), true)) {
            $homeCtaBgType = 'image';
        }
        $locGroups = mdbb_prepare_locations_groups($locationsRaw);

        $breakdance = BDPG_Generator::apply_content(
            $template,
            $parsed['content'],
            $phone,
            array(
                'locations_group1' => isset($locGroups['group1']) ? $locGroups['group1'] : '',
                'locations_group2' => isset($locGroups['group2']) ? $locGroups['group2'] : '',
                'main_group' => isset($locGroups['main_group']) ? $locGroups['main_group'] : '',
                'locations_url' => $locationsURL,
                'home_cta_bg_url' => $homeCtaBgUrl,
                'home_cta_bg_type' => $homeCtaBgType,
                // Reliable page type (from meta) so apply_content can keep the
                // Why Choose CTA button on home only. content['page_type'] isn't
                // set on the uploaded-.md path, so pass it explicitly.
                'page_type' => isset($parsed['meta']['page_type']) ? $parsed['meta']['page_type'] : ''
            )
        );

        if (is_wp_error($breakdance)) {
            $errors[] = $file['name'] . ': ' . $breakdance->get_error_message();
            continue;
        }

        foreach ($parsed['meta'] as $key => $value) {
            update_post_meta($post_id, 'mdbb_' . $key, $value);
        }
        foreach ($parsed['content'] as $key => $value) {
            update_post_meta($post_id, 'mdbb_' . $key, $value);
        }
        update_post_meta($post_id, 'mdbb_phone', $phone);

        if (isset($parsed['meta']['primary_keyword'])) {
            update_post_meta($post_id, '_yoast_wpseo_focuskw', $parsed['meta']['primary_keyword']);
            update_post_meta($post_id, '_yoast_wpseo_focuskw_text_input', $parsed['meta']['primary_keyword']);
        }
        if (isset($parsed['meta']['title_tag'])) {
            update_post_meta($post_id, '_yoast_wpseo_title', $parsed['meta']['title_tag']);
        }
        if (isset($parsed['meta']['meta_description'])) {
            update_post_meta($post_id, '_yoast_wpseo_metadesc', $parsed['meta']['meta_description']);
        }

        if (isset($breakdance['tree_json_string'])) {
            $tree = $breakdance['tree_json_string'];
            $btn_text = get_option('mdbb_button_text', 'Get A Free Estimate!');
            if (isset($tree['root'])) {
                BDPG_Generator::replace_button_text($tree['root'], $btn_text);
            }
            $payload = array(
                'tree_json_string' => wp_json_encode($tree)
            );
            update_post_meta($post_id, '_breakdance_data', wp_slash(wp_json_encode($payload)));
        }
    }

    // Save phone number for admin display
    update_option('mdbb_phone_number', $phone);
    // Task 6: Save locations to options
    update_option('mdbb_locations_raw', isset($_POST['mdbb_locations']) ? sanitize_textarea_field(wp_unslash($_POST['mdbb_locations'])) : '');
    update_option('mdbb_locations_url', isset($_POST['mdbb_locations_url']) ? esc_url_raw(wp_unslash($_POST['mdbb_locations_url'])) : '');
    update_option('mdbb_home_cta_bg_url', isset($_POST['mdbb_home_cta_bg_url']) ? esc_url_raw(wp_unslash($_POST['mdbb_home_cta_bg_url'])) : '');
    $cta_bg_type_to_save = isset($_POST['mdbb_home_cta_bg_type']) ? sanitize_key(wp_unslash($_POST['mdbb_home_cta_bg_type'])) : 'image';
    if (!in_array($cta_bg_type_to_save, array('image', 'video'), true)) {
        $cta_bg_type_to_save = 'image';
    }
    update_option('mdbb_home_cta_bg_type', $cta_bg_type_to_save);

    // Save button text
    $button_text_val = isset($_POST['mdbb_button_text']) ? sanitize_text_field(wp_unslash($_POST['mdbb_button_text'])) : '';
    update_option('mdbb_button_text', $button_text_val);

    // Save Privacy Policy email and address
    update_option('mdbb_privacy_email', isset($_POST['mdbb_privacy_email']) ? sanitize_email(wp_unslash($_POST['mdbb_privacy_email'])) : '');
    update_option('mdbb_privacy_address', isset($_POST['mdbb_privacy_address']) ? sanitize_text_field(wp_unslash($_POST['mdbb_privacy_address'])) : '');

    if ($generate_privacy_policy) {
        $privacy_post_id = mdbb_generate_privacy_policy();
        if (!empty($privacy_post_id)) {
            $created[] = $privacy_post_id;
        }
    }
    if ($generate_mobile_terms) {
        $mobile_terms_post_id = mdbb_generate_mobile_terms();
        if (!empty($mobile_terms_post_id)) {
            $created[] = $mobile_terms_post_id;
        }
    }
    if ($generate_service_areas) {
        $service_areas_post_id = mdbb_generate_service_areas();
        if (!empty($service_areas_post_id)) {
            $created[] = $service_areas_post_id;
        }
    }
    if ($generate_sitemap) {
        mdbb_create_sitemap_menu();
        $sitemap_post_id = mdbb_generate_sitemap_page();
        if (!empty($sitemap_post_id)) {
            $created[] = $sitemap_post_id;
        }
    }
    if ($generated_home_page) {
        mdbb_set_static_home_page();
    }

    // Task 4: SEO descriptions are now generated manually via button, not automatically

    return array('errors' => $errors, 'warnings' => $warnings, 'created' => $created);
}
