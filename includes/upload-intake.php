<?php
/**
 * Upload intake helpers
 *
 * Shared logic for turning uploaded files / TSV textareas into parsed page
 * entries. This logic was previously duplicated between the existing-pages
 * preview (md-breakdance-builder-admin.php) and the generator (generate.php);
 * both now call these helpers so the two paths can never drift apart.
 *
 * Part of the Breakdance PG plugin; loaded by md-breakdance-builder.php.
 */
if (!defined('ABSPATH')) {
    exit;
}


/**
 * Parse a single uploaded file (one entry of mdbb_normalize_files_array())
 * into an array of parsed page structures.
 *
 * Dispatches by extension: `.md` → mdbb_parse_markdown(), `.xlsx`/`.tsv`
 * → BDPG_Parser::parse(). On any failure returns a WP_Error whose message is
 * already prefixed with the file name (matching the generator's previous
 * inline error strings); callers decide whether to surface or ignore it.
 *
 * @param array $file Single normalized $_FILES entry.
 * @return array|WP_Error Array of parsed page structures, or WP_Error.
 */
function mdbb_parse_uploaded_file($file)
{
    if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        $name = isset($file['name']) ? $file['name'] : '';
        return new WP_Error('mdbb_upload_failed', 'Upload failed for one of the files: ' . $name);
    }

    $name = isset($file['name']) ? $file['name'] : '';
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

    if ($ext === 'md') {
        $raw = file_get_contents($file['tmp_name']);
        if ($raw === false) {
            return new WP_Error('mdbb_unreadable_file', 'Could not read file: ' . $name);
        }
        $parsed = mdbb_parse_markdown($raw, $name);
        if (is_wp_error($parsed)) {
            return new WP_Error($parsed->get_error_code(), $name . ': ' . $parsed->get_error_message());
        }
        return array($parsed);
    }

    if (in_array($ext, array('xlsx', 'tsv'), true)) {
        $pages = BDPG_Parser::parse($file['tmp_name'], $name, $ext);
        if (is_wp_error($pages)) {
            return new WP_Error($pages->get_error_code(), $name . ': ' . $pages->get_error_message());
        }
        return $pages;
    }

    return new WP_Error('mdbb_invalid_file_type', 'Invalid file type: ' . $name);
}


/**
 * Normalize a free-form page_type label to the canonical 'Home' / 'About Us'
 * values used when picking the valid-keys warning set during generation.
 *
 * @param string $page_type Raw page type from parsed meta.
 * @return string Canonical label, or the original string when it matches neither.
 */
function mdbb_normalize_page_type_label($page_type)
{
    if ($page_type === '') {
        return $page_type;
    }
    if (stripos($page_type, 'home') !== false) {
        return 'Home';
    }
    if (stripos($page_type, 'about') !== false) {
        return 'About Us';
    }
    return $page_type;
}


/**
 * Resolve the WordPress slug used to check whether a page already exists.
 *
 * Mirrors the historic behavior: the slug comes from meta.url_slug, but when
 * $apply_type_override is true an "About Us" / "Home" page_type forces the
 * canonical 'about-us' / 'home' slug. Always passed through sanitize_title().
 *
 * @param array $parsed              Parsed page structure ({meta, content}).
 * @param bool  $apply_type_override Whether to override the slug from page_type.
 * @return string Sanitized slug (possibly empty).
 */
function mdbb_resolve_existing_slug($parsed, $apply_type_override = true)
{
    $slug = isset($parsed['meta']['url_slug']) ? trim((string) $parsed['meta']['url_slug'], '/') : '';

    if ($apply_type_override) {
        $page_type = isset($parsed['meta']['page_type']) ? $parsed['meta']['page_type'] : '';
        if ($page_type !== '') {
            if (stripos($page_type, 'about us') !== false) {
                $slug = 'about-us';
            } elseif (stripos($page_type, 'home') !== false) {
                $slug = 'home';
            }
        }
    }

    return sanitize_title($slug);
}


/**
 * Whether a 0-based row index is selected given the custom-selection mode.
 *
 * In 'all' mode (or when no explicit selection was posted) every row is
 * selected; in 'custom' mode only rows whose index appears in $selected_indexes.
 *
 * @param int        $idx              Row index.
 * @param string     $selection_mode   'all' or 'custom'.
 * @param array|null $selected_indexes Selected indexes, or null when not posted.
 * @return bool
 */
function mdbb_row_is_selected($idx, $selection_mode, $selected_indexes)
{
    if ($selection_mode !== 'custom') {
        return true;
    }
    if ($selected_indexes === null) {
        return true;
    }
    return in_array($idx, $selected_indexes, true);
}


