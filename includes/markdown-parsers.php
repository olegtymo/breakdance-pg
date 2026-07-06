<?php
/**
 * Markdown parsers
 *
 * Markdown / TSV page parsers and their section helpers.
 *
 * Part of the Breakdance PG plugin; loaded by md-breakdance-builder.php.
 */
if (!defined('ABSPATH')) {
    exit;
}


/**
 * Parse a Homepage markdown document using pure positional / structural logic.
 *
 * Sections are detected by their ORDER in the document (split on separator lines
 * that consist of only dashes, optionally preceded by "### ").
 * No section-heading keywords are used so that any client wording is accepted.
 *
 * Expected section order (0-indexed after metadata):
 *   [1] Hero / Welcome
 *   [2] Reviews
 *   [3] Services  (H3 sub-items)
 *   [4] Locations
 *   [5] General SEO
 *   [6] Why Choose  (bullet items)
 *   [7] FAQs  (H3 Q&A pairs)
 *   [8] CTA  (may start with ### **CTA Section:** technical marker)
 *   [9+] URL block (ignored)
 */
function mdbb_parse_home_markdown($text, $pageType, $pageName, $primaryKeyword, $titleTag, $metaDescription, $h1)
{
    // 1. Normalize line endings
    $content = str_replace(array("\r\n", "\r"), "\n", $text);

    // 2. Split into sections by separator lines.
    //    A separator is a line consisting only of 3+ dashes, optionally prefixed
    //    by "### " (e.g. "---" or "### ---").  Lines with content besides dashes
    //    (like "### **CTA Section \----**") are NOT treated as separators.
    $padded   = "\n" . $content . "\n";
    $sections = preg_split('/\n[ \t]*(?:###[ \t]+)?-{3,}[ \t]*\n/', $padded);
    $sections = array_map('trim', $sections);
    $sections = array_values(array_filter($sections, function ($s) { return $s !== ''; }));

    // ── 0. Metadata ─────────────────────────────────────────────────────────────
    $metadata_sec = isset($sections[0]) ? $sections[0] : '';
    if (empty($primaryKeyword) && preg_match('/^\*\*Primary Keyword:\*\*\s*(.+)$/mi', $metadata_sec, $m)) {
        $primaryKeyword = trim($m[1]);
    }
    if (empty($titleTag) && preg_match('/^\*\*Title Tag:\*\*\s*(.+)$/mi', $metadata_sec, $m)) {
        $titleTag = trim($m[1]);
    }
    if (empty($metaDescription) && preg_match('/^\*\*Meta Description:\*\*\s*(.+)$/mi', $metadata_sec, $m)) {
        $metaDescription = trim($m[1]);
    }

    // Helper: strip a leading technical ### **Xxx Section:** / ### **Xxx Section \----** line
    $strip_tech_marker = function ($sec) {
        return trim(preg_replace('/^[ \t]*###[ \t]+\*\*[^*\n]+\*\*:?[ \t]*\n+/m', '', $sec));
    };

    // ── 1. Hero / Welcome ───────────────────────────────────────────────────────
    $hero_sec   = $strip_tech_marker(isset($sections[1]) ? $sections[1] : '');
    $heroTitle  = '';
    $heroText   = '';
    $welcomeTitle = $h1;
    $welcomeText  = '';

    if ($hero_sec !== '') {
        $h2f = preg_match('/^##\s+(.+)$/m', $hero_sec, $h2m, PREG_OFFSET_CAPTURE);
        $h1f = preg_match('/^#\s+(.+)$/m',  $hero_sec, $h1m, PREG_OFFSET_CAPTURE);

        if ($h2f) {
            $heroTitle = trim(str_replace('*', '', $h2m[1][0]));
            $h2_end    = $h2m[0][1] + strlen($h2m[0][0]);
        }
        if ($h1f) {
            $welcomeTitle = trim($h1m[1][0]);
            $h1_pos = $h1m[0][1];
            $h1_end = $h1_pos + strlen($h1m[0][0]);
            $welcomeText  = trim(substr($hero_sec, $h1_end));
            if ($h2f) {
                $heroText = trim(substr($hero_sec, $h2_end, $h1_pos - $h2_end));
            }
        } elseif ($h2f) {
            $heroText = trim(substr($hero_sec, $h2_end));
        }
    }

    // ── 2. Reviews ──────────────────────────────────────────────────────────────
    $reviews_sec  = isset($sections[2]) ? $sections[2] : '';
    $reviewsTitle = '';
    $reviewsText  = '';
    if ($reviews_sec !== '') {
        if (preg_match('/^##\s+(.+)$/m', $reviews_sec, $m, PREG_OFFSET_CAPTURE)) {
            $reviewsTitle = trim(str_replace('*', '', $m[1][0]));
            $reviewsText  = trim(substr($reviews_sec, $m[0][1] + strlen($m[0][0])));
        } else {
            $reviewsText = $reviews_sec;
        }
    }

    // ── 3. Services ─────────────────────────────────────────────────────────────
    $services_sec      = isset($sections[3]) ? $sections[3] : '';
    $serviceboxesTitle = '';
    $serviceItems      = array();
    if ($services_sec !== '') {
        if (preg_match('/^##\s+(.+)$/m', $services_sec, $m)) {
            $serviceboxesTitle = trim(str_replace('*', '', $m[1]));
        }
        foreach (mdbb_parse_h3_section_items($services_sec) as $item) {
            $serviceItems[] = array(
                'serviceitemTitle' => $item['title'],
                'serviceitemText'  => $item['text'],
                'serviceitemLink'  => '#',
                'title'            => $item['title'],
                'text'             => $item['text'],
            );
        }
    }

    // ── 4. Locations ────────────────────────────────────────────────────────────
    $locations_sec = isset($sections[4]) ? $sections[4] : '';
    $locationsTitle = '';
    $locationsText  = '';
    if ($locations_sec !== '') {
        if (preg_match('/^##\s+(.+)$/m', $locations_sec, $m, PREG_OFFSET_CAPTURE)) {
            $locationsTitle = trim(str_replace('*', '', $m[1][0]));
            $after_h2 = substr($locations_sec, $m[0][1] + strlen($m[0][0]));
            // Keep only non-bullet prose for locations_body
            $prose = array();
            foreach (explode("\n", $after_h2) as $l) {
                $lt = trim($l);
                if ($lt !== '' && !preg_match('/^[ \t]*[\*\-\+][ \t]/', $l)) {
                    $prose[] = $lt;
                }
            }
            $locationsText = implode(' ', $prose);
        }
    }

    // ── 5. General SEO ──────────────────────────────────────────────────────────
    $general_seo_sec  = isset($sections[5]) ? $sections[5] : '';
    $generalSeoHeading = '';
    $generalSeoBody   = '';
    $generalseoText   = '';
    if ($general_seo_sec !== '') {
        if (preg_match('/^##\s+(.+)$/m', $general_seo_sec, $m, PREG_OFFSET_CAPTURE)) {
            $generalSeoHeading = trim(str_replace('*', '', $m[1][0]));
            $generalSeoBody    = trim(substr($general_seo_sec, $m[0][1] + strlen($m[0][0])));
        } else {
            $generalSeoBody = $general_seo_sec;
        }
        $heading_html = $generalSeoHeading !== '' ? '<h2>' . htmlspecialchars($generalSeoHeading, ENT_QUOTES, 'UTF-8') . '</h2>' : '';
        $body_html    = '';
        foreach (mdbb_split_paragraphs($generalSeoBody) as $p) {
            $body_html .= '<p>' . htmlspecialchars($p, ENT_QUOTES, 'UTF-8') . '</p>';
        }
        $generalseoText = $heading_html . $body_html;
    }

    // ── 6. Why Choose ───────────────────────────────────────────────────────────
    $why_choose_sec = isset($sections[6]) ? $sections[6] : '';
    $whychooseTitle = '';
    $whychooseText  = '';
    $whychooseItems = array();
    if ($why_choose_sec !== '') {
        if (preg_match('/^##\s+(.+)$/m', $why_choose_sec, $m)) {
            $whychooseTitle = trim(str_replace('*', '', $m[1]));
        }
        // Collect prose lines (before bullets) and bullet items
        $wc_lines       = explode("\n", $why_choose_sec);
        $wc_prose       = array();
        $wc_in_bullets  = false;
        foreach ($wc_lines as $l) {
            $lt = trim($l);
            if ($lt === '' || preg_match('/^##\s+/', $l)) {
                if (!$wc_in_bullets) $wc_prose[] = '';
                continue;
            }
            if (preg_match('/^[ \t]*[\*\-][ \t]+(.+)$/', $l, $bm)) {
                $wc_in_bullets = true;
                $item_content  = trim($bm[1]);
                if (preg_match('/^\*\*([^*:]+)\*\*[:\-]?[ \t]*(.*)$/', $item_content, $im)) {
                    $item_title = trim($im[1]);
                    $item_text  = trim($im[2]);
                } else {
                    $item_title = '';
                    $item_text  = $item_content;
                }
                $whychooseItems[] = array(
                    'whychooseItemTitle' => $item_title,
                    'whychooseItemText'  => $item_text,
                    'title'              => $item_title,
                    'text'               => $item_text,
                );
            } elseif (!$wc_in_bullets) {
                $wc_prose[] = $lt;
            }
        }
        // Remove leading ## heading line from prose
        $wc_prose_filtered = array();
        foreach ($wc_prose as $pl) {
            if (preg_match('/^##\s+/', $pl)) continue;
            $wc_prose_filtered[] = $pl;
        }
        $whychooseText = trim(implode("\n", $wc_prose_filtered));
    }

    // ── 7. FAQs ─────────────────────────────────────────────────────────────────
    $faqs_sec = isset($sections[7]) ? $sections[7] : '';
    $faqTitle = '';
    $faqText  = '';
    $faqItems = array();
    if ($faqs_sec !== '') {
        if (preg_match('/^##\s+(.+)$/m', $faqs_sec, $m)) {
            $faqTitle = trim(str_replace('*', '', $m[1]));
        }
        $faqText  = mdbb_parse_faq_review($faqs_sec);
        $faqItems = mdbb_parse_faq_items($faqs_sec);
    }

    // ── 8. CTA ──────────────────────────────────────────────────────────────────
    $cta_sec  = $strip_tech_marker(isset($sections[8]) ? $sections[8] : '');
    $ctaTitle = '';
    $ctaText  = '';
    if ($cta_sec !== '') {
        if (preg_match('/^##\s+(.+)$/m', $cta_sec, $m, PREG_OFFSET_CAPTURE)) {
            $ctaTitle = trim(str_replace('*', '', $m[1][0]));
            $ctaText  = trim(substr($cta_sec, $m[0][1] + strlen($m[0][0])));
        } else {
            $ctaText = $cta_sec;
        }
    }

    // URL is always "/" for the homepage
    $urlSlug = '/';

    return array(
        'meta' => array(
            'page_name'        => 'Home',
            'page_type'        => $pageType,
            'primary_keyword'  => $primaryKeyword,
            'title_tag'        => $titleTag,
            'meta_description' => str_replace('\\!', '!', $metaDescription),
            'url_slug'         => $urlSlug,
        ),
        'content' => array(
            'heroTitle'               => $heroTitle,
            'HeroHeading'             => $heroTitle,
            'heroText'                => $heroText,
            'HeroBody'                => $heroText,
            'welcomeTitle'            => $welcomeTitle,
            'WelcomeHeading'          => $welcomeTitle,
            'welcomeText'             => $welcomeText,
            'WelcomeBody'             => $welcomeText,
            'reviewsTitle'            => $reviewsTitle,
            'ReviewsHeading'          => $reviewsTitle,
            'reviewsText'             => $reviewsText,
            'ReviewsBody'             => $reviewsText,
            'serviceboxesTitle'       => $serviceboxesTitle,
            'ServicesSectionHeading'  => $serviceboxesTitle,
            'serviceItems'            => $serviceItems,
            'Services'                => array_map(function ($i) {
                return array(
                    'ServiceHeading' => isset($i['serviceitemTitle']) ? $i['serviceitemTitle'] : '',
                    'serviceLink'    => isset($i['serviceitemLink'])  ? $i['serviceitemLink']  : '',
                    'ServiceBody'    => isset($i['serviceitemText'])  ? $i['serviceitemText']  : '',
                );
            }, $serviceItems),
            'locationsTitle'          => $locationsTitle,
            'LocationsHeading'        => $locationsTitle,
            'locationsText'           => $locationsText,
            'LocationsBody'           => $locationsText,
            'generalseoText'          => $generalseoText,
            'GeneralSeoHeading'       => $generalSeoHeading,
            'GeneralSeoBody'          => $generalSeoBody,
            'whychooseTitle'          => $whychooseTitle,
            'WhyChooseSectionHeading' => $whychooseTitle,
            'whychooseText'           => $whychooseText,
            'WhyChooseBody'           => $whychooseText,
            'whychooseItems'          => $whychooseItems,
            'WhyChooseItems'          => array_map(function ($i) {
                return array(
                    'WhyChooseItemHeading' => isset($i['whychooseItemTitle']) ? $i['whychooseItemTitle'] : (isset($i['title']) ? $i['title'] : ''),
                    'WhyChooseItemBody'    => isset($i['whychooseItemText'])  ? $i['whychooseItemText']  : (isset($i['text'])  ? $i['text']  : ''),
                );
            }, $whychooseItems),
            'faqTitle'                => $faqTitle,
            'FAQHeading'              => $faqTitle,
            'faqText'                 => $faqText,
            'FAQBody'                 => $faqText,
            'faqItems'                => array_map(function ($i) {
                return array('question' => $i['question'], 'answer' => $i['answer']);
            }, $faqItems),
            'FAQs'                    => array_map(function ($i) {
                return array('question' => $i['question'], 'answer' => $i['answer']);
            }, $faqItems),
            'ctaTitle'                => $ctaTitle,
            'CTAHeading'              => $ctaTitle,
            'ctaText'                 => $ctaText,
            'CTABody'                 => $ctaText,
        ),
    );
}


