<?php
if (!defined('ABSPATH')) {
    exit;
}

class BDPG_Generator
{
    /**
     * Traverses the Breakdance tree and returns the maximum integer node ID found.
     *
     * @param array $node The current node.
     * @return int The maximum ID.
     */
    public static function find_max_id($node)
    {
        $max = isset($node['id']) ? (int)$node['id'] : 0;
        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $child) {
                $max = max($max, self::find_max_id($child));
            }
        }
        return $max;
    }

    /**
     * Recursively updates all parent IDs in the tree.
     */
    public static function update_parent_ids(&$node, $parentId = 0)
    {
        if (isset($node['id'])) {
            $node['_parentId'] = $parentId;
        }
        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $index => $child) {
                self::update_parent_ids($node['children'][$index], isset($node['id']) ? $node['id'] : 0);
            }
        }
    }

    /**
     * Injects the custom page contents into the template tree using the BDPG algorithm.
     */
    public static function apply_content($template, $content, $phone, $extra = array())
    {
        if (isset($template['tree_json_string']) && is_array($template['tree_json_string'])) {
            $tree = $template['tree_json_string'];
        } elseif (isset($template['root']) && is_array($template['root'])) {
            $tree = $template;
        } else {
            return new WP_Error('template_error', 'Template JSON is invalid or missing tree.');
        }

        // Initialize node ID generator starting with max existing ID + 1
        // Use _nextNodeId from the template if available (most reliable),
        // otherwise calculate from the root node — NOT from $tree which is
        // a wrapper object with 'root' key, not 'id'/'children'.
        if (isset($tree['_nextNodeId']) && (int)$tree['_nextNodeId'] > 0) {
            $next_id = (int)$tree['_nextNodeId'];
        } elseif (isset($tree['root'])) {
            $next_id = self::find_max_id($tree['root']) + 1;
        } else {
            $next_id = self::find_max_id($tree) + 1;
        }

        // Build-time shared sections: a single source of truth in
        // templates/sections/*.json overrides the matching inline page section,
        // so one edit propagates to Home/Service/Supporting on next generation.
        // Missing/invalid file → no-op (page keeps its inline section).
        if (isset($tree['root']) && function_exists('mdbb_load_section_template')) {
            $shared_why_choose = mdbb_load_section_template('why-choose');
            if (is_array($shared_why_choose) && isset($shared_why_choose['data'])) {
                self::inject_shared_section($tree['root'], '/why\s*choose/i', $shared_why_choose, $next_id);
                // The Why Choose CTA button is home-only. The shared section is the
                // single source of truth and carries the button (marked with the
                // friendlyName "Why Choose Button"); strip it on every other page type.
                // Prefer the explicit page type from $extra (reliable across the
                // uploaded-.md and TSV paths); fall back to content['page_type'].
                if (isset($extra['page_type']) && $extra['page_type'] !== '') {
                    $page_type = (string) $extra['page_type'];
                } else {
                    $page_type = isset($content['page_type']) ? (string) $content['page_type'] : '';
                }
                if (stripos($page_type, 'home') === false) {
                    self::remove_nodes_by_friendly_name($tree['root'], '/why\s*choose\s*button/i');
                }
            }
        }

        // Clean values and set up safe string replacements
        $replaceMap = array();
        $richTextMap = array();

        // 1. Text normalization & replacement lists
        $simple_fields = array(
            'introTitle' => 'PageTitle',
            'introText' => 'IntroSectionBody',
            'benefitsTitle' => 'BenefitsSectionHeading',
            'benefitsText' => 'BenefitsSectionBody',
            'whychooseTitle' => 'WhychooseSectionHeading',
            'WhychooseSectionHeading' => 'WhyChooseSectionHeading',
            'WhyChooseSectionHeading' => 'WhyChooseSectionHeading',
            'whychooseText' => 'WhychooseBody',
            'WhychooseBody' => 'WhyChooseBody',
            'WhyChooseBody' => 'WhyChooseBody',
            'servicesTitle' => 'ServicesSectionHeading',
            'faqTitle' => 'FAQTitle',
            'FAQTitle' => 'FAQTitle',
            'faqHeading' => 'FAQHeading',
            'FAQHeading' => 'FAQHeading',
            'faqText' => 'FAQBody',
            'FAQBody' => 'FAQBody',
            'ctaTitle' => 'CTAHeading',
            'ctaText' => 'CTABody'
        );

        foreach ($simple_fields as $old => $new) {
            $val = isset($content[$new]) ? $content[$new] : (isset($content[$old]) ? $content[$old] : '');
            
            if ($new === 'IntroSectionBody' || $old === 'introText') {
                if (is_array($val)) {
                    $paragraphs = $val;
                    $val_str = implode("\n\n", $val);
                    $replaceMap[$old] = $val_str;
                    $replaceMap[$new] = $val_str;
                    $richTextMap[$old] = self::paragraphs_to_html($paragraphs);
                    $richTextMap[$new] = self::paragraphs_to_html($paragraphs);
                    continue;
                }
            }

            if (is_array($val)) {
                $val = implode("\n\n", $val);
            }

            if ($val !== '') {
                $replaceMap[$old] = $val;
                $replaceMap[$new] = $val;

                // Rich text version wrapped in paragraphs
                $paragraphs = self::split_paragraphs($val);
                $richTextMap[$old] = self::paragraphs_to_html($paragraphs);
                $richTextMap[$new] = self::paragraphs_to_html($paragraphs);
            }
        }

        // Add additional unique mapping fields
        if (isset($content['PageTitle'])) {
            $replaceMap['PageTitle'] = $content['PageTitle'];
            $replaceMap['introTitle'] = $content['PageTitle'];
        }
        if (isset($content['IntroSectionHeading'])) {
            $replaceMap['IntroSectionHeading'] = $content['IntroSectionHeading'];
        }
        if (isset($content['SolutionSectionHeading'])) {
            $replaceMap['SolutionSectionHeading'] = $content['SolutionSectionHeading'];
        }
        if (isset($content['SolutionSectionBody'])) {
            $paragraphs = is_array($content['SolutionSectionBody']) ? $content['SolutionSectionBody'] : self::split_paragraphs($content['SolutionSectionBody']);
            $richTextMap['SolutionSectionBody'] = self::paragraphs_to_html($paragraphs);
        }
        if (isset($content['faq_section_heading']) && $content['faq_section_heading'] !== '') {
            $replaceMap['faq_section_heading'] = $content['faq_section_heading'];
        } elseif (isset($content['FAQHeading']) && $content['FAQHeading'] !== '') {
            $replaceMap['faq_section_heading'] = $content['FAQHeading'];
        } elseif (isset($content['faqTitle']) && $content['faqTitle'] !== '') {
            $replaceMap['faq_section_heading'] = $content['faqTitle'];
        }

        // Supporting page fields mapping and fallbacks
        if (isset($content['page_type']) && $content['page_type'] === 'supporting-page') {
            $replaceMap['H1'] = isset($content['IntroSectionHeading']) ? $content['IntroSectionHeading'] : '';
            if (isset($content['IntroSectionBody'])) {
                $paragraphs = is_array($content['IntroSectionBody']) ? $content['IntroSectionBody'] : self::split_paragraphs($content['IntroSectionBody']);
                $richTextMap['Intro Paragraph'] = self::paragraphs_to_html($paragraphs);
            }
            $replaceMap['Problem Solution H2'] = isset($content['SolutionSectionHeading']) ? $content['SolutionSectionHeading'] : '';
            if (isset($content['SolutionSectionBody'])) {
                $paragraphs = is_array($content['SolutionSectionBody']) ? $content['SolutionSectionBody'] : self::split_paragraphs($content['SolutionSectionBody']);
                $richTextMap['Problem Solution P'] = self::paragraphs_to_html($paragraphs);
            }
            $replaceMap['Benefits H2'] = isset($content['BenefitsSectionHeading']) ? $content['BenefitsSectionHeading'] : '';
            if (isset($content['BenefitsSectionBody'])) {
                $richTextMap['Benefits Intro'] = self::paragraphs_to_html(self::split_paragraphs($content['BenefitsSectionBody']));
            }
            $replaceMap['Why Choose H2'] = isset($content['WhychooseSectionHeading']) ? $content['WhychooseSectionHeading'] : '';
            if (isset($content['WhychooseBody'])) {
                $richTextMap['Why Choose Intro'] = self::paragraphs_to_html(self::split_paragraphs($content['WhychooseBody']));
            }
            $replaceMap['Comp Services H2<br>'] = isset($content['ServicesSectionHeading']) ? $content['ServicesSectionHeading'] : '';
            $replaceMap['Comp Services H2'] = isset($content['ServicesSectionHeading']) ? $content['ServicesSectionHeading'] : '';
            if (isset($content['ServicesSectionBody'])) {
                $richTextMap['Comp Services Intro'] = self::paragraphs_to_html(self::split_paragraphs($content['ServicesSectionBody']));
            }
            $replaceMap['CTA H2'] = isset($content['CTAHeading']) ? $content['CTAHeading'] : '';
            if (isset($content['CTABody'])) {
                $richTextMap['CTA Body'] = self::paragraphs_to_html(self::split_paragraphs($content['CTABody']));
            }
            $replaceMap['FAQ H2'] = isset($content['FAQHeading']) ? $content['FAQHeading'] : '';
            if (isset($content['FAQBody'])) {
                $richTextMap['FAQs Reviewed By:'] = self::paragraphs_to_html(self::split_paragraphs($content['FAQBody']));
            } else {
                $richTextMap['FAQs Reviewed By:'] = '';
            }
        }

        // Home page fields mapping and fallbacks
        $home_mappings = array(
            'HeroHeading' => 'heroTitle',
            'HeroBody' => 'heroText',
            'WelcomeHeading' => 'welcomeTitle',
            'WelcomeBody' => 'welcomeText',
            'ReviewsHeading' => 'reviewsTitle',
            'ReviewsBody' => 'reviewsText',
            'ServicesSectionHeading' => 'serviceboxesTitle',
            'LocationsHeading' => 'locationsTitle',
            'LocationsBody' => 'locationsText',
            'GeneralSeoHeading' => 'GeneralSeoHeading',
            'GeneralSeoBody' => 'GeneralSeoBody',
            'WhyChooseSectionHeading' => 'whychooseTitle',
            'WhyChooseBody' => 'whychooseText',
            'FAQHeading' => 'faqTitle',
            'FAQBody' => 'faqText',
            'CTAHeading' => 'ctaTitle',
            'CTABody' => 'ctaText',
        );

        foreach ($home_mappings as $new_key => $old_key) {
            $val = '';
            if (isset($content[$new_key]) && $content[$new_key] !== '') {
                $val = $content[$new_key];
            } elseif (isset($content[$old_key]) && $content[$old_key] !== '') {
                $val = $content[$old_key];
            }

            if ($val !== '') {
                if (is_array($val)) {
                    $val = implode("\n\n", $val);
                }
                $replaceMap[$new_key] = $val;
                $replaceMap[$old_key] = $val;

                $paragraphs = self::split_paragraphs($val);
                $html = self::paragraphs_to_html($paragraphs);
                $richTextMap[$new_key] = $html;
                $richTextMap[$old_key] = $html;
            }
        }

        // Global replacements in tree
        if (isset($tree['root'])) {
            // Apply repeaters first so they get cloned before string values are substituted
            $benefitsItems = isset($content['BenefitItems']) ? $content['BenefitItems'] : (isset($content['benefitsItems']) ? $content['benefitsItems'] : array());
            $whychooseItems = isset($content['WhyChooseItems']) ? $content['WhyChooseItems'] : (isset($content['whychooseItems']) ? $content['whychooseItems'] : array());
            $serviceItems = isset($content['serviceItems']) ? $content['serviceItems'] : array();
            $faqItems = isset($content['FAQs']) ? $content['FAQs'] : (isset($content['faqItems']) ? $content['faqItems'] : array());

            // ── A. Cloned BenefitItems repeater ────────────────────────────
            $benefits_count = count($benefitsItems);
            $benefits_index = 0;
            self::replace_item_nodes(
                $tree['root'],
                function ($node) {
                    return self::node_is_item_container($node, 'BenefitItemHeading', 'BenefitItemBody', 'Key Service') ||
                           self::node_is_item_container($node, 'benefitsItemTitle', 'benefitsItemText', 'Key Service') ||
                           self::node_is_item_container($node, 'Benefit H3', 'Benefit Body', 'Key Service');
                },
                $benefitsItems,
                function (&$node, $item) use ($benefits_count, &$benefits_index) {
                    $title = isset($item['title']) ? $item['title'] : (isset($item['benefitsItemTitle']) ? $item['benefitsItemTitle'] : '');
                    $text = isset($item['text']) ? $item['text'] : (isset($item['benefitsItemText']) ? $item['benefitsItemText'] : '');
                    $textHtml = self::paragraphs_to_html(is_array($text) ? $text : self::split_paragraphs($text));

                    self::replace_node_text_values($node, array(
                        'BenefitItemHeading' => $title,
                        'benefitsItemTitle' => $title,
                        'Benefit H3' => $title
                    ), array(
                        'BenefitItemBody' => $textHtml,
                        'benefitsItemText' => $textHtml,
                        'Benefit Body' => $textHtml
                    ));

                    if ($benefits_count % 2 !== 0 && $benefits_index === $benefits_count - 1) {
                        if (!isset($node['data']['properties']['settings'])) {
                            $node['data']['properties']['settings'] = array();
                        }
                        if (!isset($node['data']['properties']['settings']['advanced'])) {
                            $node['data']['properties']['settings']['advanced'] = array();
                        }
                        if (!isset($node['data']['properties']['settings']['advanced']['css'])) {
                            $node['data']['properties']['settings']['advanced']['css'] = array();
                        }
                        $node['data']['properties']['settings']['advanced']['css']['breakpoint_base'] = "%%SELECTOR%% {\n  grid-column-start:1;\n  grid-column-end:-1;\n}";
                    }

                    $benefits_index++;
                },
                $next_id
            );

            // ── B. Cloned WhyChooseItems repeater ──────────────────────────
            $whychoose_count = count($whychooseItems);
            $whychoose_index = 0;
            self::replace_item_nodes(
                $tree['root'],
                function ($node) {
                    return self::node_is_item_container($node, 'WhyChooseItemHeading', 'WhyChooseItemBody', 'Item') ||
                           self::node_is_item_container($node, 'whychooseItemTitle', 'whychooseItemText', 'Item') ||
                           self::node_is_item_container($node, 'Why Choose H3', 'Why Choose Body', 'Item');
                },
                $whychooseItems,
                function (&$node, $item) use ($whychoose_count, &$whychoose_index) {
                    $title = isset($item['WhyChooseItemHeading']) ? $item['WhyChooseItemHeading'] : (isset($item['whychooseItemTitle']) ? $item['whychooseItemTitle'] : (isset($item['title']) ? $item['title'] : ''));
                    $text = isset($item['WhyChooseItemBody']) ? $item['WhyChooseItemBody'] : (isset($item['whychooseItemText']) ? $item['whychooseItemText'] : (isset($item['text']) ? $item['text'] : ''));
                    $textHtml = self::paragraphs_to_html(is_array($text) ? $text : self::split_paragraphs($text));

                    self::replace_node_text_values($node, array(
                        'WhyChooseItemHeading' => $title,
                        'whychooseItemTitle' => $title,
                        'Why Choose H3' => $title
                    ), array(
                        'WhyChooseItemBody' => $textHtml,
                        'whychooseItemText' => $textHtml,
                        'Why Choose Body' => $textHtml
                    ));

                    if ($whychoose_count % 2 !== 0 && $whychoose_index === $whychoose_count - 1) {
                        if (!isset($node['data']['properties']['settings'])) {
                            $node['data']['properties']['settings'] = array();
                        }
                        if (!isset($node['data']['properties']['settings']['advanced'])) {
                            $node['data']['properties']['settings']['advanced'] = array();
                        }
                        if (!isset($node['data']['properties']['settings']['advanced']['css'])) {
                            $node['data']['properties']['settings']['advanced']['css'] = array();
                        }
                        $node['data']['properties']['settings']['advanced']['css']['breakpoint_base'] = "%%SELECTOR%% {\n  grid-column-start:1;\n  grid-column-end:-1;\n}";
                    }

                    $whychoose_index++;
                },
                $next_id
            );

            // ── C. Services list auto-linking / repeaters ──────────────────
            $services = isset($content['Services']) ? $content['Services'] : (isset($content['serviceItems']) ? $content['serviceItems'] : array());
            if (!empty($services) && is_array($services)) {
                // New Column prototype ServiceHeading, serviceLink, ServiceBody
                self::replace_item_nodes(
                    $tree['root'],
                    function ($node) {
                        return self::node_is_item_container($node, 'ServiceHeading', 'ServiceBody', 'Column');
                    },
                    $services,
                    function (&$node, $item) {
                        $heading = isset($item['ServiceHeading']) ? $item['ServiceHeading'] : (isset($item['serviceitemTitle']) ? $item['serviceitemTitle'] : (isset($item['title']) ? $item['title'] : ''));
                        $link = isset($item['serviceLink']) ? $item['serviceLink'] : (isset($item['serviceitemLink']) ? $item['serviceitemLink'] : '');
                        $body = isset($item['ServiceBody']) ? $item['ServiceBody'] : (isset($item['serviceitemText']) ? $item['serviceitemText'] : (isset($item['text']) ? $item['text'] : ''));
                        
                        self::replace_node_text_values($node, array(
                            'ServiceHeading' => $heading
                        ), array());
                        self::replace_generic_link_values($node, array(
                            'serviceLink' => $link,
                            '/serviceLink/' => $link,
                            'serviceitemLink' => $link,
                            '/serviceitemLink/' => $link
                        ));
                        if ($body !== '') {
                            $val = $body;
                            if (strpos($val, '<p>') === false && strpos($val, '<a ') === false) {
                                $val = self::paragraphs_to_html(self::split_paragraphs($val));
                            }
                            self::replace_node_text_values($node, array(), array(
                                'ServiceBody' => $val
                            ));
                        }
                    },
                    $next_id
                );

                // Old Column prototype serviceitemTitle, serviceitemLink, serviceitemText
                self::replace_item_nodes(
                    $tree['root'],
                    function ($node) {
                        return self::node_is_item_container($node, 'serviceitemTitle', 'serviceitemText', 'Column');
                    },
                    $services,
                    function (&$node, $item) {
                        $heading = isset($item['serviceitemTitle']) ? $item['serviceitemTitle'] : (isset($item['ServiceHeading']) ? $item['ServiceHeading'] : (isset($item['title']) ? $item['title'] : ''));
                        $link = isset($item['serviceitemLink']) ? $item['serviceitemLink'] : (isset($item['serviceLink']) ? $item['serviceLink'] : '');
                        $body = isset($item['serviceitemText']) ? $item['serviceitemText'] : (isset($item['ServiceBody']) ? $item['ServiceBody'] : (isset($item['text']) ? $item['text'] : ''));
                        
                        self::replace_node_text_values($node, array(
                            'serviceitemTitle' => $heading
                        ), array());
                        self::replace_generic_link_values($node, array(
                            'serviceitemLink' => $link,
                            '/serviceitemLink/' => $link,
                            'serviceLink' => $link,
                            '/serviceLink/' => $link
                        ));
                        if ($body !== '') {
                            $val = $body;
                            if (strpos($val, '<p>') === false && strpos($val, '<a ') === false) {
                                $val = self::paragraphs_to_html(self::split_paragraphs($val));
                            }
                            self::replace_node_text_values($node, array(), array(
                                'serviceitemText' => $val
                            ));
                        }
                    },
                    $next_id
                );

                // Fallback for rich text map Services
                $servicesHTML = '';
                foreach ($services as $item) {
                    $title = isset($item['title']) ? $item['title'] : (isset($item['ServiceHeading']) ? $item['ServiceHeading'] : (isset($item['serviceitemTitle']) ? $item['serviceitemTitle'] : ''));
                    $text = isset($item['text']) ? $item['text'] : (isset($item['ServiceBody']) ? $item['ServiceBody'] : (isset($item['serviceitemText']) ? $item['serviceitemText'] : ''));
                    // Services case-insensitive interlinking matching
                    $text = self::autolink_services_markup($text, $title);
                    $servicesHTML .= self::render_service_block($title, array($text));
                }
                $richTextMap['Services'] = $servicesHTML;
                $richTextMap['servicesText'] = $servicesHTML;
                $replaceMap['<h3>Service H3</h3><p>Service Body</p>'] = $servicesHTML;
                $replaceMap['<h3>Service H3</h3>\n<p>Service Body</p>'] = $servicesHTML;
            }

            // ── D. Cloned FAQs repeater ─────────────────────────────────────
            if (!empty($faqItems)) {
                self::replace_faq_node($tree['root'], $faqItems);
            }

            // ── E. Generic Text Substitutions (JSON-Safe) ───────────────────
            self::replace_tree_strings($tree['root'], $replaceMap, $richTextMap);

            // Phone format normalization and injection
            self::replace_phone_values($tree['root'], $phone);

            // Replace locations and background images
            $loc_url = !empty($extra['locations_url']) ? $extra['locations_url'] : get_option('mdbb_locations_url', '');
            if ($loc_url) {
                self::replace_php_code_placeholders($tree['root'], array(
                    'locationsURL' => $loc_url,
                    'locationURL' => $loc_url
                ));
            }
            if ((isset($extra['locations_group1']) && $extra['locations_group1'] !== '') || (isset($extra['locations_group2']) && $extra['locations_group2'] !== '') || (isset($extra['main_group']) && $extra['main_group'] !== '')) {
                self::replace_locations_placeholders(
                    $tree['root'],
                    isset($extra['locations_group1']) ? $extra['locations_group1'] : '',
                    isset($extra['locations_group2']) ? $extra['locations_group2'] : '',
                    isset($extra['main_group']) ? $extra['main_group'] : ''
                );
            }
            if (isset($extra['home_cta_bg_url']) && $extra['home_cta_bg_url'] !== '') {
                $cta_bg_type = isset($extra['home_cta_bg_type']) ? $extra['home_cta_bg_type'] : 'image';
                self::replace_home_cta_background($tree['root'], $extra['home_cta_bg_url'], $cta_bg_type);
            }

            // Button texts
            $button_text = get_option('mdbb_button_text', 'Get A Free Estimate!');
            self::replace_button_text($tree['root'], $button_text);

            // Global "Why Choose" item icon + background color (applies to
            // home/service/supporting). When neither is configured, the
            // template's default icon/background is kept.
            $why_choose_icon_json = get_option('mdbb_why_choose_icon', '');
            $why_choose_icon = $why_choose_icon_json ? json_decode($why_choose_icon_json, true) : null;
            $has_wc_icon = is_array($why_choose_icon) && !empty($why_choose_icon['svgCode']);
            $why_choose_icon_bg = (string) get_option('mdbb_why_choose_icon_bg', '');
            $why_choose_icon_color = (string) get_option('mdbb_why_choose_icon_color', '');
            if ($has_wc_icon || $why_choose_icon_bg !== '' || $why_choose_icon_color !== '') {
                self::replace_why_choose_icon(
                    $tree['root'],
                    $has_wc_icon ? $why_choose_icon : null,
                    $why_choose_icon_bg,
                    $why_choose_icon_color
                );
            }

            // Keep nextNodeId correct and update parent IDs
            $tree['_nextNodeId'] = $next_id;
            self::update_parent_ids($tree['root'], 0);
        }

        $template['tree_json_string'] = $tree;
        return $template;
    }

    /**
     * Split string by double newlines.
     */
    private static function split_paragraphs($text)
    {
        if (empty($text)) {
            return array();
        }
        $parts = preg_split('/\n\s*\n/', trim($text));
        $clean = array();
        foreach ($parts as $part) {
            $cleaned = trim(preg_replace('/\s+/', ' ', $part));
            if ($cleaned !== '') {
                $clean[] = $cleaned;
            }
        }
        return $clean;
    }

    /**
     * Wrapped paragraphs to HTML.
     */
    private static function paragraphs_to_html($paragraphs)
    {
        if (empty($paragraphs)) {
            return '';
        }
        $html = '';
        foreach ($paragraphs as $p) {
            $html .= '<p>' . esc_html($p) . '</p>';
        }
        return $html;
    }

    /**
     * Services Case-Insensitive Interlinking Markup Generator.
     */
    private static function autolink_services_markup($text, $title)
    {
        $escapedText = esc_html($text);
        
        $services = get_option('mdbb_service_pages', array());
        $link = '';
        if (is_array($services)) {
            foreach ($services as $slug => $info) {
                if (!is_array($info)) {
                    continue;
                }
                $name = isset($info['page_name']) ? $info['page_name'] : '';
                $primary_keyword = isset($info['primary_keyword']) ? $info['primary_keyword'] : '';
                if (strcasecmp($name, $title) === 0 || strcasecmp($primary_keyword, $title) === 0) {
                    $link = isset($info['url']) ? $info['url'] : $slug;
                    break;
                }
            }
        }

        if (empty($link)) {
            $link = '/' . sanitize_title($title) . '/';
        }

        $pattern = '/\b(' . preg_quote($title, '/') . ')\b/iu';
        $replacedText = preg_replace($pattern, '<a href="' . esc_url($link) . '">$1</a>', $escapedText, 1);
        return $replacedText;
    }

    private static function render_service_block($title, $paragraphs)
    {
        $html = '<h3>' . esc_html($title) . '</h3>';
        if (!empty($paragraphs)) {
            $html .= '<p>' . implode(' ', $paragraphs) . '</p>';
        }
        return $html;
    }

    /**
     * Replaces node text values.
     */
    private static function replace_node_text_values(&$node, $replaceMap, $richTextMap)
    {
        if (isset($node['data']['properties']['content']['content']['text']) && is_string($node['data']['properties']['content']['content']['text'])) {
            $text = $node['data']['properties']['content']['content']['text'];
            
            $exact_replaced = false;
            foreach ($replaceMap as $key => $value) {
                if ($text === $key) {
                    $text = $value;
                    $exact_replaced = true;
                    break;
                }
            }
            if (!$exact_replaced) {
                foreach ($richTextMap as $key => $value) {
                    if ($text === '<p>' . $key . '</p>' || $text === $key) {
                        $text = $value;
                        $exact_replaced = true;
                        break;
                    }
                }
            }
            
            // If not exactly matched, do partial replacements for composite strings
            if (!$exact_replaced) {
                foreach ($richTextMap as $key => $value) {
                    if (is_string($value) && strpos($text, '<p>' . $key . '</p>') !== false) {
                        $text = self::json_safe_string_replace('<p>' . $key . '</p>', $value, $text);
                    }
                }
                foreach ($replaceMap as $key => $value) {
                    if (is_string($value) && strpos($text, $key) !== false) {
                        $text = self::json_safe_string_replace($key, $value, $text);
                    }
                }
            }
            
            $node['data']['properties']['content']['content']['text'] = $text;
        }

        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $index => $child) {
                self::replace_node_text_values($node['children'][$index], $replaceMap, $richTextMap);
            }
        }
    }

    /**
     * Check if a node matches repeater prototype keys.
     */
    private static function node_is_item_container($node, $titleKey, $textKey, $friendlyName = null)
    {
        if (!isset($node['children']) || !is_array($node['children']) || empty($node['children'])) {
            return false;
        }
        if (!self::node_contains_text($node, $titleKey) || !self::node_contains_text($node, $textKey)) {
            return false;
        }
        if ($friendlyName !== null && self::node_friendly_name($node) !== $friendlyName) {
            return false;
        }
        return true;
    }

    private static function node_contains_text($node, $text)
    {
        if (isset($node['data']['properties']['content']['content']['text']) && is_string($node['data']['properties']['content']['content']['text'])) {
            $current = $node['data']['properties']['content']['content']['text'];
            if ($current === $text || $current === '<p>' . $text . '</p>') {
                return true;
            }
        }
        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $child) {
                if (self::node_contains_text($child, $text)) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function node_friendly_name($node)
    {
        if (isset($node['data']['properties']['meta']['friendlyName']) && is_string($node['data']['properties']['meta']['friendlyName'])) {
            return $node['data']['properties']['meta']['friendlyName'];
        }
        return null;
    }

    private static function replace_item_nodes(&$node, $matchFn, $items, $applyFn, &$nextId)
    {
        if (!isset($node['children']) || !is_array($node['children'])) {
            return false;
        }

        foreach ($node['children'] as $index => $child) {
            if (self::replace_item_nodes($node['children'][$index], $matchFn, $items, $applyFn, $nextId)) {
                return true;
            }
        }

        foreach ($node['children'] as $index => $child) {
            if ($matchFn($child)) {
                $parentId = $node['id'];
                $newChildren = array();
                foreach ($items as $item) {
                    $clone = self::clone_node_with_new_ids($child, $nextId, $parentId);
                    $applyFn($clone, $item);
                    $newChildren[] = $clone;
                }
                array_splice($node['children'], $index, 1, $newChildren);
                return true;
            }
        }
        return false;
    }

    private static function clone_node_with_new_ids($node, &$nextId, $parentId)
    {
        $node['id'] = $nextId++;
        $node['_parentId'] = $parentId;
        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $index => $child) {
                $node['children'][$index] = self::clone_node_with_new_ids($child, $nextId, $node['id']);
            }
        }
        return $node;
    }

    /**
     * FAQs replacement.
     */
    private static function replace_faq_node(&$node, $faqItems)
    {
        if (isset($node['data']['type']) && $node['data']['type'] === 'EssentialElements\\FrequentlyAskedQuestions') {
            $questions = array();
            foreach ($faqItems as $item) {
                $raw_answer = isset($item['answer']) ? $item['answer'] : '';
                $paragraphs = self::split_paragraphs($raw_answer);
                $html_answer = self::paragraphs_to_html($paragraphs);
                $questions[] = array(
                    'question' => isset($item['question']) ? $item['question'] : '',
                    'answer' => $html_answer,
                    'button' => null
                );
            }
            $node['data']['properties']['content']['settings']['questions'] = $questions;
            $node['data']['properties']['content']['settings']['items'] = $questions;
            return true;
        }
        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $index => $child) {
                if (self::replace_faq_node($node['children'][$index], $faqItems)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Recursively replaces specific tree strings JSON-safely.
     */
    private static function replace_tree_strings(&$node, $replaceMap, $richTextMap)
    {
        if (isset($node['data']['properties']['content']['content']['text']) && is_string($node['data']['properties']['content']['content']['text'])) {
            $text = $node['data']['properties']['content']['content']['text'];

            // JSON-safe search & replace
            foreach ($richTextMap as $key => $val) {
                if (is_string($val) && strpos($text, '<p>' . $key . '</p>') !== false) {
                    $text = self::json_safe_string_replace('<p>' . $key . '</p>', $val, $text);
                }
            }
            foreach ($replaceMap as $key => $val) {
                if (is_string($val) && strpos($text, $key) !== false) {
                    $text = self::json_safe_string_replace($key, $val, $text);
                }
            }
            $node['data']['properties']['content']['content']['text'] = $text;
        }

        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $index => $child) {
                self::replace_tree_strings($node['children'][$index], $replaceMap, $richTextMap);
            }
        }
    }

    /**
     * JSON-safe search/replace in strings.
     */
    private static function json_safe_string_replace($search, $replace, $subject)
    {
        $escaped_search = json_encode($search, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $escaped_replace = json_encode($replace, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        // Trim outer quotes
        $search_trimmed = substr($escaped_search, 1, -1);
        $replace_trimmed = substr($escaped_replace, 1, -1);

        $escaped_subject = json_encode($subject, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $subject_trimmed = substr($escaped_subject, 1, -1);

        $replaced_trimmed = str_replace($search_trimmed, $replace_trimmed, $subject_trimmed);
        
        $decoded = json_decode('"' . $replaced_trimmed . '"');
        return $decoded !== null ? $decoded : str_replace($search, $replace, $subject);
    }

    /**
     * Replace telephone options recursively.
     */
    private static function replace_phone_values(&$node, $phone)
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (strlen($digits) === 11 && substr($digits, 0, 1) === '1') {
            $digits = substr($digits, 1);
        }
        if (strlen($digits) === 10) {
            $normalizedText = substr($digits, 0, 3) . '-' . substr($digits, 3, 3) . '-' . substr($digits, 6, 4);
        } else {
            $normalizedText = $phone;
        }

        if (isset($node['data']['properties']['content']['content']['text']) && is_string($node['data']['properties']['content']['content']['text'])) {
            $text = $node['data']['properties']['content']['content']['text'];
            if (strpos($text, 'phoneNumber') !== false) {
                $text = str_replace('phoneNumber', $normalizedText, $text);
            }
            if (strpos($text, '000-000-0000') !== false) {
                $text = str_replace('000-000-0000', $normalizedText, $text);
            }
            if (strpos($text, '000 000 0000') !== false) {
                $text = str_replace('000 000 0000', $normalizedText, $text);
            }
            $node['data']['properties']['content']['content']['text'] = $text;
        }

        if (isset($node['data']['properties']['content']['content']['link']['url'])) {
            $url = $node['data']['properties']['content']['content']['link']['url'];
            if (is_string($url)) {
                if (strpos($url, 'phoneNumberLink') !== false) {
                    $node['data']['properties']['content']['content']['link']['url'] = 'tel:+1' . $digits;
                } elseif (strpos($url, 'tel:+10000000000') !== false) {
                    $node['data']['properties']['content']['content']['link']['url'] = 'tel:+1' . $digits;
                }
            }
        }

        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $index => $child) {
                self::replace_phone_values($node['children'][$index], $phone);
            }
        }
    }

    private static function replace_php_code_placeholders(&$node, $map)
    {
        if (isset($node['data']['properties']['content']['content']['php_code']) && is_string($node['data']['properties']['content']['content']['php_code'])) {
            $code = $node['data']['properties']['content']['content']['php_code'];
            foreach ($map as $k => $v) {
                if ($v !== '') {
                    $code = str_replace($k, $v, $code);
                }
            }
            $node['data']['properties']['content']['content']['php_code'] = $code;
        }
        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $index => $child) {
                self::replace_php_code_placeholders($node['children'][$index], $map);
            }
        }
    }

    private static function replace_locations_placeholders(&$node, $group1Html, $group2Html, $mainGroupHtml = '', &$counter = null)
    {
        if ($counter === null) {
            $counter = 0;
        }
        if (isset($node['data']['properties']['content']['content']['text']) && is_string($node['data']['properties']['content']['content']['text'])) {
            $text = $node['data']['properties']['content']['content']['text'];
            
            $replaced = false;
            if (stripos($text, 'LocationsGroup1') !== false) {
                $text = str_ireplace(array('<p>LocationsGroup1</p>', 'LocationsGroup1'), $group1Html, $text);
                $node['data']['properties']['content']['content']['text'] = $text;
                $replaced = true;
            }
            if (stripos($text, 'LocationsGroup2') !== false) {
                $text = str_ireplace(array('<p>LocationsGroup2</p>', 'LocationsGroup2'), $group2Html, $text);
                $node['data']['properties']['content']['content']['text'] = $text;
                $replaced = true;
            }
            
            if (!$replaced && ($text === '<span>location</span>' || $text === "<span>location</span>\n")) {
                if ($counter === 0) {
                    $node['data']['properties']['content']['content']['text'] = $group1Html !== '' ? $group1Html : $text;
                    $counter++;
                } elseif ($counter === 1) {
                    $node['data']['properties']['content']['content']['text'] = $group2Html !== '' ? $group2Html : $text;
                    $counter++;
                } elseif ($counter === 2) {
                    $node['data']['properties']['content']['content']['text'] = $mainGroupHtml !== '' ? $mainGroupHtml : $text;
                    $counter++;
                }
            }
        }
        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $index => $child) {
                self::replace_locations_placeholders($node['children'][$index], $group1Html, $group2Html, $mainGroupHtml, $counter);
            }
        }
    }

    public static function replace_home_cta_background(&$node, $mediaUrl, $type = 'image')
    {
        if (isset($node['data']['properties']['meta']['friendlyName'])) {
            $friendlyName = $node['data']['properties']['meta']['friendlyName'];
            if ($friendlyName === 'Section 8: CTA' || $friendlyName === 'CTA Section') {
                if (isset($node['data']['properties']['design']['background'])) {
                    $background =& $node['data']['properties']['design']['background'];
                    if ($type === 'video') {
                        $background['type'] = 'video';
                        $background['video'] = array(
                            'type' => 'video',
                            'url'  => $mediaUrl,
                            'mime' => self::guess_video_mime($mediaUrl)
                        );
                        $background['video_settings'] = array(
                            'no_loop' => 0,
                            'play_on_mobile' => 1
                        );
                        unset($background['image']);
                    } else {
                        $background['type'] = 'image';
                        $background['image'] = array(
                            'breakpoint_base' => self::build_bd_image_object($mediaUrl)
                        );
                        // Default background-image display settings for every CTA
                        // section: cover / no-repeat / centered, fixed (parallax)
                        // except on Tablet Portrait (≤1023px) where it scrolls.
                        $background['image_settings'] = array(
                            'size'       => array('breakpoint_base' => 'cover'),
                            'repeat'     => array('breakpoint_base' => 'no-repeat'),
                            'position'   => array('breakpoint_base' => 'center center'),
                            'attachment' => array(
                                'breakpoint_base'            => 'fixed',
                                'breakpoint_tablet_portrait' => 'scroll',
                            ),
                        );
                        unset($background['video']);
                        unset($background['video_settings']);
                    }
                    unset($background);
                }
            }
        }

        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $index => $child) {
                self::replace_home_cta_background($node['children'][$index], $mediaUrl, $type);
            }
        }
    }

    /**
     * Build the full Breakdance background-image value object for a media URL.
     *
     * Breakdance's editor only recognises an image when the object carries the
     * attachment id, mime, size map and srcset (a bare {url, type} shows as the
     * default empty background). We resolve the WP attachment from the URL and
     * reconstruct that shape; if WP media APIs are unavailable (e.g. CLI tests)
     * or the URL isn't in the media library, we fall back to a minimal object.
     *
     * @param string $mediaUrl Media library URL.
     * @return array Breakdance image object (the value of image.breakpoint_base).
     */
    private static function build_bd_image_object($mediaUrl)
    {
        $minimal = array('url' => $mediaUrl, 'type' => 'image');

        if (!function_exists('attachment_url_to_postid')) {
            return $minimal;
        }
        $id = attachment_url_to_postid($mediaUrl);
        if (!$id) {
            return $minimal;
        }

        $full = function_exists('wp_get_attachment_image_src') ? wp_get_attachment_image_src($id, 'full') : false;
        $file = function_exists('get_attached_file') ? get_attached_file($id) : '';
        $alt = function_exists('get_post_meta') ? (string) get_post_meta($id, '_wp_attachment_image_alt', true) : '';
        $mime = function_exists('get_post_mime_type') ? (string) get_post_mime_type($id) : 'image/jpeg';
        $srcset = function_exists('wp_get_attachment_image_srcset') ? (string) wp_get_attachment_image_srcset($id, 'full') : '';

        $sizes = array();
        $size_names = array('thumbnail', 'medium', 'large', 'medium_large', '1536x1536', '2048x2048', 'full');
        foreach ($size_names as $sn) {
            $src = function_exists('wp_get_attachment_image_src') ? wp_get_attachment_image_src($id, $sn) : false;
            if (is_array($src) && !empty($src[0])) {
                $sizes[$sn] = array(
                    'height' => (int) $src[2],
                    'width' => (int) $src[1],
                    'url' => $src[0],
                    'orientation' => ((int) $src[1] >= (int) $src[2]) ? 'landscape' : 'portrait',
                );
            }
        }

        return array(
            'id' => (int) $id,
            'filename' => $file ? basename($file) : basename((string) parse_url($mediaUrl, PHP_URL_PATH)),
            'url' => (is_array($full) && !empty($full[0])) ? $full[0] : $mediaUrl,
            'alt' => $alt,
            'caption' => '',
            'mime' => $mime !== '' ? $mime : 'image/jpeg',
            'type' => 'image',
            'sizes' => $sizes,
            'attributes' => array(
                'srcset' => $srcset,
                'sizes' => '',
            ),
        );
    }

    /**
     * Guess a video MIME type from a media URL's file extension, matching the
     * `type` attribute Breakdance's background-video <source> tag expects.
     */
    private static function guess_video_mime($url)
    {
        $path = parse_url($url, PHP_URL_PATH);
        $ext = strtolower(pathinfo((string) $path, PATHINFO_EXTENSION));
        switch ($ext) {
            case 'webm':
                return 'video/webm';
            case 'ogv':
            case 'ogg':
                return 'video/ogg';
            case 'mov':
                return 'video/quicktime';
            case 'm4v':
                return 'video/x-m4v';
            default:
                return 'video/mp4';
        }
    }

    /**
     * Replace the first section whose friendlyName matches $regex with a
     * re-id'd clone of a shared section node (build-time single source of
     * truth). Returns true if a section was replaced.
     *
     * @param array  $node     Tree node (by reference).
     * @param string $regex    friendlyName matcher, e.g. '/why\s*choose/i'.
     * @param array  $shared   Shared section node to inject.
     * @param int    $next_id  Running unique-id counter (by reference).
     */
    public static function inject_shared_section(&$node, $regex, $shared, &$next_id)
    {
        if (!isset($node['children']) || !is_array($node['children'])) {
            return false;
        }
        foreach ($node['children'] as $i => $child) {
            $fn = isset($child['data']['properties']['meta']['friendlyName'])
                ? $child['data']['properties']['meta']['friendlyName'] : '';
            if ($fn !== '' && preg_match($regex, $fn)) {
                $clone = $shared;
                self::reassign_ids($clone, $next_id);
                $node['children'][$i] = $clone;
                return true;
            }
            if (self::inject_shared_section($node['children'][$i], $regex, $shared, $next_id)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Remove every node whose meta.friendlyName matches $regex (and its whole
     * subtree) from the tree. Used to make the shared Why Choose CTA button
     * home-only: the shared section always carries it, and this strips it on
     * non-home page types. _parentId values are fixed later by update_parent_ids().
     *
     * @param array  $node  Tree node (by reference).
     * @param string $regex friendlyName pattern to remove.
     */
    public static function remove_nodes_by_friendly_name(&$node, $regex)
    {
        if (!isset($node['children']) || !is_array($node['children'])) {
            return;
        }
        $kept = array();
        foreach ($node['children'] as $child) {
            $fn = isset($child['data']['properties']['meta']['friendlyName'])
                ? $child['data']['properties']['meta']['friendlyName'] : '';
            if ($fn !== '' && preg_match($regex, $fn)) {
                continue; // drop this node and its subtree
            }
            self::remove_nodes_by_friendly_name($child, $regex);
            $kept[] = $child;
        }
        $node['children'] = array_values($kept);
    }

    /**
     * Recursively assign fresh unique ids to a node subtree so an injected
     * shared section can't collide with existing node ids. _parentId values are
     * fixed afterwards by update_parent_ids().
     */
    private static function reassign_ids(&$node, &$next_id)
    {
        $node['id'] = $next_id++;
        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $i => $child) {
                self::reassign_ids($node['children'][$i], $next_id);
            }
        }
    }

    /**
     * Replace the icon of every Icon element inside a "Why Choose" section
     * (matched by friendly name, e.g. "Why Choose Section" / "Section 7: Why
     * Choose Us"). Only the icon content is swapped; design/styling is kept.
     *
     * @param array $node    Tree node (by reference).
     * @param array $icon    {slug, name, svgCode, iconSetSlug}.
     * @param bool  $inside  Whether we're already inside a Why Choose section.
     */
    public static function replace_why_choose_icon(&$node, $icon, $bg = '', $color = '', $inside = false)
    {
        if (isset($node['data']['properties']['meta']['friendlyName'])) {
            if (preg_match('/why\s*choose/i', (string) $node['data']['properties']['meta']['friendlyName'])) {
                $inside = true;
            }
        }

        if (
            $inside
            && isset($node['data']['type'])
            && $node['data']['type'] === 'EssentialElements\\Icon'
        ) {
            if (is_array($icon) && !empty($icon['svgCode']) && isset($node['data']['properties']['content']['content']['icon'])) {
                $node['data']['properties']['content']['content']['icon'] = array(
                    'slug' => isset($icon['slug']) ? $icon['slug'] : '',
                    'name' => isset($icon['name']) ? $icon['name'] : (isset($icon['slug']) ? $icon['slug'] : ''),
                    'svgCode' => $icon['svgCode'],
                    'iconSetSlug' => isset($icon['iconSetSlug']) ? $icon['iconSetSlug'] : '',
                );
            }
            if ($bg !== '' || $color !== '') {
                if (!isset($node['data']['properties']['design']['icon']) || !is_array($node['data']['properties']['design']['icon'])) {
                    $node['data']['properties']['design']['icon'] = array();
                }
                if ($bg !== '') {
                    $node['data']['properties']['design']['icon']['background'] = $bg;
                }
                if ($color !== '') {
                    $node['data']['properties']['design']['icon']['color'] = $color;
                }
            }
        }

        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $index => $child) {
                self::replace_why_choose_icon($node['children'][$index], $icon, $bg, $color, $inside);
            }
        }
    }

    /**
     * Point every Breakdance Sitemap element at a specific nav-menu id.
     */
    public static function set_sitemap_menu(&$node, $menuId)
    {
        if (isset($node['data']['type']) && $node['data']['type'] === 'SitemapElements\\Sitemap') {
            if (!isset($node['data']['properties']['content']['content']) || !is_array($node['data']['properties']['content']['content'])) {
                $node['data']['properties']['content']['content'] = array();
            }
            $node['data']['properties']['content']['content']['menu'] = (string) $menuId;
        }
        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $index => $child) {
                self::set_sitemap_menu($node['children'][$index], $menuId);
            }
        }
    }

    public static function replace_button_text(&$node, $buttonText)
    {
        if (isset($node['data']['type']) && $node['data']['type'] === 'EssentialElements\\Button') {
            if (isset($node['data']['properties']['content']['content']['text']) && is_string($node['data']['properties']['content']['content']['text'])) {
                $node['data']['properties']['content']['content']['text'] = $buttonText;
            }
        }
        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $index => $child) {
                self::replace_button_text($node['children'][$index], $buttonText);
            }
        }
    }

    private static function replace_generic_link_values(&$node, $linkMap)
    {
        if (isset($node['data']['properties']['content']['content']['link']['url'])) {
            $url = $node['data']['properties']['content']['content']['link']['url'];
            if (is_string($url) && isset($linkMap[$url])) {
                $node['data']['properties']['content']['content']['link']['url'] = $linkMap[$url];
            }
        }
        if (isset($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $index => $child) {
                self::replace_generic_link_values($node['children'][$index], $linkMap);
            }
        }
    }
}
