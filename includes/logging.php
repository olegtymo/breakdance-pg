<?php
/**
 * Page logging
 *
 * Writes a normalized JSON audit copy of each parsed page into the logs/ directory.
 *
 * Part of the Breakdance PG plugin; loaded by md-breakdance-builder.php.
 */
if (!defined('ABSPATH')) {
    exit;
}


function mdbb_log_parsed_markdown($originalFilename, $parsed)
{
    if (!is_array($parsed)) {
        return;
    }

    if (!function_exists('wp_mkdir_p')) {
        return;
    }

    if (!file_exists(MDBB_LOG_DIR)) {
        wp_mkdir_p(MDBB_LOG_DIR);
    }

    if (!is_dir(MDBB_LOG_DIR) || !is_writable(MDBB_LOG_DIR)) {
        return;
    }

    $slug = '';
    if (isset($parsed['meta']['page_name']) && $parsed['meta']['page_name'] !== '') {
        $slug = sanitize_title($parsed['meta']['page_name']);
    } elseif (isset($parsed['meta']['url_slug']) && $parsed['meta']['url_slug'] !== '') {
        $slug = sanitize_title(trim($parsed['meta']['url_slug'], '/'));
    }

    if ($slug === '') {
        $slug = sanitize_title($originalFilename);
    }

    if ($slug === '') {
        $slug = 'parsed-markdown';
    }

    $timestamp = gmdate('Ymd-His');
    $filename = $slug . '-' . $timestamp . '.json';
    $path = MDBB_LOG_DIR . DIRECTORY_SEPARATOR . $filename;

    // Check if it's a Service Page to use the flat JSON list format
    $pageType = isset($parsed['meta']['page_type']) ? $parsed['meta']['page_type'] : '';
    if (stripos($pageType, 'service') !== false) {
        $flat = array(
            'page_type' => 'service',
            'page_title' => isset($parsed['content']['PageTitle']) ? $parsed['content']['PageTitle'] : (isset($parsed['content']['introTitle']) ? $parsed['content']['introTitle'] : ''),
            'primary_keyword' => isset($parsed['meta']['primary_keyword']) ? $parsed['meta']['primary_keyword'] : (isset($parsed['content']['PrimaryKeyword']) ? $parsed['content']['PrimaryKeyword'] : ''),
            'seo_title' => isset($parsed['meta']['title_tag']) ? $parsed['meta']['title_tag'] : '',
            'seo_meta' => isset($parsed['meta']['meta_description']) ? $parsed['meta']['meta_description'] : '',
            'slug' => isset($parsed['meta']['url_slug']) ? $parsed['meta']['url_slug'] : '',
            'intro_section_heading' => isset($parsed['content']['IntroSectionHeading']) ? $parsed['content']['IntroSectionHeading'] : (isset($parsed['content']['introTitle']) ? $parsed['content']['introTitle'] : ''),
            'intro_section_body' => isset($parsed['content']['IntroSectionBody']) ? $parsed['content']['IntroSectionBody'] : array(),
            'solution_section_heading' => isset($parsed['content']['SolutionSectionHeading']) ? $parsed['content']['SolutionSectionHeading'] : '',
            'solution_section_body' => isset($parsed['content']['SolutionSectionBody']) ? $parsed['content']['SolutionSectionBody'] : array(),
            'benefits_section_heading' => isset($parsed['content']['BenefitsSectionHeading']) ? $parsed['content']['BenefitsSectionHeading'] : '',
            'benefits_section_body' => isset($parsed['content']['BenefitsSectionBody']) ? $parsed['content']['BenefitsSectionBody'] : '',
            'benefit_items' => array(),
            'why_choose_section_heading' => isset($parsed['content']['WhychooseSectionHeading']) ? $parsed['content']['WhychooseSectionHeading'] : '',
            'why_choose_body' => isset($parsed['content']['WhychooseBody']) ? $parsed['content']['WhychooseBody'] : '',
            'why_choose_items' => array(),
            'services_section_heading' => isset($parsed['content']['ServicesSectionHeading']) ? $parsed['content']['ServicesSectionHeading'] : '',
            'services' => array(),
            'cta_section_heading' => isset($parsed['content']['CTAHeading']) ? $parsed['content']['CTAHeading'] : '',
            'cta_section_body' => isset($parsed['content']['CTABody']) ? $parsed['content']['CTABody'] : '',
            'faq_section_heading' => isset($parsed['content']['FAQHeading']) ? $parsed['content']['FAQHeading'] : '',
            'faq_body' => isset($parsed['content']['FAQBody']) ? $parsed['content']['FAQBody'] : '',
            'faq_items' => array()
        );

        if (isset($parsed['content']['BenefitItems']) && is_array($parsed['content']['BenefitItems'])) {
            foreach ($parsed['content']['BenefitItems'] as $item) {
                $flat['benefit_items'][] = array(
                    'title' => isset($item['title']) ? $item['title'] : (isset($item['benefitsItemTitle']) ? $item['benefitsItemTitle'] : (isset($item['BenefitItemHeading']) ? $item['BenefitItemHeading'] : '')),
                    'text' => isset($item['text']) ? $item['text'] : (isset($item['benefitsItemText']) ? $item['benefitsItemText'] : (isset($item['BenefitItemBody']) ? $item['BenefitItemBody'] : ''))
                );
            }
        }
        if (isset($parsed['content']['WhyChooseItems']) && is_array($parsed['content']['WhyChooseItems'])) {
            foreach ($parsed['content']['WhyChooseItems'] as $item) {
                $flat['why_choose_items'][] = array(
                    'title' => isset($item['title']) ? $item['title'] : (isset($item['whychooseItemTitle']) ? $item['whychooseItemTitle'] : (isset($item['WhyChooseItemHeading']) ? $item['WhyChooseItemHeading'] : '')),
                    'text' => isset($item['text']) ? $item['text'] : (isset($item['whychooseItemText']) ? $item['whychooseItemText'] : (isset($item['WhyChooseItemBody']) ? $item['WhyChooseItemBody'] : ''))
                );
            }
        }
        if (isset($parsed['content']['Services']) && is_array($parsed['content']['Services'])) {
            foreach ($parsed['content']['Services'] as $item) {
                $flat['services'][] = array(
                    'title' => isset($item['title']) ? $item['title'] : (isset($item['ServiceHeading']) ? $item['ServiceHeading'] : (isset($item['serviceitemTitle']) ? $item['serviceitemTitle'] : '')),
                    'text' => isset($item['text']) ? $item['text'] : (isset($item['ServiceBody']) ? $item['ServiceBody'] : (isset($item['serviceitemText']) ? $item['serviceitemText'] : ''))
                );
            }
        }
        if (isset($parsed['content']['FAQs']) && is_array($parsed['content']['FAQs'])) {
            foreach ($parsed['content']['FAQs'] as $item) {
                $flat['faq_items'][] = array(
                    'question' => isset($item['question']) ? $item['question'] : '',
                    'answer' => isset($item['answer']) ? $item['answer'] : ''
                );
            }
        }

        $logData = array($flat);
    } elseif (stripos($pageType, 'home') !== false) {
        $flat = array(
            'page_type' => 'home',
            'page_title' => isset($parsed['meta']['page_name']) ? $parsed['meta']['page_name'] : '',
            'primary_keyword' => isset($parsed['meta']['primary_keyword']) ? $parsed['meta']['primary_keyword'] : '',
            'seo_title' => isset($parsed['meta']['title_tag']) ? $parsed['meta']['title_tag'] : '',
            'seo_meta' => isset($parsed['meta']['meta_description']) ? $parsed['meta']['meta_description'] : '',
            'slug' => '/',
            'hero_heading' => isset($parsed['content']['heroTitle']) ? $parsed['content']['heroTitle'] : (isset($parsed['content']['HeroHeading']) ? $parsed['content']['HeroHeading'] : ''),
            'hero_body' => isset($parsed['content']['heroText']) ? $parsed['content']['heroText'] : (isset($parsed['content']['HeroBody']) ? $parsed['content']['HeroBody'] : ''),
            'welcome_heading' => isset($parsed['content']['welcomeTitle']) ? $parsed['content']['welcomeTitle'] : (isset($parsed['content']['WelcomeHeading']) ? $parsed['content']['WelcomeHeading'] : ''),
            'welcome_body' => isset($parsed['content']['welcomeText']) ? $parsed['content']['welcomeText'] : (isset($parsed['content']['WelcomeBody']) ? $parsed['content']['WelcomeBody'] : ''),
            'reviews_heading' => isset($parsed['content']['reviewsTitle']) ? $parsed['content']['reviewsTitle'] : (isset($parsed['content']['ReviewsHeading']) ? $parsed['content']['ReviewsHeading'] : ''),
            'reviews_body' => isset($parsed['content']['reviewsText']) ? $parsed['content']['reviewsText'] : (isset($parsed['content']['ReviewsBody']) ? $parsed['content']['ReviewsBody'] : ''),
            'services_section_heading' => isset($parsed['content']['serviceboxesTitle']) ? $parsed['content']['serviceboxesTitle'] : (isset($parsed['content']['ServicesSectionHeading']) ? $parsed['content']['ServicesSectionHeading'] : ''),
            'services' => array(),
            'locations_heading' => isset($parsed['content']['locationsTitle']) ? $parsed['content']['locationsTitle'] : (isset($parsed['content']['LocationsHeading']) ? $parsed['content']['LocationsHeading'] : ''),
            'locations_body' => isset($parsed['content']['locationsText']) ? $parsed['content']['locationsText'] : (isset($parsed['content']['LocationsBody']) ? $parsed['content']['LocationsBody'] : ''),
            'general_seo_heading' => '',
            'general_seo_body' => '',
            'why_choose_section_heading' => isset($parsed['content']['whychooseTitle']) ? $parsed['content']['whychooseTitle'] : (isset($parsed['content']['WhyChooseSectionHeading']) ? $parsed['content']['WhyChooseSectionHeading'] : ''),
            'why_choose_body' => isset($parsed['content']['whychooseText']) ? $parsed['content']['whychooseText'] : (isset($parsed['content']['WhyChooseBody']) ? $parsed['content']['WhyChooseBody'] : ''),
            'why_choose_items' => array(),
            'faq_section_heading' => isset($parsed['content']['faqTitle']) ? $parsed['content']['faqTitle'] : (isset($parsed['content']['FAQHeading']) ? $parsed['content']['FAQHeading'] : ''),
            'faq_body' => isset($parsed['content']['faqText']) ? $parsed['content']['faqText'] : (isset($parsed['content']['FAQBody']) ? $parsed['content']['FAQBody'] : ''),
            'faq_items' => array(),
            'cta_section_heading' => isset($parsed['content']['ctaTitle']) ? $parsed['content']['ctaTitle'] : (isset($parsed['content']['CTAHeading']) ? $parsed['content']['CTAHeading'] : ''),
            'cta_section_body' => isset($parsed['content']['ctaText']) ? $parsed['content']['ctaText'] : (isset($parsed['content']['CTABody']) ? $parsed['content']['CTABody'] : '')
        );

        if (isset($parsed['content']['GeneralSeoHeading'])) {
            $flat['general_seo_heading'] = $parsed['content']['GeneralSeoHeading'];
        }
        if (isset($parsed['content']['GeneralSeoBody'])) {
            $flat['general_seo_body'] = $parsed['content']['GeneralSeoBody'];
        }
        if (empty($flat['general_seo_body']) && isset($parsed['content']['generalseoText'])) {
            $seoHtml = $parsed['content']['generalseoText'];
            if (preg_match('/<h2>(.*?)<\/h2>/i', $seoHtml, $m)) {
                $flat['general_seo_heading'] = html_entity_decode(strip_tags($m[1]));
            }
            $bodyHtml = preg_replace('/<h2>.*?<\/h2>/i', '', $seoHtml);
            $paragraphs = array();
            if (preg_match_all('/<p>(.*?)<\/p>/i', $bodyHtml, $pm)) {
                foreach ($pm[1] as $p) {
                    $paragraphs[] = html_entity_decode(strip_tags($p));
                }
                $flat['general_seo_body'] = implode("\n\n", $paragraphs);
            } else {
                $flat['general_seo_body'] = html_entity_decode(strip_tags($bodyHtml));
            }
        }

        $servicesSrc = array();
        if (isset($parsed['content']['Services']) && is_array($parsed['content']['Services'])) {
            $servicesSrc = $parsed['content']['Services'];
        } elseif (isset($parsed['content']['serviceItems']) && is_array($parsed['content']['serviceItems'])) {
            $servicesSrc = $parsed['content']['serviceItems'];
        }
        foreach ($servicesSrc as $item) {
            $flat['services'][] = array(
                'service_heading' => isset($item['ServiceHeading']) ? $item['ServiceHeading'] : (isset($item['serviceitemTitle']) ? $item['serviceitemTitle'] : (isset($item['title']) ? $item['title'] : '')),
                'service_link' => isset($item['serviceLink']) ? $item['serviceLink'] : (isset($item['serviceitemLink']) ? $item['serviceitemLink'] : ''),
                'service_body' => isset($item['ServiceBody']) ? $item['ServiceBody'] : (isset($item['serviceitemText']) ? $item['serviceitemText'] : (isset($item['text']) ? $item['text'] : ''))
            );
        }

        $whychooseSrc = array();
        if (isset($parsed['content']['WhyChooseItems']) && is_array($parsed['content']['WhyChooseItems'])) {
            $whychooseSrc = $parsed['content']['WhyChooseItems'];
        } elseif (isset($parsed['content']['whychooseItems']) && is_array($parsed['content']['whychooseItems'])) {
            $whychooseSrc = $parsed['content']['whychooseItems'];
        }
        foreach ($whychooseSrc as $item) {
            $flat['why_choose_items'][] = array(
                'why_choose_item_heading' => isset($item['WhyChooseItemHeading']) ? $item['WhyChooseItemHeading'] : (isset($item['whychooseItemTitle']) ? $item['whychooseItemTitle'] : (isset($item['title']) ? $item['title'] : '')),
                'why_choose_item_body' => isset($item['WhyChooseItemBody']) ? $item['WhyChooseItemBody'] : (isset($item['whychooseItemText']) ? $item['whychooseItemText'] : (isset($item['text']) ? $item['text'] : ''))
            );
        }

        $faqSrc = array();
        if (isset($parsed['content']['FAQs']) && is_array($parsed['content']['FAQs'])) {
            $faqSrc = $parsed['content']['FAQs'];
        } elseif (isset($parsed['content']['faqItems']) && is_array($parsed['content']['faqItems'])) {
            $faqSrc = $parsed['content']['faqItems'];
        }
        foreach ($faqSrc as $item) {
            $flat['faq_items'][] = array(
                'question' => isset($item['question']) ? $item['question'] : '',
                'answer' => isset($item['answer']) ? $item['answer'] : ''
            );
        }

        $logData = array($flat);
    } elseif (stripos($pageType, 'supporting') !== false) {
        $flat = array(
            'page_type' => 'supporting-page',
            'page_title' => isset($parsed['content']['PageTitle']) ? $parsed['content']['PageTitle'] : '',
            'primary_keyword' => isset($parsed['meta']['primary_keyword']) ? $parsed['meta']['primary_keyword'] : '',
            'seo_title' => isset($parsed['meta']['title_tag']) ? $parsed['meta']['title_tag'] : '',
            'seo_meta' => isset($parsed['meta']['meta_description']) ? $parsed['meta']['meta_description'] : '',
            'slug' => isset($parsed['meta']['url_slug']) ? $parsed['meta']['url_slug'] : '',
            'intro_section_heading' => isset($parsed['content']['IntroSectionHeading']) ? $parsed['content']['IntroSectionHeading'] : '',
            'intro_section_body' => isset($parsed['content']['IntroSectionBody']) ? $parsed['content']['IntroSectionBody'] : array(),
            'solution_section_heading' => isset($parsed['content']['SolutionSectionHeading']) ? $parsed['content']['SolutionSectionHeading'] : '',
            'solution_section_body' => isset($parsed['content']['SolutionSectionBody']) ? $parsed['content']['SolutionSectionBody'] : array(),
            'benefits_section_heading' => isset($parsed['content']['BenefitsSectionHeading']) ? $parsed['content']['BenefitsSectionHeading'] : '',
            'benefits_section_body' => isset($parsed['content']['BenefitsSectionBody']) ? $parsed['content']['BenefitsSectionBody'] : '',
            'benefit_items' => array(),
            'why_choose_section_heading' => isset($parsed['content']['WhychooseSectionHeading']) ? $parsed['content']['WhychooseSectionHeading'] : '',
            'why_choose_body' => isset($parsed['content']['WhychooseBody']) ? $parsed['content']['WhychooseBody'] : '',
            'why_choose_items' => array(),
            'services_section_heading' => isset($parsed['content']['ServicesSectionHeading']) ? $parsed['content']['ServicesSectionHeading'] : '',
            'services_section_body' => isset($parsed['content']['ServicesSectionBody']) ? $parsed['content']['ServicesSectionBody'] : '',
            'services' => array(),
            'cta_section_heading' => isset($parsed['content']['CTAHeading']) ? $parsed['content']['CTAHeading'] : '',
            'cta_section_body' => isset($parsed['content']['CTABody']) ? $parsed['content']['CTABody'] : '',
            'faq_section_heading' => isset($parsed['content']['FAQHeading']) ? $parsed['content']['FAQHeading'] : '',
            'faq_body' => isset($parsed['content']['FAQBody']) ? $parsed['content']['FAQBody'] : '',
            'faq_items' => array()
        );

        if (isset($parsed['content']['BenefitItems']) && is_array($parsed['content']['BenefitItems'])) {
            foreach ($parsed['content']['BenefitItems'] as $item) {
                $flat['benefit_items'][] = array(
                    'title' => isset($item['title']) ? $item['title'] : '',
                    'text' => isset($item['text']) ? $item['text'] : ''
                );
            }
        }
        if (isset($parsed['content']['WhyChooseItems']) && is_array($parsed['content']['WhyChooseItems'])) {
            foreach ($parsed['content']['WhyChooseItems'] as $item) {
                $flat['why_choose_items'][] = array(
                    'title' => isset($item['title']) ? $item['title'] : '',
                    'text' => isset($item['text']) ? $item['text'] : ''
                );
            }
        }
        if (isset($parsed['content']['Services']) && is_array($parsed['content']['Services'])) {
            foreach ($parsed['content']['Services'] as $item) {
                $flat['services'][] = array(
                    'title' => isset($item['title']) ? $item['title'] : '',
                    'text' => isset($item['text']) ? $item['text'] : ''
                );
            }
        }
        if (isset($parsed['content']['FAQs']) && is_array($parsed['content']['FAQs'])) {
            foreach ($parsed['content']['FAQs'] as $item) {
                $flat['faq_items'][] = array(
                    'question' => isset($item['question']) ? $item['question'] : '',
                    'answer' => isset($item['answer']) ? $item['answer'] : ''
                );
            }
        }

        $logData = array($flat);
    } elseif (stripos($pageType, 'about') !== false) {
        $flat = array(
            'page_type' => 'about-us',
            'page_title' => isset($parsed['content']['PageTitle']) ? $parsed['content']['PageTitle'] : (isset($parsed['content']['introTitle']) ? $parsed['content']['introTitle'] : ''),
            'primary_keyword' => isset($parsed['meta']['primary_keyword']) ? $parsed['meta']['primary_keyword'] : (isset($parsed['content']['PrimaryKeyword']) ? $parsed['content']['PrimaryKeyword'] : ''),
            'seo_title' => isset($parsed['meta']['title_tag']) ? $parsed['meta']['title_tag'] : '',
            'seo_meta' => isset($parsed['meta']['meta_description']) ? $parsed['meta']['meta_description'] : '',
            'slug' => isset($parsed['meta']['url_slug']) ? trim($parsed['meta']['url_slug'], '/') : 'about-us',
            'intro_section_heading' => isset($parsed['content']['IntroSectionHeading']) ? $parsed['content']['IntroSectionHeading'] : (isset($parsed['content']['introTitle']) ? $parsed['content']['introTitle'] : ''),
            'intro_section_body' => isset($parsed['content']['IntroSectionBody']) ? $parsed['content']['IntroSectionBody'] : array(),
            'services_section_heading' => isset($parsed['content']['ServicesSectionHeading']) ? $parsed['content']['ServicesSectionHeading'] : (isset($parsed['content']['servicesTitle']) ? $parsed['content']['servicesTitle'] : ''),
            'services' => array(),
            'why_choose_section_heading' => isset($parsed['content']['WhyChooseSectionHeading']) ? $parsed['content']['WhyChooseSectionHeading'] : (isset($parsed['content']['whychooseTitle']) ? $parsed['content']['whychooseTitle'] : ''),
            'why_choose_body' => isset($parsed['content']['WhyChooseBody']) ? $parsed['content']['WhyChooseBody'] : (isset($parsed['content']['whychooseText']) ? $parsed['content']['whychooseText'] : ''),
            'why_choose_items' => array(),
            'cta_section_heading' => isset($parsed['content']['CTAHeading']) ? $parsed['content']['CTAHeading'] : (isset($parsed['content']['ctaTitle']) ? $parsed['content']['ctaTitle'] : ''),
            'cta_section_body' => isset($parsed['content']['CTABody']) ? $parsed['content']['CTABody'] : (isset($parsed['content']['ctaText']) ? $parsed['content']['ctaText'] : '')
        );

        if (empty($flat['intro_section_body']) && isset($parsed['content']['introText'])) {
            $flat['intro_section_body'] = mdbb_split_paragraphs($parsed['content']['introText']);
        }

        if (isset($parsed['content']['Services']) && is_array($parsed['content']['Services'])) {
            foreach ($parsed['content']['Services'] as $item) {
                $flat['services'][] = array(
                    'title' => isset($item['title']) ? $item['title'] : (isset($item['ServiceHeading']) ? $item['ServiceHeading'] : (isset($item['serviceitemTitle']) ? $item['serviceitemTitle'] : '')),
                    'text' => isset($item['text']) ? $item['text'] : (isset($item['ServiceBody']) ? $item['ServiceBody'] : (isset($item['serviceitemText']) ? $item['serviceitemText'] : ''))
                );
            }
        } elseif (isset($parsed['content']['servicesText'])) {
            $lines = explode("\n", trim($parsed['content']['servicesText']));
            $currentTitle = null;
            $currentParagraphs = array();
            foreach ($lines as $line) {
                if (preg_match('/^<h3>(.+?)<\/h3>/i', $line, $mm)) {
                    if ($currentTitle !== null) {
                        $flat['services'][] = array(
                            'title' => $currentTitle,
                            'text' => trim(implode(' ', $currentParagraphs))
                        );
                    }
                    $currentTitle = html_entity_decode(strip_tags($mm[1]));
                    $currentParagraphs = array();
                } elseif (preg_match('/^<p>(.+?)<\/p>/i', $line, $mm)) {
                    $currentParagraphs[] = html_entity_decode(strip_tags($mm[1]));
                }
            }
            if ($currentTitle !== null) {
                $flat['services'][] = array(
                    'title' => $currentTitle,
                    'text' => trim(implode(' ', $currentParagraphs))
                );
            }
        }

        if (isset($parsed['content']['WhyChooseItems']) && is_array($parsed['content']['WhyChooseItems'])) {
            foreach ($parsed['content']['WhyChooseItems'] as $item) {
                $flat['why_choose_items'][] = array(
                    'why_choose_item_heading' => isset($item['WhyChooseItemHeading']) ? $item['WhyChooseItemHeading'] : (isset($item['whychooseItemTitle']) ? $item['whychooseItemTitle'] : (isset($item['title']) ? $item['title'] : '')),
                    'why_choose_item_body' => isset($item['WhyChooseItemBody']) ? $item['WhyChooseItemBody'] : (isset($item['whychooseItemText']) ? $item['whychooseItemText'] : (isset($item['text']) ? $item['text'] : ''))
                );
            }
        } elseif (isset($parsed['content']['whychooseItems']) && is_array($parsed['content']['whychooseItems'])) {
            foreach ($parsed['content']['whychooseItems'] as $item) {
                $flat['why_choose_items'][] = array(
                    'why_choose_item_heading' => isset($item['whychooseItemTitle']) ? $item['whychooseItemTitle'] : (isset($item['title']) ? $item['title'] : ''),
                    'why_choose_item_body' => isset($item['whychooseItemText']) ? $item['whychooseItemText'] : (isset($item['text']) ? $item['text'] : '')
                );
            }
        }

        $logData = array($flat);
    } else {
        $logData = $parsed;
    }

    $json = wp_json_encode($logData, JSON_PRETTY_PRINT);
    if ($json === false) {
        return;
    }

    file_put_contents($path, $json);
}