function mdbb_parse_ordered_markdown($content, $filename = '')
{
    $text = str_replace(array("\r\n", "\r"), "\n", $content);
    $lines = explode("\n", $text);

    $metaDescription = '';
    $primaryKeyword = '';
    $titleTag = '';
    $urlSlug = '';

    $content_lines = array();
    $metadata_done = false;

    foreach ($lines as $line) {
        $trimmed = trim($line);
        // Detect H1 to transition out of metadata
        if (preg_match('/^#\s+/', $trimmed)) {
            $metadata_done = true;
        }

        if (!$metadata_done) {
            $clean_line = trim($trimmed, '| ');
            if ($clean_line === '' || $clean_line === '---' || strcasecmp($clean_line, 'seo metadata') === 0) {
                continue;
            }

            $parts = array();
            $is_table_row = (strpos($trimmed, '|') === 0 || (strlen($trimmed) > 0 && $trimmed[strlen($trimmed) - 1] === '|'));
            if ($is_table_row) {
                $parts = array_values(array_filter(array_map('trim', explode('|', $trimmed)), function($p) { return $p !== ''; }));
            } else {
                if (preg_match('/^\*\*([^*:]+)\*\*:\s*(.*)$/', $clean_line, $m)) {
                    $parts = array($m[1], $m[2]);
                } elseif (preg_match('/^\*\*([^*:]+):\s*\*\*\s*(.*)$/', $clean_line, $m)) {
                    $parts = array($m[1], $m[2]);
                } elseif (preg_match('/^([^:]+):\s*(.*)$/', $clean_line, $m)) {
                    $parts = array($m[1], $m[2]);
                }
            }

            if (count($parts) >= 2) {
                $key = strtolower(trim(str_replace(array('*', ':'), '', $parts[0])));
                $val = trim(str_replace('*', '', $parts[1]));
                if (strpos($key, 'title tag') !== false || strpos($key, 'seo title') !== false) {
                    $titleTag = $val;
                } elseif (strpos($key, 'meta description') !== false || strpos($key, 'seo meta') !== false) {
                    $metaDescription = $val;
                } elseif (strpos($key, 'primary keyword') !== false) {
                    $primaryKeyword = $val;
                } elseif (strpos($key, 'url slug') !== false || strpos($key, 'slug') !== false) {
                    $urlSlug = trim($val, '/');
                }
            }
        } else {
            $content_lines[] = $line;
        }
    }

    if (empty($primaryKeyword) && $filename) {
        $basename = pathinfo($filename, PATHINFO_FILENAME);
        $parts = explode('_', $basename);
        if (count($parts) > 1) {
            $primaryKeyword = strtolower(trim($parts[1]));
        } else {
            $primaryKeyword = strtolower(trim($basename));
        }
    }
    if (empty($primaryKeyword) && !empty($urlSlug)) {
        $primaryKeyword = strtolower(trim(str_replace('-', ' ', $urlSlug)));
    }

    $body = implode("\n", $content_lines);

    // Find all H1, H2, and H3 headings
    $pattern = '/^(#{1,3})\s+(.+)$/m';
    preg_match_all($pattern, $body, $matches, PREG_OFFSET_CAPTURE);

    $headings = array();
    if (!empty($matches[0])) {
        for ($i = 0; $i < count($matches[0]); $i++) {
            $headings[] = array(
                'level' => strlen($matches[1][$i][0]),
                'text' => trim(str_replace('*', '', $matches[2][$i][0])),
                'offset' => $matches[0][$i][1],
                'length' => strlen($matches[0][$i][0])
            );
        }
    }

    // Split text between headings
    for ($i = 0; $i < count($headings); $i++) {
        $start = $headings[$i]['offset'] + $headings[$i]['length'];
        $end = ($i + 1 < count($headings)) ? $headings[$i + 1]['offset'] : strlen($body);
        $headings[$i]['content'] = trim(substr($body, $start, $end - $start));
    }

    $h1 = '';
    $intro_text = '';
    $h2s = array();
    $current_h2 = null;

    foreach ($headings as $h) {
        if ($h['level'] === 1) {
            $h1 = $h['text'];
            $intro_text = $h['content'];
        } elseif ($h['level'] === 2) {
            if ($current_h2 !== null) {
                $h2s[] = $current_h2;
            }
            $current_h2 = array(
                'title' => $h['text'],
                'intro' => $h['content'],
                'items' => array()
            );
        } elseif ($h['level'] === 3) {
            if ($current_h2 !== null) {
                $current_h2['items'][] = array(
                    'title' => $h['text'],
                    'text' => $h['content']
                );
            }
        }
    }
    if ($current_h2 !== null) {
        $h2s[] = $current_h2;
    }

    if (empty($h1)) {
        if ($filename) {
            $h1 = pathinfo($filename, PATHINFO_FILENAME);
            $h1 = ucwords(str_replace(array('-', '_'), ' ', $h1));
        } else {
            $h1 = $titleTag ?: 'Untitled Page';
        }
    }

    $pageName = $h1;

    $solutionH2 = isset($h2s[0]) ? $h2s[0] : null;
    $benefitsH2 = isset($h2s[1]) ? $h2s[1] : null;
    $whychooseH2 = isset($h2s[2]) ? $h2s[2] : null;
    $servicesH2 = isset($h2s[3]) ? $h2s[3] : null;
    $faqH2 = null;
    $ctaH2 = null;

    // Distinguish between CTA and FAQ from remaining sections (index 4 and 5)
    $remaining = array_slice($h2s, 4);
    if (count($remaining) >= 2) {
        $h5 = $remaining[0];
        $h6 = $remaining[1];
        $h5_title_lower = strtolower($h5['title']);
        $h5_is_faq = (
            strpos($h5_title_lower, 'question') !== false || 
            strpos($h5_title_lower, 'faq') !== false || 
            strpos($h5_title_lower, 'ask') !== false || 
            strpos($h5_title_lower, 'homeowner') !== false ||
            strpos($h5_title_lower, 'query') !== false ||
            strpos($h5_title_lower, 'q&a') !== false ||
            strpos($h5_title_lower, 'answer') !== false
        );
        if ($h5_is_faq) {
            $faqH2 = $h5;
            $ctaH2 = $h6;
        } else {
            $faqH2 = $h6;
            $ctaH2 = $h5;
        }
    } elseif (count($remaining) === 1) {
        $h5 = $remaining[0];
        $h5_title_lower = strtolower($h5['title']);
        $h5_is_faq = (
            strpos($h5_title_lower, 'question') !== false || 
            strpos($h5_title_lower, 'faq') !== false || 
            strpos($h5_title_lower, 'ask') !== false || 
            strpos($h5_title_lower, 'homeowner') !== false ||
            strpos($h5_title_lower, 'query') !== false ||
            strpos($h5_title_lower, 'q&a') !== false ||
            strpos($h5_title_lower, 'answer') !== false
        );
        if ($h5_is_faq) {
            $faqH2 = $h5;
        } else {
            $ctaH2 = $h5;
        }
    }

    // Safety fallbacks
    if ($solutionH2 === null && isset($h2s[0])) { $solutionH2 = $h2s[0]; }
    if ($benefitsH2 === null && isset($h2s[1])) { $benefitsH2 = $h2s[1]; }
    if ($whychooseH2 === null && isset($h2s[2])) { $whychooseH2 = $h2s[2]; }
    if ($servicesH2 === null && isset($h2s[3])) { $servicesH2 = $h2s[3]; }
    if ($faqH2 === null && isset($h2s[4])) { $faqH2 = $h2s[4]; }
    if ($ctaH2 === null && isset($h2s[5])) { $ctaH2 = $h2s[5]; }

    $solutionHeading = $solutionH2 ? $solutionH2['title'] : '';
    $solutionBody = $solutionH2 ? $solutionH2['intro'] : '';
    $solutionParagraphs = mdbb_split_paragraphs($solutionBody);

    $benefitsTitle = $benefitsH2 ? $benefitsH2['title'] : '';
    $benefitsText = $benefitsH2 ? $benefitsH2['intro'] : '';
    $benefitsItemsRaw = $benefitsH2 ? $benefitsH2['items'] : array();
    $benefitsItems = array();
    foreach ($benefitsItemsRaw as $item) {
        $benefitsItems[] = array(
            'title' => $item['title'],
            'text' => $item['text'],
            'benefitsItemTitle' => $item['title'],
            'benefitsItemText' => $item['text']
        );
    }

    $whychooseTitle = $whychooseH2 ? $whychooseH2['title'] : '';
    $whychooseText = $whychooseH2 ? $whychooseH2['intro'] : '';
    $whychooseItemsRaw = $whychooseH2 ? $whychooseH2['items'] : array();
    $whychooseItems = array();
    foreach ($whychooseItemsRaw as $item) {
        $whychooseItems[] = array(
            'title' => $item['title'],
            'text' => $item['text'],
            'whychooseItemTitle' => $item['title'],
            'whychooseItemText' => $item['text']
        );
    }

    $servicesTitle = $servicesH2 ? $servicesH2['title'] : '';
    $servicesItemsRaw = $servicesH2 ? $servicesH2['items'] : array();
    $servicesItems = array();
    foreach ($servicesItemsRaw as $item) {
        $servicesItems[] = array(
            'title' => $item['title'],
            'text' => $item['text']
        );
    }
    $servicesText = '';
    foreach ($servicesItems as $item) {
        $servicesText .= mdbb_render_service_block($item['title'], array($item['text']));
    }

    $ctaTitle = $ctaH2 ? $ctaH2['title'] : '';
    $ctaText = $ctaH2 ? $ctaH2['intro'] : '';

    $faqTitle = $faqH2 ? $faqH2['title'] : '';
    $faqText = '';
    $faqItems = array();
    if ($faqH2) {
        if (!empty($faqH2['items'])) {
            foreach ($faqH2['items'] as $item) {
                $faqItems[] = array(
                    'question' => $item['title'],
                    'answer' => $item['text']
                );
            }
            if (!empty($faqItems)) {
                $last_idx = count($faqItems) - 1;
                $last_answer = $faqItems[$last_idx]['answer'];
                if (preg_match('/(\*?FAQs?\s+Reviewed\s+By.*)/i', $last_answer, $m)) {
                    $faqText = trim(trim($m[1]), '*');
                    $faqItems[$last_idx]['answer'] = trim(str_replace($m[1], '', $last_answer));
                }
            }
        } else {
            $paragraphs = mdbb_split_paragraphs($faqH2['intro']);
            $current_question = null;
            $current_answer_parts = array();
            foreach ($paragraphs as $p) {
                $p_trimmed = trim($p);
                if (preg_match('/^(\*?FAQs?\s+Reviewed\s+By.*)/i', $p_trimmed, $m)) {
                    $faqText = trim($p_trimmed, '*');
                    continue;
                }
                
                if (preg_match('/^\*\*(.+?)\*\*$/', $p_trimmed, $m)) {
                    if ($current_question !== null) {
                        $faqItems[] = array(
                            'question' => $current_question,
                            'answer' => implode("\n\n", $current_answer_parts)
                        );
                    }
                    $current_question = $m[1];
                    $current_answer_parts = array();
                } else {
                    if ($current_question !== null) {
                        $current_answer_parts[] = $p_trimmed;
                    }
                }
            }
            if ($current_question !== null) {
                $faqItems[] = array(
                    'question' => $current_question,
                    'answer' => implode("\n\n", $current_answer_parts)
                );
            }
        }
    }

    $introParagraphs = mdbb_split_paragraphs($intro_text);
    $introTextStr = implode("\n\n", $introParagraphs);

    return array(
        'meta' => array(
            'page_name' => $pageName,
            'page_type' => 'Service Page',
            'primary_keyword' => $primaryKeyword,
            'title_tag' => $titleTag,
            'meta_description' => str_replace('\\!', '!', $metaDescription),
            'url_slug' => $urlSlug
        ),
        'content' => array(
            'page_type' => 'service',
            'PageTitle' => $h1,
            'PrimaryKeyword' => $primaryKeyword,
            'SeoTitle' => $titleTag,
            'SeoMeta' => str_replace('\\!', '!', $metaDescription),
            'PageSlug' => $urlSlug,
            'IntroSectionHeading' => $h1,
            'IntroSectionBody' => $introParagraphs,
            'SolutionSectionHeading' => $solutionHeading,
            'SolutionSectionBody' => $solutionParagraphs,
            'BenefitsSectionHeading' => $benefitsTitle,
            'BenefitsSectionBody' => $benefitsText,
            'BenefitItems' => $benefitsItems,
            'WhychooseSectionHeading' => $whychooseTitle,
            'WhychooseBody' => $whychooseText,
            'WhyChooseItems' => $whychooseItems,
            'ServicesSectionHeading' => $servicesTitle,
            'Services' => $servicesItems,
            'CTAHeading' => $ctaTitle,
            'CTABody' => $ctaText,
            'FAQHeading' => $faqTitle,
            'FAQBody' => $faqText,
            'FAQTitle' => $faqTitle,
            'FAQs' => $faqItems,
            
            // Old fields fallback
            'introTitle' => $h1,
            'introText' => $introTextStr,
            'benefitsTitle' => $benefitsTitle,
            'benefitsText' => $benefitsText,
            'benefitsItems' => $benefitsItems,
            'whychooseTitle' => $whychooseTitle,
            'whychooseText' => $whychooseText,
            'whychooseItems' => $whychooseItems,
            'servicesTitle' => $servicesTitle,
            'servicesText' => $servicesText,
            'faqTitle' => $faqTitle,
            'faqItems' => $faqItems,
            'faqText' => $faqText,
            'ctaTitle' => $ctaTitle,
            'ctaText' => $ctaText
        )
    );
}


