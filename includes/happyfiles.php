<?php
/**
 * HappyFiles Pro integration
 *
 * Files generated Service / Supporting pages into HappyFiles folders
 * ("Services" / "Supportings"), creating the folders if they don't exist yet.
 *
 * HappyFiles Pro organises each post type with its own hierarchical taxonomy
 * named `hf_cat_{post_type}` (so pages use `hf_cat_page`), registered on `init`
 * only when that post type is enabled in HappyFiles → Settings. Folders are
 * taxonomy terms ordered by the `happyfiles_position` term meta.
 *
 * Everything here is a safe no-op when HappyFiles Pro is inactive or the Pages
 * post type isn't enabled (the taxonomy won't exist), so generation never breaks.
 *
 * Part of the Breakdance PG plugin; loaded by md-breakdance-builder.php.
 */
if (!defined('ABSPATH')) {
    exit;
}


/**
 * HappyFiles page-folder taxonomy name, or '' when unavailable.
 *
 * @return string
 */
function mdbb_happyfiles_pages_taxonomy()
{
    return taxonomy_exists('hf_cat_page') ? 'hf_cat_page' : '';
}


/**
 * Get the term id of a top-level HappyFiles page folder by name, creating it
 * (with a happyfiles_position, like HappyFiles' own "add folder" action) when it
 * doesn't exist. Results are cached per request. Returns 0 on no-op / failure.
 *
 * @param string $name Folder name, e.g. 'Services'.
 * @return int Term id, or 0.
 */
function mdbb_happyfiles_get_folder($name)
{
    static $cache = array();

    $name = trim((string) $name);
    if ($name === '') {
        return 0;
    }
    if (array_key_exists($name, $cache)) {
        return $cache[$name];
    }

    $taxonomy = mdbb_happyfiles_pages_taxonomy();
    if ($taxonomy === '') {
        $cache[$name] = 0;
        return 0;
    }

    // Reuse an existing top-level folder with this name.
    $existing = term_exists($name, $taxonomy, 0);
    if ($existing && !is_wp_error($existing)) {
        $cache[$name] = (int) (is_array($existing) ? $existing['term_id'] : $existing);
        return $cache[$name];
    }

    // Append the new folder after existing top-level folders.
    $top = get_terms(array(
        'taxonomy'   => $taxonomy,
        'hide_empty' => false,
        'parent'     => 0,
        'fields'     => 'ids',
    ));
    $position = is_array($top) ? count($top) : 0;

    $created = wp_insert_term($name, $taxonomy, array('parent' => 0));
    if (is_wp_error($created) || empty($created['term_id'])) {
        $cache[$name] = 0;
        return 0;
    }

    add_term_meta((int) $created['term_id'], 'happyfiles_position', $position, true);

    $cache[$name] = (int) $created['term_id'];
    return $cache[$name];
}


/**
 * File a generated page into a HappyFiles folder (created on demand).
 *
 * @param int    $post_id     Page id.
 * @param string $folder_name Target folder, e.g. 'Services' / 'Supportings'.
 * @return bool True when assigned; false on safe no-op (HappyFiles unavailable).
 */
function mdbb_happyfiles_assign_page($post_id, $folder_name)
{
    $post_id = (int) $post_id;
    $taxonomy = mdbb_happyfiles_pages_taxonomy();
    if ($taxonomy === '' || $post_id <= 0) {
        return false;
    }

    $term_id = mdbb_happyfiles_get_folder($folder_name);
    if ($term_id <= 0) {
        return false;
    }

    // Replace (not append) so a page lives in exactly one generated folder.
    $result = wp_set_object_terms($post_id, array($term_id), $taxonomy, false);
    return !is_wp_error($result);
}
