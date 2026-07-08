<?php
/**
 * Helpers
 *
 * Generic helper utilities (template loading, text/locations normalization, recursive replace).
 *
 * Part of the Breakdance PG plugin; loaded by md-breakdance-builder.php.
 */
if (!defined('ABSPATH')) {
    exit;
}


function mdbb_normalize_files_array($files)
{
    $normalized = array();
    if (!isset($files['name']) || !is_array($files['name'])) {
        return $normalized;
    }
    foreach ($files['name'] as $index => $name) {
        if (trim((string) $name) === '') {
            continue;
        }
        $normalized[] = array(
            'name' => $name,
            'type' => $files['type'][$index],
            'tmp_name' => $files['tmp_name'][$index],
            'error' => $files['error'][$index],
            'size' => $files['size'][$index]
        );
    }
    return $normalized;
}


/**
 * Load a shared section template node (single source of truth) from
 * templates/sections/<name>.json. Returns the decoded node array, or null when
 * the file is missing/invalid (callers then keep the page template's inline
 * section as a graceful fallback).
 *
 * @param string $name Section slug, e.g. 'why-choose'.
 * @return array|null
 */
function mdbb_load_section_template($name)
{
    $name = sanitize_file_name((string) $name);
    if ($name === '' || !defined('MDBB_SECTIONS_DIR')) {
        return null;
    }
    $path = MDBB_SECTIONS_DIR . '/' . $name . '.json';
    if (!file_exists($path)) {
        return null;
    }
    $raw = file_get_contents($path);
    if ($raw === false) {
        return null;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}


function mdbb_load_template($path = MDBB_SERVICE_TEMPLATE_PATH)
{
    if (!file_exists($path)) {
        return new WP_Error('missing_template', 'Template JSON not found at ' . $path);
    }
    $raw = file_get_contents($path);
    if ($raw === false) {
        return new WP_Error('template_read_error', 'Could not read template JSON.');
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return new WP_Error('template_decode_error', 'Template JSON is invalid.');
    }
    $decoded = mdbb_strip_external_image_urls($decoded);
    return $decoded;
}


function mdbb_strip_external_image_urls($value)
{
    if (!is_array($value)) {
        return $value;
    }
    foreach ($value as $key => $v) {
        if (is_string($v) && ($key === 'url' || $key === 'srcset')) {
            if (preg_match('#https?://#i', $v)) {
                $value[$key] = '';
                continue;
            }
        } elseif (is_array($v)) {
            $value[$key] = mdbb_strip_external_image_urls($v);
        }
    }
    return $value;
}


function mdbb_normalize_text_tree($value)
{
    if (is_array($value)) {
        foreach ($value as $k => $v) {
            $value[$k] = mdbb_normalize_text_tree($v);
        }
        return $value;
    }
    if (!is_string($value)) {
        return $value;
    }
    $search = array(
        "\xE2\x80\x98",
        "\xE2\x80\x99",
        "\xE2\x80\x9C",
        "\xE2\x80\x9D"
    );
    $replace = array(
        "'",
        "'",
        '"',
        '"'
    );
    return str_replace($search, $replace, $value);
}


function mdbb_paragraphs_to_html($paragraphs)
{
    if (empty($paragraphs)) {
        return '';
    }
    $htmlParts = array();
    foreach ($paragraphs as $paragraph) {
        $htmlParts[] = '<p>' . esc_html(mdbb_normalize_text($paragraph)) . '</p>';
    }
    return implode('', $htmlParts);
}


function mdbb_normalize_text($text)
{
    $map = array(
        "\xE2\x80\x99" => "'",
        "\xE2\x80\x98" => "'",
        "\xE2\x80\x9C" => '"',
        "\xE2\x80\x9D" => '"'
    );
    return strtr($text, $map);
}


function mdbb_prepare_locations_groups($raw)
{
    $lines = preg_split('/\r\n|\r|\n/', trim((string)$raw));
    $items = array();
    foreach ($lines as $line) {
        $t = trim($line);
        if ($t !== '') {
            $items[] = $t;
        }
    }
    $n = count($items);
    if ($n === 0) {
        return array('group1' => '', 'group2' => '', 'main_group' => '');
    }
    $g1 = (int)ceil($n / 2.0);
    $group1 = array_slice($items, 0, $g1);
    $group2 = array_slice($items, $g1);
    $wrap = function ($arr) {
        $parts = array();
        foreach ($arr as $it) {
            $parts[] = '<span>' . esc_html($it) . '</span>';
        }
        return implode("\n", $parts);
    };

    $all_parts = array();
    foreach ($items as $it) {
        $all_parts[] = '<span>' . esc_html($it) . '</span>';
    }
    $mainGroup = implode(' • ', $all_parts);

    return array('group1' => $wrap($group1), 'group2' => $wrap($group2), 'main_group' => $mainGroup);
}


function mdbb_split_paragraphs($text)
{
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


if (!function_exists('mdbb_recursive_replace')) {
function mdbb_recursive_replace($data, $replacements)
{
    if (is_string($data)) {
        return strtr($data, $replacements);
    }
    if (is_array($data)) {
        foreach ($data as $key => $value) {
            $data[$key] = mdbb_recursive_replace($value, $replacements);
        }
        return $data;
    }
    return $data;
}
}


function mdbb_get_valid_keys_for_warnings($page_type)
{
    $page_type = strtolower($page_type);
    if (strpos($page_type, 'home') !== false) {
        return array(
            'PageTitle', 'PrimaryKeyword', 'SeoTitle', 'SeoMeta',
            'HeroHeading', 'HeroBody', 'WelcomeHeading', 'WelcomeBody',
            'ReviewsHeading', 'ReviewsBody', 'ServicesSectionHeading',
            'LocationsHeading', 'LocationsBody', 'GeneralSeoHeading',
            'GeneralSeoBody', 'WhyChooseSectionHeading', 'WhyChooseBody',
            'WhyChooseItems', 'FAQHeading', 'FAQBody', 'FAQs', 'CTAHeading', 'CTABody'
        );
    } elseif (strpos($page_type, 'about') !== false) {
        return array(
            'PageTitle', 'PrimaryKeyword', 'SeoTitle', 'SeoMeta',
            'IntroSectionHeading', 'IntroSectionBody', 'ServicesSectionHeading', 'Services',
            'WhyChooseSectionHeading', 'WhyChooseBody', 'WhyChooseItems', 'CTAHeading', 'CTABody'
        );
    } elseif (strpos($page_type, 'supporting') !== false) {
        return array(
            'PageTitle', 'PrimaryKeyword', 'SeoTitle', 'SeoMeta',
            'IntroSectionHeading', 'IntroSectionBody', 'SolutionSectionHeading',
            'SolutionSectionBody', 'BenefitsSectionHeading', 'BenefitsSectionBody',
            'BenefitItems', 'WhychooseSectionHeading', 'WhychooseBody',
            'WhyChooseItems', 'ServicesSectionHeading', 'ServicesSectionBody', 'Services', 'CTAHeading',
            'CTABody', 'FAQHeading', 'FAQBody', 'FAQs'
        );
    } else {
        return array(
            'PageTitle', 'PrimaryKeyword', 'SeoTitle', 'SeoMeta',
            'IntroSectionHeading', 'IntroSectionBody', 'SolutionSectionHeading',
            'SolutionSectionBody', 'BenefitsSectionHeading', 'BenefitsSectionBody',
            'BenefitItems', 'WhychooseSectionHeading', 'WhychooseBody',
            'WhyChooseItems', 'ServicesSectionHeading', 'Services', 'CTAHeading',
            'CTABody', 'FAQHeading', 'FAQBody', 'FAQTitle', 'FAQs'
        );
    }
}