function mdbb_parse_markdown($content, $filename = '')
{
    $text = str_replace(array("\r\n", "\r"), "\n", $content);

    // Try to parse meta info from header
    $pageType = 'Service Page';
    $pageName = '';
    
    $pageInfo = mdbb_match_line('/^\*\*(.+)\*\*\s*$/m', $text);
    if ($pageInfo) {
        $pageParts = array_map('trim', explode('|', $pageInfo));
        if (count($pageParts) >= 1) {
            $pageType = $pageParts[0];
        }
        if (count($pageParts) >= 2) {
            $pageName = $pageParts[1];
        }
    }

    $primaryKeyword = mdbb_match_line('/^\*\*Primary Keyword:\*\*\s*(.+)$/m', $text) ?: '';
    $titleTag = mdbb_match_line('/^\*\*Title Tag:\*\*\s*(.+)$/m', $text) ?: '';
    $metaDescription = mdbb_match_line('/^\*\*Meta Description:\*\*\s*(.+)$/m', $text) ?: '';

    $h1 = mdbb_match_line('/^#\s+(.+)$/m', $text);
    if (!$h1) {
        // Fallback to filename if available
        if ($filename) {
            $h1 = pathinfo($filename, PATHINFO_FILENAME);
            $h1 = str_replace(array('-', '_'), ' ', $h1);
            $h1 = ucwords($h1);
        } else {
            $h1 = 'Untitled Page';
        }
    }

    if (!$pageName) {
        $pageName = $h1;
    }

    // Dispatch to specific parsers first (Home / About Us)
    if (stripos($pageType, 'about us') !== false || stripos($pageType, 'about-us') !== false) {
        return mdbb_parse_about_markdown($text, $pageType, $pageName, $primaryKeyword, $titleTag, $metaDescription, $h1);
    }
    // Home page: match either the "**Type | Name**" marker (Home / Home Page /
    // Homepage) or the filename convention "..._ Homepage.md". The filename is the
    // most reliable signal since the marker wording varies by client.
    if (stripos($pageType, 'home') !== false || stripos($filename, 'homepage') !== false) {
        return mdbb_parse_home_markdown($text, $pageType, $pageName, $primaryKeyword, $titleTag, $metaDescription, $h1);
    }

    // Check if it has a metadata table at the top
    $has_meta_table = false;
    $first_lines = array_slice(explode("\n", $text), 0, 15);
    foreach ($first_lines as $line) {
        if (strpos(trim($line), '|') === 0 && (stripos($line, 'Title Tag') !== false || stripos($line, 'Meta Description') !== false || stripos($line, 'Primary Keyword') !== false || stripos($line, 'URL Slug') !== false)) {
            $has_meta_table = true;
            break;
        }
    }

    // Check if it has block metadata
    $has_block_meta = false;
    foreach ($first_lines as $line) {
        $line_trimmed = trim($line);
        if (stripos($line_trimmed, 'seo metadata') !== false || stripos($line_trimmed, 'title tag:') !== false) {
            $has_block_meta = true;
            break;
        }
    }

    // Check if it has standard section headers (meaning it is a Standard Service Page)
    $has_standard_sections = false;
    $check_lines = array_slice(explode("\n", $text), 0, 30);
    foreach ($check_lines as $line) {
        $line_trimmed = trim($line);
        if (strpos($line_trimmed, '###') === 0 && (
            stripos($line_trimmed, 'Intro Section') !== false || 
            stripos($line_trimmed, 'Additional Section') !== false ||
            stripos($line_trimmed, 'Why Choose Section') !== false ||
            stripos($line_trimmed, 'Services Section') !== false ||
            stripos($line_trimmed, 'FAQs Section') !== false ||
            stripos($line_trimmed, 'CTA Section') !== false ||
            stripos($line_trimmed, 'URL Structure') !== false ||
            stripos($line_trimmed, 'URL Slug') !== false
        )) {
            $has_standard_sections = true;
            break;
        }
    }

    if (($has_meta_table || $has_block_meta) && !$has_standard_sections) {
        return mdbb_parse_ordered_markdown($text, $filename);
    }

    // Standard Service Page Parsing
    $introSection = mdbb_get_section($text, 'Intro Section');
    $additionalSection = mdbb_get_section($text, 'Additional Section');
    $benefitsSection = mdbb_get_section($text, 'Key Benefits / Key Services Section');
    $whychooseSection = mdbb_get_section($text, 'Why Choose Section');
    $servicesSection = mdbb_get_section($text, 'Services Section');
    $faqSection = mdbb_get_section($text, 'FAQs Section');
    $ctaSection = mdbb_get_section($text, 'CTA Section');
    $urlSection = mdbb_get_section($text, 'URL Structure');

    $introParagraphs = $introSection ? mdbb_split_paragraphs($introSection) : array();
    $introText = implode("\n\n", $introParagraphs);
    
    $solutionHeading = '';
    $solutionParagraphs = array();
    if ($additionalSection) {
        $solutionHeading = mdbb_match_line('/^##\s+(.+)$/m', $additionalSection) ?: '';
        $solutionBody = trim(mdbb_text_after_heading($additionalSection, '##'));
        $solutionParagraphs = mdbb_split_paragraphs($solutionBody);
    }

    $benefitsTitle = '';
    $benefitsText = '';
    $benefitsItems = array();
    if ($benefitsSection) {
        $benefitsTitle = mdbb_match_line('/^##\s+(.+)$/m', $benefitsSection) ?: '';
        $benefitsText = mdbb_text_until_list($benefitsSection);
        $benefitsText = preg_replace('/^#{1,6}\s*/m', '', $benefitsText);
        $benefitsText = trim($benefitsText);
        
        $benefitsItemsParsed = mdbb_parse_bullets($benefitsSection, 'benefits');
        foreach ($benefitsItemsParsed as $item) {
            $benefitsItems[] = array(
                'title' => $item['benefitsItemTitle'],
                'text' => $item['benefitsItemText'],
                'benefitsItemTitle' => $item['benefitsItemTitle'],
                'benefitsItemText' => $item['benefitsItemText']
            );
        }
    }

    $whychooseTitle = '';
    $whychooseText = '';
    $whychooseItems = array();
    if ($whychooseSection) {
        $whychooseTitle = mdbb_match_line('/^##\s+(.+)$/m', $whychooseSection) ?: '';
        $whychooseText = mdbb_text_until_list($whychooseSection);
        
        $whychooseItemsParsed = mdbb_parse_bullets($whychooseSection, 'whychoose');
        foreach ($whychooseItemsParsed as $item) {
            $whychooseItems[] = array(
                'title' => $item['whychooseItemTitle'],
                'text' => $item['whychooseItemText'],
                'whychooseItemTitle' => $item['whychooseItemTitle'],
                'whychooseItemText' => $item['whychooseItemText']
            );
        }
    }

    $servicesTitle = '';
    $servicesSectionBody = '';
    $servicesItems = array();
    if ($servicesSection) {
        $servicesTitle = mdbb_match_line('/^##\s+(.+)$/m', $servicesSection) ?: '';
        
        $servicesLines = explode("\n", trim($servicesSection));
        $bodyLines = array();
        $startedBody = false;
        foreach ($servicesLines as $line) {
            if (preg_match('/^##\s+/', $line)) {
                $startedBody = true;
                continue;
            }
            if (preg_match('/^###\s+/', $line)) {
                break;
            }
            if ($startedBody) {
                $trimmed = trim($line);
                if ($trimmed !== '') {
                    $bodyLines[] = $trimmed;
                }
            }
        }
        $servicesSectionBody = implode(' ', $bodyLines);

        $currentTitle = null;
        $currentParagraphs = array();
        foreach ($servicesLines as $line) {
            if (preg_match('/^###\s+(.+)$/', $line, $match)) {
                if ($currentTitle !== null) {
                    $servicesItems[] = array(
                        'title' => $currentTitle,
                        'text' => trim(implode(' ', $currentParagraphs))
                    );
                }
                $currentTitle = trim($match[1]);
                $currentParagraphs = array();
                continue;
            }
            if (preg_match('/^##\s+/', $line)) {
                continue;
            }
            $trimmed = trim($line);
            if ($trimmed !== '') {
                $currentParagraphs[] = $trimmed;
            }
        }
        if ($currentTitle !== null) {
            $servicesItems[] = array(
                'title' => $currentTitle,
                'text' => trim(implode(' ', $currentParagraphs))
            );
        }
    }
    $servicesText = '';
    foreach ($servicesItems as $item) {
        $servicesText .= mdbb_render_service_block($item['title'], array($item['text']));
    }

    $faqTitle = '';
    $faqItems = array();
    $faqText = '';
    if ($faqSection) {
        $faqTitle = mdbb_match_line('/^##\s+(.+)$/m', $faqSection) ?: '';
        $faqItems = mdbb_parse_faq_items($faqSection);
        $faqText = mdbb_parse_faq_review($faqSection);
    }

    $ctaTitle = '';
    $ctaText = '';
    if ($ctaSection) {
        $ctaTitle = mdbb_match_line('/^##\s+(.+)$/m', $ctaSection) ?: '';
        $ctaText = trim(mdbb_text_after_heading($ctaSection, '##'));
    }

    $urlSlug = '';
    if ($urlSection) {
        $urlSlug = trim($urlSection);
    }
    if (!$urlSlug && $filename) {
        $urlSlug = sanitize_title(pathinfo($filename, PATHINFO_FILENAME));
    }

    return array(
        'meta' => array(
            'page_name' => $pageName,
            'page_type' => $pageType,
            'primary_keyword' => $primaryKeyword,
            'title_tag' => $titleTag,
            'meta_description' => str_replace('\\!', '!', $metaDescription),
            'url_slug' => $urlSlug
        ),
        'content' => array(
            'page_type' => 'service',
            'PageTitle' => $h1,
            'PrimaryKeyword' => $primaryKeyword,
            'SeoTitle' => $titleTag,
            'SeoMeta' => str_replace('\\!', '!', $metaDescription),
            'PageSlug' => $urlSlug,
            'IntroSectionHeading' => $h1,
            'IntroSectionBody' => $introParagraphs,
            'SolutionSectionHeading' => $solutionHeading,
            'SolutionSectionBody' => $solutionParagraphs,
            'BenefitsSectionHeading' => $benefitsTitle,
            'BenefitsSectionBody' => $benefitsText,
            'BenefitItems' => $benefitsItems,
            'WhychooseSectionHeading' => $whychooseTitle,
            'WhychooseBody' => $whychooseText,
            'WhyChooseItems' => $whychooseItems,
            'ServicesSectionHeading' => $servicesTitle,
            'Services' => $servicesItems,
            'CTAHeading' => $ctaTitle,
            'CTABody' => $ctaText,
            'FAQHeading' => $faqTitle,
            'FAQBody' => $faqText,
            'FAQTitle' => $faqTitle,
            'FAQs' => $faqItems,
            
            // Old fields fallback
            'introTitle' => $h1,
            'introText' => $introText,
            'benefitsTitle' => $benefitsTitle,
            'benefitsText' => $benefitsText,
            'benefitsItems' => $benefitsItems,
            'whychooseTitle' => $whychooseTitle,
            'whychooseText' => $whychooseText,
            'whychooseItems' => $whychooseItems,
            'servicesTitle' => $servicesTitle,
            'servicesText' => $servicesText,
            'faqTitle' => $faqTitle,
            'faqItems' => $faqItems,
            'faqText' => $faqText,
            'ctaTitle' => $ctaTitle,
            'ctaText' => $ctaText
        )
    );
}