/**
 * Collect "field empty" / "section has no items" warnings for a parsed page.
 *
 * Walks $valid_keys against $parsed['content'] and produces one warning string
 * per empty string field or empty array section, prefixed with $label.
 *
 * @param array  $parsed     Parsed page structure ({meta, content}).
 * @param array  $valid_keys Keys to inspect (see mdbb_get_valid_keys_for_warnings()).
 * @param string $label      Prefix for each warning (file name or textarea label).
 * @param array  $skip_keys  Keys never reported (defaults to the services-body keys).
 * @return array List of warning strings.
 */
function mdbb_collect_empty_field_warnings($parsed, $valid_keys, $label, $skip_keys = array('ServicesSectionBody', 'servicesText'))
{
    $warnings = array();
    if (!isset($parsed['content']) || !is_array($parsed['content'])) {
        return $warnings;
    }

    foreach ($valid_keys as $key) {
        if (!isset($parsed['content'][$key])) {
            continue;
        }
        if (in_array($key, $skip_keys, true)) {
            continue;
        }
        $value = $parsed['content'][$key];
        if (is_string($value) && trim($value) === '') {
            $warnings[] = $label . ': Field "' . $key . '" is empty.';
        } elseif (is_array($value) && empty($value)) {
            $warnings[] = $label . ': Section "' . $key . '" has no items.';
        }
    }

    return $warnings;
}


/**
 * Warn about TSV header columns the parser does not recognize, so a misnamed
 * column (e.g. "FAQs Reviewd By") fails loudly instead of silently generating
 * pages with empty fields. Suggests the closest known header for near misses.
 *
 * @param array  $header_row First TSV row (column names).
 * @param string $label      Input label used to prefix the warnings.
 * @return string[] Warning messages (empty when every column is recognized).
 */
function mdbb_collect_unknown_header_warnings($header_row, $label)
{
    // Every header alias accepted by BDPG_Parser (all page types, lowercased).
    static $known = array(
        // Identity / SEO
        'page title', 'pagetitle', 'title', 'h1', 'page_type', 'pagetype', 'page type',
        'primary keyword', 'primarykeyword', 'primary_keyword',
        'seo title tag', 'seotitle', 'seo_title',
        'seo meta description', 'seometa', 'seo_meta', 'meta_description', 'meta description',
        'url slug', 'pageslug', 'page_slug', 'slug',
        // Intro / problem-solution
        'intro paragraph 1', 'intro paragraph 2', 'introsectionheading', 'introsectionbody',
        'intro_section_heading', 'intro_section_body',
        'problem solution h2', 'solutionsectionheading', 'solutionsectionbody',
        // Benefits
        'benefits h2', 'benefits intro', 'benefitssectionheading', 'benefitssectionbody', 'benefititems',
        // Why Choose
        'why choose h2', 'why choose intro', 'whychoosesectionheading', 'whychoosebody', 'whychooseitems',
        // Services
        'comp services h2', 'comp services intro', 'servicessectionheading', 'servicessectionbody', 'services',
        // CTA
        'cta h2', 'cta body', 'ctaheading', 'ctabody',
        // FAQ
        'faq h2', 'faqheading', 'faqs', 'faqbody', 'faq_body', 'faqtitle',
        'faqs reviewed by:', 'faqs reviewed by', 'reviewed by:', 'reviewed by',
        // Home-specific
        'heroheading', 'herobody', 'welcomeheading', 'welcomebody', 'reviewsheading', 'reviewsbody',
        'locationsheading', 'locationsbody', 'generalseoheading', 'generalseobody',
    );
    // Numbered repeating columns (Benefit 3 H3, Q7, ...).
    static $dynamic = array(
        '/^benefit \d+ (h3|body)$/',
        '/^why choose \d+ (h3|body)$/',
        '/^service \d+ (h3|body)$/',
        '/^problem solution p\d+$/',
        '/^q\d+$/',
        '/^a\d+$/',
    );

    $warnings = array();
    foreach ((array) $header_row as $col) {
        $col = trim((string) $col);
        if ($col === '') {
            continue;
        }
        $lc = strtolower($col);
        if (in_array($lc, $known, true)) {
            continue;
        }
        $matches_dynamic = false;
        foreach ($dynamic as $rx) {
            if (preg_match($rx, $lc)) {
                $matches_dynamic = true;
                break;
            }
        }
        if ($matches_dynamic) {
            continue;
        }
        // Typo hint: suggest the closest known header when it's a near miss.
        $best = '';
        $best_dist = PHP_INT_MAX;
        foreach ($known as $k) {
            $d = levenshtein($lc, $k);
            if ($d < $best_dist) {
                $best_dist = $d;
                $best = $k;
            }
        }
        $msg = $label . ': Column "' . $col . '" is not a recognized header — its data was IGNORED.';
        if ($best !== '' && $best_dist <= max(2, (int) floor(strlen($lc) * 0.25))) {
            $msg .= ' Did you mean "' . $best . '"?';
        } else {
            $msg .= ' See Info → Expected TSV Columns for supported headers.';
        }
        $warnings[] = $msg;
    }
    return $warnings;
}
