<?php
/**
 * Icon library
 *
 * Reads Breakdance's bundled stock-icons.csv so the plugin can offer the same
 * icon set in its own UI (the global "Why Choose" item icon). The CSV columns
 * are [slug, name, icon_set_slug, svg_code] with no header; svg_code may span
 * multiple lines, so it must be read with fgetcsv (never line-based parsing).
 *
 * Part of the Breakdance PG plugin; loaded by md-breakdance-builder.php.
 */
if (!defined('ABSPATH')) {
    exit;
}


/**
 * Absolute path to Breakdance's stock-icons.csv, or '' when unavailable.
 */
function mdbb_icon_csv_path()
{
    if (defined('MDBB_BREAKDANCE_ICONS_CSV') && MDBB_BREAKDANCE_ICONS_CSV && file_exists(MDBB_BREAKDANCE_ICONS_CSV)) {
        return MDBB_BREAKDANCE_ICONS_CSV;
    }
    if (defined('WP_PLUGIN_DIR')) {
        $candidate = WP_PLUGIN_DIR . '/breakdance/plugin/icons/stock-icons.csv';
        if (file_exists($candidate)) {
            return $candidate;
        }
    }
    return '';
}


/**
 * The built-in Breakdance icon sets, in the order shown in the picker.
 */
function mdbb_icon_sets()
{
    return array(
        'IcoMoon Free',
        'FontAwesome 6 Free - Solid',
        'FontAwesome 6 Free - Regular',
        'FontAwesome 6 Free - Brands',
    );
}


/**
 * Human-friendly label from an icon slug ("icon-address-book." -> "address book").
 */
function mdbb_icon_label_from_slug($slug)
{
    $label = preg_replace('/^icon-/', '', (string) $slug);
    $label = rtrim($label, '.');
    $label = str_replace('-', ' ', $label);
    return trim($label);
}


/**
 * Stream the stock-icons CSV and return icons matching a search term / set.
 *
 * @param string $search Free-text term (matched against label + slug).
 * @param string $set    Restrict to a single icon set, or '' for all.
 * @param int    $offset Number of matches to skip (pagination).
 * @param int    $limit  Max icons to return.
 * @return array{icons: array<int, array{slug:string,name:string,svgCode:string,iconSetSlug:string}>, has_more: bool, available: bool}
 */
function mdbb_search_icons($search = '', $set = '', $offset = 0, $limit = 60)
{
    $result = array('icons' => array(), 'has_more' => false, 'available' => true);

    $path = mdbb_icon_csv_path();
    if ($path === '') {
        $result['available'] = false;
        return $result;
    }

    $search = strtolower(trim(str_replace('-', ' ', (string) $search)));
    $set = trim((string) $set);
    $offset = max(0, (int) $offset);
    $limit = max(1, min(200, (int) $limit));

    $fh = fopen($path, 'r');
    if ($fh === false) {
        $result['available'] = false;
        return $result;
    }

    $seen = 0;
    while (($row = fgetcsv($fh)) !== false) {
        if (!is_array($row) || count($row) < 4) {
            continue;
        }
        list($slug, $name, $icon_set, $svg) = $row;
        if ($slug === null || $slug === '' || $svg === null || $svg === '') {
            continue;
        }
        if ($set !== '' && $icon_set !== $set) {
            continue;
        }

        $label = mdbb_icon_label_from_slug($slug);
        if ($search !== '') {
            $haystack = strtolower($label . ' ' . str_replace('-', ' ', (string) $slug));
            if (strpos($haystack, $search) === false) {
                continue;
            }
        }

        if ($seen < $offset) {
            $seen++;
            continue;
        }
        if (count($result['icons']) >= $limit) {
            $result['has_more'] = true;
            break;
        }
        $seen++;

        $result['icons'][] = array(
            'slug' => $slug,
            'name' => $label !== '' ? $label : $slug,
            'svgCode' => $svg,
            'iconSetSlug' => $icon_set,
        );
    }
    fclose($fh);

    return $result;
}


/**
 * Sanitize user-supplied SVG markup for safe storage and rendering.
 *
 * The icon is injected into generated pages and shown publicly, so this strips
 * anything scriptable: it allows only a whitelist of drawing elements and
 * attributes (no <script>, <foreignObject>, <use>/xlink, event handlers, or
 * inline styles). Returns '' if the input isn't a usable <svg>.
 *
 * @param string $svg Raw SVG markup.
 * @return string Sanitized SVG, or '' when invalid.
 */
