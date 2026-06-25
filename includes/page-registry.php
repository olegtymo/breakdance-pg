<?php
/**
 * Page registry
 *
 * WordPress page registry: register/lookup generated pages, trash existing, handle slug collisions.
 *
 * Part of the Breakdance PG plugin; loaded by md-breakdance-builder.php.
 */
if (!defined('ABSPATH')) {
    exit;
}


function mdbb_handle_existing_page_by_slug($slug, $mode)
{
    $slug = trim((string)$slug, '/');
    if ($slug === '') {
        return 'create';
    }

    $existing = get_posts(array(
        'name' => $slug,
        'post_type' => 'page',
        'post_status' => array('publish', 'pending', 'future', 'private', 'draft'),
        'posts_per_page' => -1
    ));

    if (empty($existing)) {
        return 'create';
    }

    if ($mode === 'generate') {
        return 'skip';
    }

    // Replace mode: archive all existing active pages with suffix -replaced-timestamp as trash
    foreach ($existing as $p) {
        $timestamp = current_time('Ymd-His');
        wp_update_post(array(
            'ID' => $p->ID,
            'post_name' => $p->post_name . '-replaced-' . $timestamp,
            'post_status' => 'trash'
        ));
    }

    return 'create';
}


function mdbb_register_service_page($post_id, $meta)
{
    if (!is_array($meta) || !isset($meta['url_slug'])) {
        return;
    }

    $pageType = isset($meta['page_type']) ? $meta['page_type'] : '';
    if ($pageType !== '' && stripos($pageType, 'service') === false) {
        return;
    }

    $slug = '/' . trim($meta['url_slug'], '/') . '/';

    $services = get_option('mdbb_service_pages', array());

    if (isset($services[$slug])) {
        unset($services[$slug]);
    }

    $services[$slug] = array(
        'post_id' => (int) $post_id,
        'url' => $slug,
        'primary_keyword' => isset($meta['primary_keyword']) ? $meta['primary_keyword'] : '',
        'page_name' => isset($meta['page_name']) ? $meta['page_name'] : '',
        'page_type' => $pageType
    );

    update_option('mdbb_service_pages', $services);
}


function mdbb_register_supporting_page($post_id, $meta)
{
    if (!is_array($meta) || !isset($meta['url_slug'])) {
        return;
    }

    $pageType = isset($meta['page_type']) ? $meta['page_type'] : '';
    if ($pageType !== '' && stripos($pageType, 'supporting') === false) {
        return;
    }

    $slug = '/' . trim($meta['url_slug'], '/') . '/';

    $supporting = get_option('mdbb_supporting_pages', array());

    if (isset($supporting[$slug])) {
        unset($supporting[$slug]);
    }

    $supporting[$slug] = array(
        'post_id' => (int) $post_id,
        'url' => $slug,
        'primary_keyword' => isset($meta['primary_keyword']) ? $meta['primary_keyword'] : '',
        'page_name' => isset($meta['page_name']) ? $meta['page_name'] : '',
        'page_type' => $pageType
    );

    update_option('mdbb_supporting_pages', $supporting);
}


function mdbb_get_supporting_pages()
{
    $supporting = get_option('mdbb_supporting_pages', array());
    if (!is_array($supporting)) {
        $supporting = array();
    }

    $clean = array();
    foreach ($supporting as $slug => $info) {
        if (!is_array($info) || empty($info['post_id'])) {
            continue;
        }
        $post_id = (int) $info['post_id'];
        $pageType = isset($info['page_type']) ? $info['page_type'] : '';
        if ($pageType === '') {
            $storedType = get_post_meta($post_id, 'mdbb_page_type', true);
            if (is_string($storedType) && $storedType !== '') {
                $pageType = $storedType;
                $info['page_type'] = $pageType;
            }
        }
        $normalizedSlug = '/' . trim($slug, '/') . '/';
        $info['url'] = isset($info['url']) && $info['url'] !== '' ? $info['url'] : $normalizedSlug;
        $clean[$normalizedSlug] = $info;
    }
    return $clean;
}


function mdbb_get_service_pages()
{
    $services = get_option('mdbb_service_pages', array());
    if (!is_array($services)) {
        $services = array();
    }

    $clean = array();
    foreach ($services as $slug => $info) {
        if (!is_array($info) || empty($info['post_id'])) {
            continue;
        }
        $post_id = (int) $info['post_id'];
        $pageType = isset($info['page_type']) ? $info['page_type'] : '';
        if ($pageType === '') {
            $storedType = get_post_meta($post_id, 'mdbb_page_type', true);
            if (is_string($storedType) && $storedType !== '') {
                $pageType = $storedType;
                $info['page_type'] = $pageType;
            }
        }
        if ($pageType === '' || stripos($pageType, 'service') === false) {
            continue;
        }
        $normalizedSlug = '/' . trim($slug, '/') . '/';
        $info['url'] = isset($info['url']) && $info['url'] !== '' ? $info['url'] : $normalizedSlug;
        $clean[$normalizedSlug] = $info;
    }

    update_option('mdbb_service_pages', $clean);
    return $clean;
}


function mdbb_trash_existing_pages_by_slug($slug)
{
    $slug = trim((string)$slug, '/');
    if ($slug === '') {
        return;
    }
    $q = new WP_Query(array(
        'post_type' => 'page',
        'name' => $slug,
        'post_status' => array('publish', 'draft', 'pending', 'future', 'private'),
        'posts_per_page' => -1,
        'fields' => 'ids'
    ));
    if ($q instanceof WP_Query && !empty($q->posts)) {
        foreach ($q->posts as $pid) {
            if (get_post_type($pid) === 'page') {
                wp_trash_post($pid);
            }
        }
    }
}
