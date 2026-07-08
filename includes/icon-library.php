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
 * Breakdance's own icons table for this site, or '' when unavailable.
 *
 * The builder does NOT read the bundled stock-icons.csv at runtime — it
 * queries the {prefix}breakdance_icons DB table populated on install (which
 * on older sites holds a different FontAwesome generation than the current
 * CSV, e.g. FA 5.15.1 in the DB vs FA 6.5.1 in the CSV). Reading the same
 * table keeps our generated icons pixel-identical to the builder's picker
 * and also exposes custom icon sets the user uploaded. The CSV remains the
 * fallback when the table is missing/empty (e.g. CLI tests without WP).
 */
function mdbb_breakdance_icons_table()
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $cached = '';
    global $wpdb;
    if (!isset($wpdb) || !is_object($wpdb)) {
        return $cached;
    }
    foreach (array('breakdance_icons', 'oxygen_icons') as $suffix) {
        $table = $wpdb->prefix . $suffix;
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        if ($found === $table && (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}`") > 0) {
            $cached = $table;
            break;
        }
    }
    return $cached;
}


/**
 * The icon sets offered in the picker: the site's own Breakdance sets when
 * available (includes custom uploaded sets), else the stock CSV sets.
 */
function mdbb_icon_sets()
{
    $table = mdbb_breakdance_icons_table();
    if ($table !== '') {
        global $wpdb;
        $sets = $wpdb->get_col("SELECT DISTINCT icon_set_slug FROM `{$table}` ORDER BY icon_set_slug ASC");
        if (is_array($sets) && !empty($sets)) {
            return $sets;
        }
    }
    return array(
        'IcoMoon Free',
        'FontAwesome 6 Free - Solid',
        'FontAwesome 6 Free - Regular',
        'FontAwesome 6 Free - Brands',
    );
}


/**
 * Human-friendly label from an icon slug ("icon-address-book." -> "Address Book"),
 * matching how Breakdance's own picker displays icon names.
 */
function mdbb_icon_label_from_slug($slug)
{
    $label = preg_replace('/^icon-/', '', (string) $slug);
    $label = rtrim($label, '.');
    $label = str_replace('-', ' ', $label);
    return ucwords(trim($label));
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

    $search = strtolower(trim(str_replace('-', ' ', (string) $search)));
    $set = trim((string) $set);
    $offset = max(0, (int) $offset);
    $limit = max(1, min(200, (int) $limit));

    // Preferred source: the same DB table the Breakdance builder reads, so the
    // offered SVGs are identical to the builder's picker (see
    // mdbb_breakdance_icons_table() for why this differs from the CSV).
    $table = mdbb_breakdance_icons_table();
    if ($table !== '') {
        global $wpdb;
        $where = array("svg_code <> ''");
        if ($set !== '') {
            $where[] = $wpdb->prepare('icon_set_slug = %s', $set);
        }
        if ($search !== '') {
            // DB names are normalized (no "icon-" prefix, spaces, no dots) but
            // custom-set names may not be — normalize both sides in SQL.
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where[] = $wpdb->prepare(
                "(REPLACE(REPLACE(name, '-', ' '), '.', '') LIKE %s OR REPLACE(REPLACE(slug, '-', ' '), '.', '') LIKE %s)",
                $like,
                $like
            );
        }
        $order = 'name ASC';
        if ($search !== '') {
            // Exact name first, then prefix matches, then the rest.
            $order = $wpdb->prepare(
                '(name = %s) DESC, (name LIKE %s) DESC, name ASC',
                $search,
                $wpdb->esc_like($search) . '%'
            );
        }
        $sql = 'SELECT slug, name, icon_set_slug, svg_code FROM `' . $table . '`'
            . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY ' . $order
            . $wpdb->prepare(' LIMIT %d OFFSET %d', $limit + 1, $offset);
        $rows = $wpdb->get_results($sql, ARRAY_A);
        if (is_array($rows)) {
            $result['has_more'] = count($rows) > $limit;
            foreach (array_slice($rows, 0, $limit) as $row) {
                $label = trim((string) $row['name']) !== ''
                    ? ucwords(trim((string) $row['name']))
                    : mdbb_icon_label_from_slug($row['slug']);
                $result['icons'][] = array(
                    'slug' => $row['slug'],
                    'name' => $label,
                    'svgCode' => $row['svg_code'],
                    'iconSetSlug' => $row['icon_set_slug'],
                );
            }
            return $result;
        }
    }

    $path = mdbb_icon_csv_path();
    if ($path === '') {
        $result['available'] = false;
        return $result;
    }

    $fh = fopen($path, 'r');
    if ($fh === false) {
        $result['available'] = false;
        return $result;
    }

    // With a search term, collect every match and rank it (exact name first,
    // then prefix, then substring) so e.g. searching "check" surfaces the
    // icon actually named "Check" at the top instead of burying it between
    // "Anchor Circle Check" and "Calendar Check". Without a term, keep the
    // cheap streaming pagination over the CSV.
    $ranked = array();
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
        $icon = array(
            'slug' => $slug,
            'name' => $label !== '' ? $label : $slug,
            'svgCode' => $svg,
            'iconSetSlug' => $icon_set,
        );

        if ($search !== '') {
            $label_lc = strtolower($label);
            $haystack = $label_lc . ' ' . strtolower(str_replace('-', ' ', (string) $slug));
            if (strpos($haystack, $search) === false) {
                continue;
            }
            if ($label_lc === $search) {
                $rank = 0; // exact name match
            } elseif (strpos($label_lc, $search) === 0) {
                $rank = 1; // name starts with the term
            } else {
                $rank = 2; // substring match
            }
            $ranked[] = array($rank, $label_lc, $icon);
            continue;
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
        $result['icons'][] = $icon;
    }
    fclose($fh);

    if ($search !== '') {
        usort($ranked, function ($a, $b) {
            return ($a[0] !== $b[0]) ? ($a[0] - $b[0]) : strcmp($a[1], $b[1]);
        });
        $page = array_slice($ranked, $offset, $limit);
        foreach ($page as $entry) {
            $result['icons'][] = $entry[2];
        }
        $result['has_more'] = (count($ranked) > $offset + $limit);
    }

    return $result;
}


/**
 * Sanitize user-supplied SVG markup for safe storage and rendering.
 *
 * The icon is injected into generated pages and shown publicly, so this strips
 * anything scriptable: it allows only a whitelist of drawing elements and
 * attributes (no <script>, <foreignObject>, <use>, event handlers, or
 * inline styles). Embedded raster art is allowed via <image> but only when its
 * href is a base64 raster data: URI (png/jpeg/gif/webp) or an https URL.
 * Returns '' when the input isn't a usable <svg> or has no drawable content
 * left after sanitizing (so callers can warn instead of saving a blank icon).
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
        // Embedded raster art (e.g. a PNG exported "as SVG"). The href is
        // additionally restricted to safe raster data: / https values below.
        'image' => array_merge($common, array(
            'href' => true, 'xlink:href' => true,
            'x' => true, 'y' => true, 'width' => true, 'height' => true,
            'preserveaspectratio' => true,
        )),
        'title' => array(),
        'desc' => array(),
        'defs' => array(),
        'lineargradient' => array('id' => true, 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'gradientunits' => true, 'gradienttransform' => true),
        'radialgradient' => array('id' => true, 'cx' => true, 'cy' => true, 'r' => true, 'fx' => true, 'fy' => true, 'gradientunits' => true, 'gradienttransform' => true),
        'stop' => array('offset' => true, 'stop-color' => true, 'stop-opacity' => true),
        'clippath' => array('id' => true, 'clippathunits' => true),
    );

    // Allow the "data" protocol so <image> raster URIs survive wp_kses; the href
    // value itself is validated (raster-only) right after.
    $protocols = array_merge(function_exists('wp_allowed_protocols') ? wp_allowed_protocols() : array(), array('data'));
    $clean = wp_kses($svg, $allowed, $protocols);

    // Defense in depth: keep only <image> tags whose href is a base64 raster
    // data: URI or an https URL; drop everything else (e.g. data:image/svg+xml,
    // data:text/html, javascript:), which wp_kses' protocol list alone allows.
    $clean = preg_replace_callback('/<image\b[^>]*>/i', function ($m) {
        if (preg_match('/(?:xlink:href|href)\s*=\s*(["\'])(.*?)\1/is', $m[0], $h)) {
            $url = trim($h[2]);
            if (preg_match('#^data:image/(?:png|jpe?g|gif|webp);base64,#i', $url)
                || preg_match('#^https://#i', $url)) {
                return $m[0];
            }
        }
        return '';
    }, $clean);

    if (stripos($clean, '<svg') === false || stripos($clean, '</svg>') === false) {
        return '';
    }

    // Reject SVGs that have no drawable content once sanitized — e.g. everything
    // was stripped (an unsupported <use>/<symbol>/<image>), or the only shapes
    // are trapped inside <defs> (which never renders). Otherwise we'd silently
    // save a blank icon. Probe a copy with <defs> removed.
    $probe = preg_replace('/<defs\b.*?<\/defs>/is', '', $clean);
    if (!preg_match('/<(?:path|circle|rect|ellipse|line|polyline|polygon|image)\b/i', (string) $probe)) {
        return '';
    }

    return trim($clean);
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
 * Resolve the design-system color variables to concrete hex values so the admin
 * UI can preview the color of a chosen variable in a native color picker.
 *
 * Breakdance writes the palette to uploads/breakdance/css/global-settings.css;
 * its first :root{} block defines every token as a concrete value (e.g.
 * --hcl-brand-9:#003663), sometimes via one level of var() indirection
 * (--bde-headings-color:var(--grey-900)). We parse that block, follow var()
 * references, and normalize each to #rrggbb.
 *
 * @return array<string,string> Map of variable name => '#rrggbb' (e.g.
 *                              ['--hcl-brand-9' => '#003663']). Empty if the
 *                              CSS file is missing/unreadable.
 */
function mdbb_get_color_variable_values()
{
    if (!function_exists('wp_upload_dir')) {
        return array();
    }
    $uploads = wp_upload_dir();
    if (empty($uploads['basedir'])) {
        return array();
    }
    $css_file = rtrim($uploads['basedir'], '/\\') . '/breakdance/css/global-settings.css';
    if (!is_readable($css_file)) {
        return array();
    }
    $css = file_get_contents($css_file);
    if ($css === false || $css === '') {
        return array();
    }

    // First :root{...} block = Breakdance's default/light palette. Custom
    // properties don't nest braces, so the first } closes the block.
    if (!preg_match('/:root\s*\{(.*?)\}/is', $css, $m)) {
        return array();
    }
    $block = $m[1];

    // Collect only properties whose value is a color or a var() reference
    // (skips fonts, sizes, and data: URLs, whose ';' would break naive parsing).
    $raw = array();
    if (preg_match_all('/(--[a-z0-9_-]+)\s*:\s*(#[0-9a-f]{3,8}|rgba?\([^)]*\)|var\(\s*--[a-z0-9_-]+\s*\))/i', $block, $mm, PREG_SET_ORDER)) {
        foreach ($mm as $pair) {
            $raw[strtolower($pair[1])] = trim($pair[2]);
        }
    }
    if (empty($raw)) {
        return array();
    }

    $out = array();
    foreach ($raw as $name => $value) {
        $hex = mdbb_resolve_css_color_value($value, $raw, 0);
        if ($hex !== '') {
            $out[$name] = $hex;
        }
    }
    return $out;
}


/**
 * Reduce a CSS color value (hex, rgb()/rgba(), or var(--token)) to #rrggbb,
 * following var() references through the supplied name => value map.
 *
 * @param string               $value Raw value.
 * @param array<string,string> $map   Variable name => raw value (for var()).
 * @param int                  $depth Recursion guard.
 * @return string '#rrggbb' or '' when it can't be resolved to a solid color.
 */
function mdbb_resolve_css_color_value($value, $map, $depth)
{
    $value = trim((string) $value);
    if ($value === '' || $depth > 10) {
        return '';
    }
    if (preg_match('/^var\(\s*(--[a-z0-9_-]+)\s*\)$/i', $value, $m)) {
        $ref = strtolower($m[1]);
        return isset($map[$ref]) ? mdbb_resolve_css_color_value($map[$ref], $map, $depth + 1) : '';
    }
    if (preg_match('/^#([0-9a-f]{3,8})$/i', $value, $m)) {
        $h = strtolower($m[1]);
        $len = strlen($h);
        if ($len === 3 || $len === 4) { // #rgb / #rgba -> expand, drop any alpha
            return '#' . $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        }
        if ($len === 6) {
            return '#' . $h;
        }
        if ($len === 8) { // #rrggbbaa -> drop alpha
            return '#' . substr($h, 0, 6);
        }
        return '';
    }
    if (preg_match('/^rgba?\(\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})/i', $value, $m)) {
        return sprintf('#%02x%02x%02x', min(255, (int) $m[1]), min(255, (int) $m[2]), min(255, (int) $m[3]));
    }
    return '';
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
    if ((string) $slug === '') {
        return null;
    }

    // Preferred source: the builder's own DB table (identical SVGs; see
    // mdbb_breakdance_icons_table()).
    $table = mdbb_breakdance_icons_table();
    if ($table !== '') {
        global $wpdb;
        if ($set !== '') {
            $sql = $wpdb->prepare(
                'SELECT slug, name, icon_set_slug, svg_code FROM `' . $table . '` WHERE slug = %s AND icon_set_slug = %s LIMIT 1',
                $slug,
                $set
            );
        } else {
            $sql = $wpdb->prepare(
                'SELECT slug, name, icon_set_slug, svg_code FROM `' . $table . '` WHERE slug = %s LIMIT 1',
                $slug
            );
        }
        $row = $wpdb->get_row($sql, ARRAY_A);
        if (is_array($row) && !empty($row['svg_code'])) {
            $label = trim((string) $row['name']) !== ''
                ? ucwords(trim((string) $row['name']))
                : mdbb_icon_label_from_slug($row['slug']);
            return array(
                'slug' => $row['slug'],
                'name' => $label,
                'svgCode' => $row['svg_code'],
                'iconSetSlug' => $row['icon_set_slug'],
            );
        }
        // Not in the DB — fall through to the CSV (covers icons picked while
        // the plugin was still reading the CSV).
    }

    $path = mdbb_icon_csv_path();
    if ($path === '') {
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


/**
 * Extract the default "Why Choose" item icon defined in the shared section
 * template (templates/sections/why-choose.json). This is the icon that is
 * generated when the user has not picked a custom one, so the admin UI can
 * preview what will be produced by default.
 *
 * @return array|null {slug, name, svgCode, iconSetSlug, background, color, radius}
 *                    or null when unavailable.
 */
function mdbb_get_default_why_choose_icon()
{
    if (!function_exists('mdbb_load_section_template')) {
        return null;
    }
    $section = mdbb_load_section_template('why-choose');
    if (!is_array($section)) {
        return null;
    }
    $node = mdbb_find_first_icon_in_node($section);
    if (!is_array($node)) {
        return null;
    }

    $props = isset($node['data']['properties']) && is_array($node['data']['properties'])
        ? $node['data']['properties'] : array();
    $content = (isset($props['content']['content']['icon']) && is_array($props['content']['content']['icon']))
        ? $props['content']['content']['icon'] : array();
    $design = (isset($props['design']['icon']) && is_array($props['design']['icon']))
        ? $props['design']['icon'] : array();

    // A "round" corners setting maps to a full-circle radius for the preview.
    $radius = '';
    if (isset($design['corners']) && $design['corners'] === 'round') {
        $radius = '50%';
    } elseif (isset($design['radius']) && $design['radius'] !== null && $design['radius'] !== '') {
        $radius = (string) $design['radius'];
    }

    return array(
        'slug'        => isset($content['slug']) ? $content['slug'] : '',
        'name'        => isset($content['name']) ? $content['name'] : '',
        'svgCode'     => isset($content['svgCode']) ? $content['svgCode'] : '',
        'iconSetSlug' => isset($content['iconSetSlug']) ? $content['iconSetSlug'] : '',
        'background'  => isset($design['background']) ? (string) $design['background'] : '',
        'color'       => isset($design['color']) ? (string) $design['color'] : '',
        'radius'      => $radius,
    );
}


/**
 * Append a concrete fallback colour to a bare CSS var() reference so it renders
 * outside Breakdance (e.g. in wp-admin, where the palette variables don't exist).
 * Non-var values and var()s that already carry a fallback are returned unchanged.
 *
 * @param string $value    A CSS color/value (possibly `var(--x)`).
 * @param string $fallback Fallback colour to inject, e.g. '#ffffff'.
 * @return string
 */
function mdbb_css_var_fallback($value, $fallback)
{
    $value = (string) $value;
    if ($value !== '' && stripos($value, 'var(') === 0 && strpos($value, ',') === false) {
        return preg_replace('/\)\s*$/', ', ' . $fallback . ')', $value);
    }
    return $value;
}


/**
 * Recursively locate the first EssentialElements\Icon node in a Breakdance tree
 * and return the whole node (so callers can read both its content and design).
 *
 * @param array $node A Breakdance node ({id, data, children}).
 * @return array|null The Icon node, or null when none is found.
 */
function mdbb_find_first_icon_in_node($node)
{
    if (!is_array($node)) {
        return null;
    }
    if (isset($node['data']['type']) && $node['data']['type'] === 'EssentialElements\\Icon'
        && isset($node['data']['properties']['content']['content']['icon'])
        && is_array($node['data']['properties']['content']['content']['icon'])) {
        return $node;
    }
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $child) {
            $found = mdbb_find_first_icon_in_node($child);
            if ($found !== null) {
                return $found;
            }
        }
    }
    return null;
}