function mdbb_sanitize_svg($svg)
{
    $svg = trim((string) $svg);
    if ($svg === '' || stripos($svg, '<svg') === false) {
        return '';
    }

    // Drop XML prolog / doctype / comments before whitelisting.
    $svg = preg_replace('/<\?xml.*?\?>/is', '', $svg);
    $svg = preg_replace('/<!DOCTYPE.*?>/is', '', $svg);
    $svg = preg_replace('/<!--.*?-->/s', '', $svg);

    $common = array(
        'fill' => true, 'stroke' => true, 'stroke-width' => true,
        'stroke-linecap' => true, 'stroke-linejoin' => true, 'stroke-miterlimit' => true,
        'stroke-dasharray' => true, 'fill-rule' => true, 'clip-rule' => true,
        'opacity' => true, 'fill-opacity' => true, 'stroke-opacity' => true,
        'transform' => true, 'class' => true, 'id' => true,
    );
    $allowed = array(
        'svg' => array_merge($common, array(
            'xmlns' => true, 'xmlns:xlink' => true, 'viewbox' => true,
            'width' => true, 'height' => true, 'role' => true, 'aria-hidden' => true,
            'focusable' => true, 'preserveaspectratio' => true,
        )),
        'g' => $common,
        'path' => array_merge($common, array('d' => true)),
        'circle' => array_merge($common, array('cx' => true, 'cy' => true, 'r' => true)),
        'ellipse' => array_merge($common, array('cx' => true, 'cy' => true, 'rx' => true, 'ry' => true)),
        'rect' => array_merge($common, array('x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true)),
        'line' => array_merge($common, array('x1' => true, 'y1' => true, 'x2' => true, 'y2' => true)),
        'polyline' => array_merge($common, array('points' => true)),
        'polygon' => array_merge($common, array('points' => true)),
        'title' => array(),
        'desc' => array(),
        'defs' => array(),
        'lineargradient' => array('id' => true, 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'gradientunits' => true, 'gradienttransform' => true),
        'radialgradient' => array('id' => true, 'cx' => true, 'cy' => true, 'r' => true, 'fx' => true, 'fy' => true, 'gradientunits' => true, 'gradienttransform' => true),
        'stop' => array('offset' => true, 'stop-color' => true, 'stop-opacity' => true),
        'clippath' => array('id' => true, 'clippathunits' => true),
    );

    $clean = wp_kses($svg, $allowed);
    return (stripos($clean, '<svg') !== false && stripos($clean, '</svg>') !== false) ? trim($clean) : '';
}


/**
 * Collect distinct color-related CSS custom properties referenced in the page
 * templates (e.g. var(--hcl-brand-1), var(--bde-palette-color-1-…)), so the UI
 * can offer them as background-color choices. Names only (without var()).
 *
 * @return string[] Sorted unique variable names, e.g. ['--hcl-brand-1', …].
 */
function mdbb_get_color_variables()
{
    $files = array();
    if (defined('MDBB_SERVICE_TEMPLATE_PATH')) {
        $files[] = MDBB_SERVICE_TEMPLATE_PATH;
    }
    if (defined('MDBB_HOME_TEMPLATE_PATH')) {
        $files[] = MDBB_HOME_TEMPLATE_PATH;
    }

    $vars = array();
    foreach ($files as $file) {
        if (!file_exists($file)) {
            continue;
        }
        $raw = file_get_contents($file);
        if ($raw === false) {
            continue;
        }
        if (preg_match_all('/var\(\s*(--[a-z0-9_-]+)\s*\)/i', $raw, $matches)) {
            foreach ($matches[1] as $name) {
                // Keep only colour-ish variables (skip spacing/font/radius tokens).
                if (preg_match('/(colou?r|brand|neutral|palette|accent|hcl|background)/i', $name)) {
                    $vars[$name] = true;
                }
            }
        }
    }

    $list = array_keys($vars);
    sort($list);
    return $list;
}


/**
 * Sanitize a user-supplied CSS color for safe use as a style value.
 *
 * Accepts hex (#rgb/#rgba/#rrggbb/#rrggbbaa), rgb()/rgba()/hsl()/hsla(),
 * var(--token[, fallback]) and plain color names. Anything else (which could
 * carry a CSS injection like url()/;/}) yields '' (= keep template default).
 *
 * @param string $val Raw color value.
 * @return string Safe color, or ''.
 */
function mdbb_sanitize_css_color($val)
{
    $val = trim((string) $val);
    if ($val === '') {
        return '';
    }
    if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $val)) {
        return $val;
    }
    if (preg_match('/^(rgb|rgba|hsl|hsla)\(\s*[0-9.,%\s\/]+\)$/i', $val)) {
        return $val;
    }
    if (preg_match('/^var\(\s*--[a-z0-9_-]+\s*(?:,\s*[#a-z0-9_(),.%\s-]+)?\)$/i', $val)) {
        return $val;
    }
    if (preg_match('/^[a-z]{3,20}$/i', $val)) {
        return strtolower($val);
    }
    return '';
}


/**
 * Resolve a single icon by slug (and optionally set) to its full record.
 * Used server-side so we never trust an SVG posted from the browser.
 *
 * @return array{slug:string,name:string,svgCode:string,iconSetSlug:string}|null
 */
function mdbb_find_icon($slug, $set = '')
{
    $path = mdbb_icon_csv_path();
    if ($path === '' || (string) $slug === '') {
        return null;
    }

    $fh = fopen($path, 'r');
    if ($fh === false) {
        return null;
    }

    $found = null;
    while (($row = fgetcsv($fh)) !== false) {
        if (!is_array($row) || count($row) < 4) {
            continue;
        }
        list($s, $name, $icon_set, $svg) = $row;
        if ($s === $slug && ($set === '' || $icon_set === $set)) {
            $found = array(
                'slug' => $s,
                'name' => mdbb_icon_label_from_slug($s) ?: $s,
                'svgCode' => $svg,
                'iconSetSlug' => $icon_set,
            );
            break;
        }
    }
    fclose($fh);

    return $found;
}