function mdbb_match_line($pattern, $text)
{
    if (preg_match($pattern, $text, $matches)) {
        return trim($matches[1]);
    }
    return null;
}


function mdbb_get_section($text, $sectionName)
{
    $pattern = '/^(?:###\s+)?' . preg_quote($sectionName, '/') . '.*$/mi';
    if (!preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE)) {
        return null;
    }
    $start = $match[0][1] + strlen($match[0][0]);
    
    // Support boundary pattern with or without ###
    $boundaryPattern = '/^(?:###\s+)?(?:Intro|Additional|Key Benefits \/ Key Services|Why Choose|Services|FAQs|CTA|URL)\s+(?:Section|Structure).*$/mi';
    if (preg_match_all($boundaryPattern, $text, $all, PREG_OFFSET_CAPTURE)) {
        foreach ($all[0] as $item) {
            if ($item[1] > $match[0][1]) {
                return trim(substr($text, $start, $item[1] - $start));
            }
        }
    }
    return trim(substr($text, $start));
}


function mdbb_text_until_list($section)
{
    $lines = explode("\n", trim($section));
    $buffer = array();
    $started = false;
    foreach ($lines as $line) {
        if (preg_match('/^##\s+/', $line)) {
            $started = true;
            continue;
        }
        if (!$started) {
            continue;
        }
        if (preg_match('/^\*\s+\*\*/', $line)) {
            break;
        }
        if (trim($line) !== '') {
            $buffer[] = trim($line);
        }
    }
    return trim(implode("\n", $buffer));
}