/**
 * Parse a log-format JSON file into the same $parsed array that mdbb_parse_markdown() returns.
 *
 * The expected format (identical to what the plugin writes into the /logs directory) is:
 * {
 *   "meta": {
 *     "page_name": "...",  "page_type": "...",  "primary_keyword": "...",
 *     "title_tag": "...",  "meta_description": "...",  "url_slug": "..."
 *   },
 *   "content": {
 *     "introTitle": "...", "introText": "...",
 *     "benefitsTitle": "...", "benefitsText": "...", "benefitsItems": [...],
 *     "whychooseTitle": "...", "whychooseText": "...", "whychooseItems": [...],
 *     "servicesTitle": "...", "servicesText": "...",
 *     "faqTitle": "...", "faqItems": [...], "faqText": "...",
 *     "ctaTitle": "...", "ctaText": "..."
 *   }
 * }
 *
 * @param string $raw       Raw JSON string from the uploaded file.
 * @param string $filename  Original filename (used for fallback slug / error messages).
 * @return array|WP_Error   Parsed data array or WP_Error on failure.
 */
function mdbb_parse_log_json( $raw, $filename = '' ) {
    $data = json_decode( $raw, true );
    if ( $data === null ) {
        return new WP_Error(
            'invalid_json',
            'Could not parse JSON: ' . json_last_error_msg()
        );
    }

    // Support new flat array schema format [ { "page_type": "service", ... } ]
    if (is_array($data) && isset($data[0]) && is_array($data[0]) && isset($data[0]['page_type']) && $data[0]['page_type'] === 'service') {
        $flat = $data[0];
        $get = function($keys) use ($flat) {
            foreach ((array)$keys as $k) {
                if (isset($flat[$k])) { return $flat[$k]; }
            }
            return '';
        };

        $page_title = $get(array('page_title', 'PageTitle'));
        $primary_keyword = $get(array('primary_keyword', 'PrimaryKeyword'));
        $seo_title = $get(array('seo_title', 'SeoTitle'));
        $seo_meta = $get(array('seo_meta', 'SeoMeta'));
        $slug = $get(array('slug', 'PageSlug'));

        $meta = array(
            'page_name' => $page_title,
            'page_type' => 'Service Page',
            'primary_keyword' => $primary_keyword,
            'title_tag' => $seo_title,
            'meta_description' => $seo_meta,
            'url_slug' => $slug
        );

        $benefitsItems = array();
        $raw_benefits = $get(array('benefit_items', 'BenefitItems'));
        if (is_array($raw_benefits)) {
            foreach ($raw_benefits as $item) {
                $title = isset($item['title']) ? $item['title'] : (isset($item['benefitsItemTitle']) ? $item['benefitsItemTitle'] : (isset($item['BenefitItemHeading']) ? $item['BenefitItemHeading'] : ''));
                $text = isset($item['text']) ? $item['text'] : (isset($item['benefitsItemText']) ? $item['benefitsItemText'] : (isset($item['BenefitItemBody']) ? $item['BenefitItemBody'] : ''));
                $benefitsItems[] = array(
                    'title' => $title,
                    'text' => $text,
                    'benefitsItemTitle' => $title,
                    'benefitsItemText' => $text
                );
            }
        }

        $whychooseItems = array();
        $raw_whychoose = $get(array('why_choose_items', 'WhyChooseItems'));
        if (is_array($raw_whychoose)) {
            foreach ($raw_whychoose as $item) {
                $title = isset($item['title']) ? $item['title'] : (isset($item['whychooseItemTitle']) ? $item['whychooseItemTitle'] : (isset($item['WhyChooseItemHeading']) ? $item['WhyChooseItemHeading'] : ''));
                $text = isset($item['text']) ? $item['text'] : (isset($item['whychooseItemText']) ? $item['whychooseItemText'] : (isset($item['WhyChooseItemBody']) ? $item['WhyChooseItemBody'] : ''));
                $whychooseItems[] = array(
                    'title' => $title,
                    'text' => $text,
                    'whychooseItemTitle' => $title,
                    'whychooseItemText' => $text
                );
            }
        }

        $servicesItems = array();
        $raw_services = $get(array('services', 'Services'));
        if (is_array($raw_services)) {
            foreach ($raw_services as $item) {
                $title = isset($item['title']) ? $item['title'] : (isset($item['ServiceHeading']) ? $item['ServiceHeading'] : (isset($item['serviceitemTitle']) ? $item['serviceitemTitle'] : ''));
                $text = isset($item['text']) ? $item['text'] : (isset($item['ServiceBody']) ? $item['ServiceBody'] : (isset($item['serviceitemText']) ? $item['serviceitemText'] : ''));
                $servicesItems[] = array(
                    'title' => $title,
                    'text' => $text
                );
            }
        }
        $servicesText = '';
        foreach ($servicesItems as $item) {
            $servicesText .= mdbb_render_service_block($item['title'], array($item['text']));
        }

        $faqItems = array();
        $raw_faqs = $get(array('faq_items', 'FAQs'));
        if (is_array($raw_faqs)) {
            foreach ($raw_faqs as $item) {
                $faqItems[] = array(
                    'question' => isset($item['question']) ? $item['question'] : '',
                    'answer' => isset($item['answer']) ? $item['answer'] : ''
                );
            }
        }

        $intro_section_body = $get(array('intro_section_body', 'IntroSectionBody'));
        $introText = is_array($intro_section_body) ? implode("\n\n", $intro_section_body) : '';
        $introParagraphs = is_array($intro_section_body) ? $intro_section_body : array();

        $solution_section_body = $get(array('solution_section_body', 'SolutionSectionBody'));
        $solutionBody = is_array($solution_section_body) ? implode("\n\n", $solution_section_body) : '';
        $solutionParagraphs = is_array($solution_section_body) ? $solution_section_body : array();

        $content = array(
            'page_type' => 'service',
            'PageTitle' => $page_title,
            'PrimaryKeyword' => $primary_keyword,
            'SeoTitle' => $seo_title,
            'SeoMeta' => $seo_meta,
            'PageSlug' => $slug,
            'IntroSectionHeading' => $get(array('intro_section_heading', 'IntroSectionHeading')),
            'IntroSectionBody' => $introParagraphs,
            'SolutionSectionHeading' => $get(array('solution_section_heading', 'SolutionSectionHeading')),
            'SolutionSectionBody' => $solutionParagraphs,
            'BenefitsSectionHeading' => $get(array('benefits_section_heading', 'BenefitsSectionHeading')),
            'BenefitsSectionBody' => $get(array('benefits_section_body', 'BenefitsSectionBody')),
            'BenefitItems' => $benefitsItems,
            'WhychooseSectionHeading' => $get(array('why_choose_section_heading', 'WhychooseSectionHeading')),
            'WhychooseBody' => $get(array('why_choose_body', 'WhychooseBody')),
            'WhyChooseItems' => $whychooseItems,
            'ServicesSectionHeading' => $get(array('services_section_heading', 'ServicesSectionHeading')),
            'Services' => $servicesItems,
            'CTAHeading' => $get(array('cta_section_heading', 'CTAHeading')),
            'CTABody' => $get(array('cta_section_body', 'CTABody')),
            'FAQHeading' => $get(array('faq_section_heading', 'FAQHeading')),
            'FAQBody' => $get(array('faq_body', 'FAQBody')),
            'FAQs' => $faqItems,
            
            // Old fields fallback
            'introTitle' => $get(array('intro_section_heading', 'IntroSectionHeading')),
            'introText' => $introText,
            'benefitsTitle' => $get(array('benefits_section_heading', 'BenefitsSectionHeading')),
            'benefitsText' => $get(array('benefits_section_body', 'BenefitsSectionBody')),
            'benefitsItems' => $benefitsItems,
            'whychooseTitle' => $get(array('why_choose_section_heading', 'WhychooseSectionHeading')),
            'whychooseText' => $get(array('why_choose_body', 'WhychooseBody')),
            'whychooseItems' => $whychooseItems,
            'servicesTitle' => $get(array('services_section_heading', 'ServicesSectionHeading')),
            'servicesText' => $servicesText,
            'faqTitle' => $get(array('faq_section_heading', 'FAQHeading')),
            'faqItems' => $faqItems,
            'faqText' => $get(array('faq_body', 'FAQBody')),
            'ctaTitle' => $get(array('cta_section_heading', 'CTAHeading')),
            'ctaText' => $get(array('cta_section_body', 'CTABody'))
        );

        return array(
            'meta' => $meta,
            'content' => $content
        );
    } elseif (is_array($data) && isset($data[0]) && is_array($data[0]) && isset($data[0]['page_type']) && $data[0]['page_type'] === 'home') {
        $flat = $data[0];
        $get = function($keys) use ($flat) {
            foreach ((array)$keys as $k) {
                if (isset($flat[$k])) { return $flat[$k]; }
            }
            return '';
        };

        $page_title = $get(array('page_title', 'PageTitle'));
        $primary_keyword = $get(array('primary_keyword', 'PrimaryKeyword'));
        $seo_title = $get(array('seo_title', 'SeoTitle'));
        $seo_meta = $get(array('seo_meta', 'SeoMeta'));
        $slug = '/';

        $meta = array(
            'page_name' => $page_title,
            'page_type' => 'home',
            'primary_keyword' => $primary_keyword,
            'title_tag' => $seo_title,
            'meta_description' => $seo_meta,
            'url_slug' => '/'
        );

        $servicesItems = array();
        $raw_services = $get(array('services', 'Services'));
        if (is_array($raw_services)) {
            foreach ($raw_services as $item) {
                $heading = isset($item['service_heading']) ? $item['service_heading'] : (isset($item['ServiceHeading']) ? $item['ServiceHeading'] : (isset($item['serviceitemTitle']) ? $item['serviceitemTitle'] : ''));
                $link = isset($item['service_link']) ? $item['service_link'] : (isset($item['serviceLink']) ? $item['serviceLink'] : (isset($item['serviceitemLink']) ? $item['serviceitemLink'] : ''));
                $body = isset($item['service_body']) ? $item['service_body'] : (isset($item['ServiceBody']) ? $item['ServiceBody'] : (isset($item['serviceitemText']) ? $item['serviceitemText'] : ''));
                $servicesItems[] = array(
                    'ServiceHeading' => $heading,
                    'serviceLink' => $link,
                    'ServiceBody' => $body,
                    // Fallbacks
                    'serviceitemTitle' => $heading,
                    'serviceitemLink' => $link,
                    'serviceitemText' => $body
                );
            }
        }

        $whychooseItems = array();
        $raw_whychoose = $get(array('why_choose_items', 'WhyChooseItems'));
        if (is_array($raw_whychoose)) {
            foreach ($raw_whychoose as $item) {
                $heading = isset($item['why_choose_item_heading']) ? $item['why_choose_item_heading'] : (isset($item['WhyChooseItemHeading']) ? $item['WhyChooseItemHeading'] : (isset($item['title']) ? $item['title'] : ''));
                $body = isset($item['why_choose_item_body']) ? $item['why_choose_item_body'] : (isset($item['WhyChooseItemBody']) ? $item['WhyChooseItemBody'] : (isset($item['text']) ? $item['text'] : ''));
                $whychooseItems[] = array(
                    'WhyChooseItemHeading' => $heading,
                    'WhyChooseItemBody' => $body,
                    // Fallbacks
                    'title' => $heading,
                    'text' => $body,
                    'whychooseItemTitle' => $heading,
                    'whychooseItemText' => $body
                );
            }
        }

        $faqItems = array();
        $raw_faqs = $get(array('faq_items', 'FAQs'));
        if (is_array($raw_faqs)) {
            foreach ($raw_faqs as $item) {
                $faqItems[] = array(
                    'question' => isset($item['question']) ? $item['question'] : '',
                    'answer' => isset($item['answer']) ? $item['answer'] : ''
                );
            }
        }

        $hero_heading = $get(array('hero_heading', 'HeroHeading'));
        $hero_body = $get(array('hero_body', 'HeroBody'));
        $welcome_heading = $get(array('welcome_heading', 'WelcomeHeading'));
        $welcome_body = $get(array('welcome_body', 'WelcomeBody'));
        $reviews_heading = $get(array('reviews_heading', 'ReviewsHeading'));
        $reviews_body = $get(array('reviews_body', 'ReviewsBody'));
        $services_section_heading = $get(array('services_section_heading', 'ServicesSectionHeading'));
        $locations_heading = $get(array('locations_heading', 'LocationsHeading'));
        $locations_body = $get(array('locations_body', 'LocationsBody'));
        $general_seo_heading = $get(array('general_seo_heading', 'GeneralSeoHeading'));
        $general_seo_body = $get(array('general_seo_body', 'GeneralSeoBody'));
        $why_choose_section_heading = $get(array('why_choose_section_heading', 'WhyChooseSectionHeading'));
        $why_choose_body = $get(array('why_choose_body', 'WhyChooseBody'));
        $faq_section_heading = $get(array('faq_section_heading', 'FAQHeading'));
        $faq_body = $get(array('faq_body', 'FAQBody'));
        $cta_section_heading = $get(array('cta_section_heading', 'CTAHeading'));
        $cta_section_body = $get(array('cta_section_body', 'CTABody'));

        $content = array(
            'page_type' => 'home',
            'PageTitle' => $page_title,
            'PrimaryKeyword' => $primary_keyword,
            'SeoTitle' => $seo_title,
            'SeoMeta' => $seo_meta,
            'PageSlug' => '/',
            
            'HeroHeading' => $hero_heading,
            'HeroBody' => $hero_body,
            'WelcomeHeading' => $welcome_heading,
            'WelcomeBody' => $welcome_body,
            'ReviewsHeading' => $reviews_heading,
            'ReviewsBody' => $reviews_body,
            
            'ServicesSectionHeading' => $services_section_heading,
            'Services' => $servicesItems,
            
            'LocationsHeading' => $locations_heading,
            'LocationsBody' => $locations_body,
            
            'GeneralSeoHeading' => $general_seo_heading,
            'GeneralSeoBody' => $general_seo_body,
            
            'WhyChooseSectionHeading' => $why_choose_section_heading,
            'WhyChooseBody' => $why_choose_body,
            'WhyChooseItems' => $whychooseItems,
            
            'FAQHeading' => $faq_section_heading,
            'FAQs' => $faqItems,
            'FAQBody' => $faq_body,
            
            'CTAHeading' => $cta_section_heading,
            'CTABody' => $cta_section_body,

            // Fallbacks to old fields
            'heroTitle' => $hero_heading,
            'heroText' => $hero_body,
            'welcomeTitle' => $welcome_heading,
            'welcomeText' => $welcome_body,
            'reviewsTitle' => $reviews_heading,
            'reviewsText' => $reviews_body,
            'serviceboxesTitle' => $services_section_heading,
            'serviceItems' => $servicesItems,
            'locationsTitle' => $locations_heading,
            'locationsText' => $locations_body,
            'whychooseTitle' => $why_choose_section_heading,
            'whychooseText' => $why_choose_body,
            'whychooseItems' => $whychooseItems,
            'faqTitle' => $faq_section_heading,
            'faqText' => $faq_body,
            'ctaTitle' => $cta_section_heading,
            'ctaText' => $cta_section_body,
        );

        $seoHeadingHtml = !empty($general_seo_heading) ? '<h2>' . htmlspecialchars($general_seo_heading, ENT_QUOTES, 'UTF-8') . '</h2>' : '';
        $seoBodyHtml = '';
        if (!empty($general_seo_body)) {
            $seoBodyHtml = mdbb_paragraphs_to_html(mdbb_split_paragraphs($general_seo_body));
        }
        $content['generalseoText'] = $seoHeadingHtml . $seoBodyHtml;

        return array(
            'meta' => $meta,
            'content' => $content
        );
    } elseif (is_array($data) && isset($data[0]) && is_array($data[0]) && isset($data[0]['page_type']) && $data[0]['page_type'] === 'about-us') {
        $flat = $data[0];
        $get = function($keys) use ($flat) {
            foreach ((array)$keys as $k) {
                if (isset($flat[$k])) { return $flat[$k]; }
            }
            return '';
        };

        $page_title = $get(array('page_title', 'PageTitle'));
        $primary_keyword = $get(array('primary_keyword', 'PrimaryKeyword'));
        $seo_title = $get(array('seo_title', 'SeoTitle'));
        $seo_meta = $get(array('seo_meta', 'SeoMeta'));
        $slug = $get(array('slug', 'PageSlug'));

        $meta = array(
            'page_name' => $page_title,
            'page_type' => 'About Us',
            'primary_keyword' => $primary_keyword,
            'title_tag' => $seo_title,
            'meta_description' => $seo_meta,
            'url_slug' => $slug
        );

        $servicesItems = array();
        $raw_services = $get(array('services', 'Services'));
        if (is_array($raw_services)) {
            foreach ($raw_services as $item) {
                $heading = isset($item['title']) ? $item['title'] : (isset($item['ServiceHeading']) ? $item['ServiceHeading'] : (isset($item['serviceitemTitle']) ? $item['serviceitemTitle'] : ''));
                $text = isset($item['text']) ? $item['text'] : (isset($item['ServiceBody']) ? $item['ServiceBody'] : (isset($item['serviceitemText']) ? $item['serviceitemText'] : ''));
                $servicesItems[] = array(
                    'title' => $heading,
                    'text' => $text,
                    'ServiceHeading' => $heading,
                    'ServiceBody' => $text,
                    'serviceLink' => '#'
                );
            }
        }
        $servicesText = '';
        foreach ($servicesItems as $item) {
            $servicesText .= mdbb_render_service_block($item['title'], array($item['text']));
        }

        $whychooseItems = array();
        $raw_whychoose = $get(array('why_choose_items', 'WhyChooseItems'));
        if (is_array($raw_whychoose)) {
            foreach ($raw_whychoose as $item) {
                $heading = isset($item['why_choose_item_heading']) ? $item['why_choose_item_heading'] : (isset($item['WhyChooseItemHeading']) ? $item['WhyChooseItemHeading'] : (isset($item['title']) ? $item['title'] : ''));
                $body = isset($item['why_choose_item_body']) ? $item['why_choose_item_body'] : (isset($item['WhyChooseItemBody']) ? $item['WhyChooseItemBody'] : (isset($item['text']) ? $item['text'] : ''));
                $whychooseItems[] = array(
                    'WhyChooseItemHeading' => $heading,
                    'WhyChooseItemBody' => $body,
                    // Fallbacks
                    'title' => $heading,
                    'text' => $body,
                    'whychooseItemTitle' => $heading,
                    'whychooseItemText' => $body
                );
            }
        }

        $intro_section_body = $get(array('intro_section_body', 'IntroSectionBody'));
        $introParagraphs = is_array($intro_section_body) ? $intro_section_body : array();
        $introText = implode("\n\n", $introParagraphs);

        $services_section_heading = $get(array('services_section_heading', 'ServicesSectionHeading'));
        $why_choose_section_heading = $get(array('why_choose_section_heading', 'WhyChooseSectionHeading'));
        $why_choose_body = $get(array('why_choose_body', 'WhyChooseBody'));
        $cta_section_heading = $get(array('cta_section_heading', 'CTAHeading'));
        $cta_section_body = $get(array('cta_section_body', 'CTABody'));

        $content = array(
            'page_type' => 'about us',
            'PageTitle' => $page_title,
            'PrimaryKeyword' => $primary_keyword,
            'SeoTitle' => $seo_title,
            'SeoMeta' => $seo_meta,
            'PageSlug' => $slug,
            'IntroSectionHeading' => $get(array('intro_section_heading', 'IntroSectionHeading')),
            'IntroSectionBody' => $introParagraphs,
            'ServicesSectionHeading' => $services_section_heading,
            'Services' => $servicesItems,
            'WhyChooseSectionHeading' => $why_choose_section_heading,
            'WhyChooseBody' => $why_choose_body,
            'WhyChooseItems' => $whychooseItems,
            'CTAHeading' => $cta_section_heading,
            'CTABody' => $cta_section_body,

            // Old fields fallback
            'introTitle' => $get(array('intro_section_heading', 'IntroSectionHeading')),
            'introText' => $introText,
            'servicesTitle' => $services_section_heading,
            'servicesText' => $servicesText,
            'whychooseTitle' => $why_choose_section_heading,
            'whychooseText' => $why_choose_body,
            'whychooseItems' => $whychooseItems,
            'ctaTitle' => $cta_section_heading,
            'ctaText' => $cta_section_body
        );

        return array(
            'meta' => $meta,
            'content' => $content
        );
    } elseif (is_array($data) && isset($data[0]) && is_array($data[0]) && isset($data[0]['page_type']) && $data[0]['page_type'] === 'supporting-page') {
        $flat = $data[0];
        $get = function($keys) use ($flat) {
            foreach ((array)$keys as $k) {
                if (isset($flat[$k])) { return $flat[$k]; }
            }
            return '';
        };

        $page_title = $get(array('page_title', 'PageTitle'));
        $primary_keyword = $get(array('primary_keyword', 'PrimaryKeyword'));
        $seo_title = $get(array('seo_title', 'SeoTitle'));
        $seo_meta = $get(array('seo_meta', 'SeoMeta'));
        $slug = $get(array('slug', 'PageSlug'));

        $meta = array(
            'page_name' => $page_title,
            'page_type' => 'supporting-page',
            'primary_keyword' => $primary_keyword,
            'title_tag' => $seo_title,
            'meta_description' => $seo_meta,
            'url_slug' => $slug
        );

        $benefitsItems = array();
        $raw_benefits = $get(array('benefit_items', 'BenefitItems'));
        if (is_array($raw_benefits)) {
            foreach ($raw_benefits as $item) {
                $benefitsItems[] = array(
                    'title' => isset($item['title']) ? $item['title'] : '',
                    'text' => isset($item['text']) ? $item['text'] : '',
                    'benefitsItemTitle' => isset($item['title']) ? $item['title'] : '',
                    'benefitsItemText' => isset($item['text']) ? $item['text'] : ''
                );
            }
        }

        $whychooseItems = array();
        $raw_whychoose = $get(array('why_choose_items', 'WhyChooseItems'));
        if (is_array($raw_whychoose)) {
            foreach ($raw_whychoose as $item) {
                $whychooseItems[] = array(
                    'title' => isset($item['title']) ? $item['title'] : '',
                    'text' => isset($item['text']) ? $item['text'] : '',
                    'whychooseItemTitle' => isset($item['title']) ? $item['title'] : '',
                    'whychooseItemText' => isset($item['text']) ? $item['text'] : ''
                );
            }
        }

        $servicesItems = array();
        $raw_services = $get(array('services', 'Services'));
        if (is_array($raw_services)) {
            foreach ($raw_services as $item) {
                $servicesItems[] = array(
                    'title' => isset($item['title']) ? $item['title'] : '',
                    'text' => isset($item['text']) ? $item['text'] : ''
                );
            }
        }
        $servicesText = '';
        foreach ($servicesItems as $item) {
            $servicesText .= mdbb_render_service_block($item['title'], array($item['text']));
        }

        $faqItems = array();
        $raw_faqs = $get(array('faq_items', 'FAQs'));
        if (is_array($raw_faqs)) {
            foreach ($raw_faqs as $item) {
                $faqItems[] = array(
                    'question' => isset($item['question']) ? $item['question'] : '',
                    'answer' => isset($item['answer']) ? $item['answer'] : ''
                );
            }
        }

        $intro_section_body = $get(array('intro_section_body', 'IntroSectionBody'));
        $introParagraphs = is_array($intro_section_body) ? $intro_section_body : array();
        $introText = implode("\n\n", $introParagraphs);

        $solution_section_body = $get(array('solution_section_body', 'SolutionSectionBody'));
        $solutionParagraphs = is_array($solution_section_body) ? $solution_section_body : array();

        $benefits_section_heading = $get(array('benefits_section_heading', 'BenefitsSectionHeading'));
        $benefits_section_body = $get(array('benefits_section_body', 'BenefitsSectionBody'));
        $why_choose_section_heading = $get(array('why_choose_section_heading', 'WhychooseSectionHeading'));
        $why_choose_body = $get(array('why_choose_body', 'WhychooseBody'));
        $services_section_heading = $get(array('services_section_heading', 'ServicesSectionHeading'));
        $services_section_body = $get(array('services_section_body', 'ServicesSectionBody'));
        $cta_section_heading = $get(array('cta_section_heading', 'CTAHeading'));
        $cta_section_body = $get(array('cta_section_body', 'CTABody'));
        $faq_section_heading = $get(array('faq_section_heading', 'FAQHeading'));
        $faq_body = $get(array('faq_body', 'FAQBody', 'faq_section_body'));

        $content = array(
            'page_type' => 'supporting-page',
            'PageTitle' => $page_title,
            'PrimaryKeyword' => $primary_keyword,
            'SeoTitle' => $seo_title,
            'SeoMeta' => $seo_meta,
            'PageSlug' => $slug,
            'IntroSectionHeading' => $get(array('intro_section_heading', 'IntroSectionHeading')),
            'IntroSectionBody' => $introParagraphs,
            'SolutionSectionHeading' => $get(array('solution_section_heading', 'SolutionSectionHeading')),
            'SolutionSectionBody' => $solutionParagraphs,
            'BenefitsSectionHeading' => $benefits_section_heading,
            'BenefitsSectionBody' => $benefits_section_body,
            'BenefitItems' => $benefitsItems,
            'WhychooseSectionHeading' => $why_choose_section_heading,
            'WhychooseBody' => $why_choose_body,
            'WhyChooseItems' => $whychooseItems,
            'ServicesSectionHeading' => $services_section_heading,
            'ServicesSectionBody' => $services_section_body,
            'Services' => $servicesItems,
            'CTAHeading' => $cta_section_heading,
            'CTABody' => $cta_section_body,
            'FAQHeading' => $faq_section_heading,
            'FAQBody' => $faq_body,
            'FAQs' => $faqItems,

            // Old fields fallback
            'introTitle' => $get(array('intro_section_heading', 'IntroSectionHeading')),
            'introText' => $introText,
            'benefitsTitle' => $benefits_section_heading,
            'benefitsText' => $benefits_section_body,
            'benefitsItems' => $benefitsItems,
            'whychooseTitle' => $why_choose_section_heading,
            'whychooseText' => $why_choose_body,
            'whychooseItems' => $whychooseItems,
            'servicesTitle' => $services_section_heading,
            'servicesText' => $servicesText,
            'faqTitle' => $faq_section_heading,
            'faqItems' => $faqItems,
            'faqText' => $faq_body,
            'ctaTitle' => $cta_section_heading,
            'ctaText' => $cta_section_body
        );

        return array(
            'meta' => $meta,
            'content' => $content
        );
    }

    if ( ! isset( $data['meta'] ) || ! is_array( $data['meta'] ) ) {
        return new WP_Error(
            'missing_meta',
            'JSON file is missing the required "meta" object. Make sure you are uploading a log-format file exported by this plugin.'
        );
    }
    if ( ! isset( $data['content'] ) || ! is_array( $data['content'] ) ) {
        return new WP_Error(
            'missing_content',
            'JSON file is missing the required "content" object. Make sure you are uploading a log-format file exported by this plugin.'
        );
    }

    $meta_defaults = array(
        'page_name'       => '',
        'page_type'       => 'Service Page',
        'primary_keyword' => '',
        'title_tag'       => '',
        'meta_description'=> '',
        'url_slug'        => '',
    );
    $meta = array_merge( $meta_defaults, $data['meta'] );

    if ( $meta['url_slug'] === '' && $filename !== '' ) {
        $meta['url_slug'] = sanitize_title( pathinfo( $filename, PATHINFO_FILENAME ) );
    }
    if ( $meta['page_name'] === '' ) {
        $meta['page_name'] = ucwords( str_replace( array( '-', '_' ), ' ',
            trim( $meta['url_slug'], '/' ) ) );
    }

    return array(
        'meta'    => $meta,
        'content' => $data['content'],
    );
}