function mdbb_parse_bullets($section, $prefix)
{
    $items = array();
    if (preg_match_all('/^\*\s+\*\*(.+?)\*\*:?\s*(.+)$/m', $section, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            $items[] = array(
                $prefix . 'ItemTitle' => trim($match[1]),
                $prefix . 'ItemText' => trim($match[2])
            );
        }
    }
    return $items;
}


function mdbb_parse_services_html($section)
{
    $lines = explode("\n", trim($section));
    $html = '';
    $currentTitle = null;
    $paragraphs = array();
    foreach ($lines as $line) {
        if (preg_match('/^###\s+(.+)$/', $line, $match)) {
            if ($currentTitle !== null) {
                $html .= mdbb_render_service_block($currentTitle, $paragraphs);
            }
            $currentTitle = trim($match[1]);
            $paragraphs = array();
            continue;
        }
        if (preg_match('/^##\s+/', $line)) {
            continue;
        }
        $trimmed = trim($line);
        if ($trimmed !== '') {
            $paragraphs[] = $trimmed;
        }
    }
    if ($currentTitle !== null) {
        $html .= mdbb_render_service_block($currentTitle, $paragraphs);
    }
    return $html;
}


function mdbb_render_service_block($title, $paragraphs)
{
    $cleanTitle = mdbb_normalize_text_tree($title);
    $html = '<h3>' . esc_html($cleanTitle) . '</h3>';
    if (!empty($paragraphs)) {
        $cleanText = mdbb_normalize_text_tree(implode(' ', $paragraphs));
        $escapedText = esc_html($cleanText);
        
        $url = mdbb_get_service_page_url_by_title($cleanTitle);
        $pattern = '/\b(' . preg_quote($cleanTitle, '/') . ')\b/iu';
        $replacedText = preg_replace($pattern, '<a href="' . esc_url($url) . '">$1</a>', $escapedText, 1);
        
        $html .= '<p>' . $replacedText . '</p>';
    }
    return $html;
}


/**
 * Parse an About Us markdown document using pure positional / structural logic.
 *
 * Layout after the metadata --- separator:
 *   # H1          → intro heading
 *   [text]        → intro body  (until first ## H2)
 *   ## H2[0]      → Services section  (H3 sub-items)
 *   ## H2[1]      → Why Choose section  (prose + bullet items)
 *   [CTA marker]  → optional  ### **CTA Section \---** line
 *   ## H2[2]      → CTA section
 *   ### **URL:** → URL block (ignored; slug is always "about-us")
 *
 * No heading keywords are used, so any client wording is supported.
 */
function mdbb_parse_about_markdown($text, $pageType, $pageName, $primaryKeyword, $titleTag, $metaDescription, $h1)
{
    $content = str_replace(array("\r\n", "\r"), "\n", $text);

    // ── 1. Extract metadata block (everything before the first --- separator) ───
    $metadata_block = '';
    $body = $content;
    if (preg_match('/^-{3,}[ \t]*$/m', $content, $sep, PREG_OFFSET_CAPTURE)) {
        $sep_pos = $sep[0][1];
        $sep_len = strlen($sep[0][0]);
        $metadata_block = substr($content, 0, $sep_pos);
        $body = trim(substr($content, $sep_pos + $sep_len));
    }

    // Fill metadata from block if not already provided
    if (empty($primaryKeyword) && preg_match('/^\*\*Primary Keyword:\*\*\s*(.+)$/mi', $metadata_block, $m)) {
        $primaryKeyword = trim($m[1]);
    }
    if (empty($titleTag) && preg_match('/^\*\*Title Tag:\*\*\s*(.+)$/mi', $metadata_block, $m)) {
        $titleTag = trim($m[1]);
    }
    if (empty($metaDescription) && preg_match('/^\*\*Meta Description:\*\*\s*(.+)$/mi', $metadata_block, $m)) {
        $metaDescription = trim($m[1]);
    }

    // ── 2. URL slug is always "about-us" per design spec ────────────────────────
    $urlSlug = 'about-us';

    // ── 3. Strip URL block (### **URL...** to end of body) ───────────────────────
    if (preg_match('/^###[ \t]+\*?\*?URL\b[^\n]*$/mi', $body, $url_m, PREG_OFFSET_CAPTURE)) {
        $before_url = rtrim(substr($body, 0, $url_m[0][1]));
        // Also strip any trailing separator line before the URL block
        $before_url = preg_replace('/\n[ \t]*-{3,}[ \t]*$/', '', $before_url);
        $body = trim($before_url);
    }

    // ── 4. Extract CTA block (announced by ### **CTA Section ...** marker) ──────
    $cta_heading = '';
    $cta_body    = '';
    if (preg_match('/^###[ \t]+\*?\*?CTA\s+Section[^\n]*$/mi', $body, $cta_m, PREG_OFFSET_CAPTURE)) {
        $cta_marker_pos  = $cta_m[0][1];
        $cta_raw         = trim(substr($body, $cta_marker_pos + strlen($cta_m[0][0])));
        $before_cta      = rtrim(substr($body, 0, $cta_marker_pos));
        $before_cta      = preg_replace('/\n[ \t]*-{3,}[ \t]*$/', '', $before_cta);
        $body            = trim($before_cta);
        if (preg_match('/^##\s+(.+)$/m', $cta_raw, $ch, PREG_OFFSET_CAPTURE)) {
            $cta_heading = trim(str_replace(array('*', '\\'), '', $ch[1][0]));
            $cta_body    = trim(substr($cta_raw, $ch[0][1] + strlen($ch[0][0])));
        } else {
            $cta_body = $cta_raw;
        }
    }

    // ── 5. Parse H1 intro heading ────────────────────────────────────────────────
    $intro_heading = $h1;
    $h1_end_pos    = 0;
    if (preg_match('/^#\s+(.+)$/m', $body, $h1m, PREG_OFFSET_CAPTURE)) {
        $intro_heading = trim($h1m[1][0]);
        $h1_end_pos    = $h1m[0][1] + strlen($h1m[0][0]);
    }

    // ── 6. Find all ## H2 sections in order ─────────────────────────────────────
    preg_match_all('/^##\s+(.+)$/m', $body, $h2_all, PREG_OFFSET_CAPTURE);
    $h2_sections = array();
    $body_len    = strlen($body);

    if (!empty($h2_all[0])) {
        $h2_count = count($h2_all[0]);
        for ($i = 0; $i < $h2_count; $i++) {
            $h2_start  = $h2_all[0][$i][1];
            $h2_end    = $h2_start + strlen($h2_all[0][$i][0]);
            $next_start = ($i + 1 < $h2_count) ? $h2_all[0][$i + 1][1] : $body_len;
            $h2_sections[] = array(
                'title'   => trim(str_replace('*', '', $h2_all[1][$i][0])),
                'content' => trim(substr($body, $h2_end, $next_start - $h2_end)),
            );
        }
        // Intro body: from H1 end to first H2 start
        $intro_body_str = trim(substr($body, $h1_end_pos, $h2_all[0][0][1] - $h1_end_pos));
    } else {
        $intro_body_str = trim(substr($body, $h1_end_pos));
    }
    $introParagraphs = mdbb_split_paragraphs($intro_body_str);
    $introText       = implode("\n\n", $introParagraphs);

    // ── 7. Map H2 sections by position ──────────────────────────────────────────
    //   h2_sections[0] → Services
    //   h2_sections[1] → Why Choose
    //   h2_sections[2] → CTA fallback (used when no ### CTA marker was found)

    // Services (H2[0])
    $servicesTitle = '';
    $servicesItems = array();
    $servicesText  = '';
    if (isset($h2_sections[0])) {
        $servicesTitle = $h2_sections[0]['title'];
        $raw_items     = mdbb_parse_h3_section_items($h2_sections[0]['content']);
        foreach ($raw_items as $item) {
            $servicesItems[] = array(
                'title'          => $item['title'],
                'text'           => $item['text'],
                'ServiceHeading' => $item['title'],
                'ServiceBody'    => $item['text'],
                'serviceLink'    => '#',
            );
        }
        foreach ($servicesItems as $item) {
            $servicesText .= mdbb_render_service_block($item['title'], array($item['text']));
        }
    }

    // Why Choose (H2[1])
    $whychooseTitle    = '';
    $whychooseText     = '';
    $whychooseItemsNew = array();
    if (isset($h2_sections[1])) {
        $whychooseTitle  = $h2_sections[1]['title'];
        $wc_content      = $h2_sections[1]['content'];
        // Prose: non-bullet lines
        $wc_prose = array();
        $wc_items = array();
        foreach (explode("\n", $wc_content) as $l) {
            if (preg_match('/^[ \t]*[\*\-][ \t]+(.+)$/', $l, $bm)) {
                $ic = trim($bm[1]);
                if (preg_match('/^\*\*([^*:]+)\*\*[:\-]?[ \t]*(.*)$/', $ic, $im)) {
                    $wc_items[] = array('title' => trim($im[1]), 'text' => trim($im[2]));
                } else {
                    $wc_items[] = array('title' => '', 'text' => $ic);
                }
            } else {
                $lt = trim($l);
                if ($lt !== '') $wc_prose[] = $lt;
            }
        }
        $whychooseText = trim(implode("\n", $wc_prose));
        foreach ($wc_items as $item) {
            $whychooseItemsNew[] = array(
                'WhyChooseItemHeading' => $item['title'],
                'WhyChooseItemBody'    => $item['text'],
                'title'                => $item['title'],
                'text'                 => $item['text'],
                'whychooseItemTitle'   => $item['title'],
                'whychooseItemText'    => $item['text'],
            );
        }
    }

    // CTA fallback: use H2[2] if no ### CTA Section marker was found
    if (empty($cta_heading) && isset($h2_sections[2])) {
        $cta_heading = $h2_sections[2]['title'];
        $cta_body    = $h2_sections[2]['content'];
    }

    return array(
        'meta' => array(
            'page_name'        => 'About Us',
            'page_type'        => $pageType,
            'primary_keyword'  => $primaryKeyword,
            'title_tag'        => $titleTag,
            'meta_description' => str_replace('\\!', '!', $metaDescription),
            'url_slug'         => $urlSlug,
        ),
        'content' => array(
            'page_type'               => 'about us',
            'PageTitle'               => $intro_heading,
            'PrimaryKeyword'          => $primaryKeyword,
            'SeoTitle'                => $titleTag,
            'SeoMeta'                 => str_replace('\\!', '!', $metaDescription),
            'PageSlug'                => $urlSlug,
            'IntroSectionHeading'     => $intro_heading,
            'IntroSectionBody'        => $introParagraphs,
            'ServicesSectionHeading'  => $servicesTitle,
            'Services'                => $servicesItems,
            'WhyChooseSectionHeading' => $whychooseTitle,
            'WhyChooseBody'           => $whychooseText,
            'WhyChooseItems'          => $whychooseItemsNew,
            'CTAHeading'              => $cta_heading,
            'CTABody'                 => $cta_body,
            // Backward-compat aliases
            'introTitle'    => $intro_heading,
            'introText'     => $introText,
            'servicesTitle' => $servicesTitle,
            'servicesText'  => $servicesText,
            'whychooseTitle'=> $whychooseTitle,
            'whychooseText' => $whychooseText,
            'whychooseItems'=> $whychooseItemsNew,
            'ctaTitle'      => $cta_heading,
            'ctaText'       => $cta_body,
        ),
    );
}


/**
 * Parse H3-demarcated sub-items within a section block.
 * Returns an array of ['title' => string, 'text' => string].
 * Used for Services and similar sections.
 */
function mdbb_parse_h3_section_items($section_content)
{
    $items         = array();
    $current_title = null;
    $current_lines = array();
    foreach (explode("\n", trim($section_content)) as $line) {
        if (preg_match('/^###\s+(.+)$/', $line, $m)) {
            if ($current_title !== null) {
                $items[] = array(
                    'title' => $current_title,
                    'text'  => trim(implode("\n", $current_lines)),
                );
            }
            $current_title = trim(str_replace('*', '', $m[1]));
            $current_lines = array();
        } elseif ($current_title !== null) {
            if (preg_match('/^##\s+/', $line)) continue; // skip parent H2 line
            $current_lines[] = $line;
        }
    }
    if ($current_title !== null) {
        $items[] = array(
            'title' => $current_title,
            'text'  => trim(implode("\n", $current_lines)),
        );
    }
    return $items;
}


function mdbb_parse_faq_items($section)
{
    $lines = explode("\n", trim($section));
    $items = array();
    $currentQuestion = null;
    $currentAnswer = array();
    foreach ($lines as $line) {
        if (preg_match('/^###\s+(.+)$/', $line, $match)) {
            if ($currentQuestion !== null) {
                $items[] = array(
                    'question' => $currentQuestion,
                    'answer' => implode("\n\n", $currentAnswer)
                );
            }
            $currentQuestion = trim($match[1]);
            $currentAnswer = array();
            continue;
        }
        if (preg_match('/^\*FAQs reviewed/', $line)) {
            break;
        }
        if (preg_match('/^##\s+/', $line)) {
            continue;
        }
        $trimmed = trim($line);
        if ($trimmed !== '') {
            $currentAnswer[] = $trimmed;
        }
    }
    if ($currentQuestion !== null) {
        $items[] = array(
            'question' => $currentQuestion,
            'answer' => implode("\n\n", $currentAnswer)
        );
    }
    return $items;
}


function mdbb_parse_faq_review($section)
{
    if (preg_match('/^\*(FAQs reviewed.+)\*$/m', $section, $match)) {
        return trim($match[1]);
    }
    return '';
}


function mdbb_text_after_heading($section, $headingPrefix)
{
    $lines = preg_split('/\r\n|\r|\n/', $section);
    $buffer = array();
    $started = false;
    foreach ($lines as $line) {
        if (!$started) {
            if (preg_match('/^' . preg_quote($headingPrefix, '/') . '\s+/', $line)) {
                $started = true;
            }
            continue;
        }
        if (preg_match('/^###\s+/', $line)) {
            break;
        }
        if (preg_match('/^\-\-\-\s*$/', trim($line))) {
            break;
        }
        if ($line === '') {
            $buffer[] = '';
        } else {
            $buffer[] = rtrim($line);
        }
    }
    $text = implode("\n", $buffer);
    $text = preg_replace("/\n{3,}/", "\n\n", $text);
    $text = trim($text, "\n");
    return $text;
}
