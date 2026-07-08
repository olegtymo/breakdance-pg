<?php
/*
Plugin Name: Breakdance PG
Version: 7.5.0
Author: Easyfish
*/

if (!defined('ABSPATH')) {
    exit;
}

define('MDBB_SERVICE_TEMPLATE_PATH', plugin_dir_path(__FILE__) . 'templates/service-template.json');
define('MDBB_ABOUT_TEMPLATE_PATH', plugin_dir_path(__FILE__) . 'templates/about-us-template.json');
define('MDBB_HOME_TEMPLATE_PATH', plugin_dir_path(__FILE__) . 'templates/home-template.json');
define('MDBB_MOBILE_TERMS_TEMPLATE_PATH', plugin_dir_path(__FILE__) . 'templates/mobile-terms-of-service.json');
define('MDBB_PRIVACY_POLICY_TEMPLATE_PATH', plugin_dir_path(__FILE__) . 'templates/privacy-policy.json');
define('MDBB_SERVICE_AREAS_TEMPLATE_PATH', plugin_dir_path(__FILE__) . 'templates/service-areas.json');
define('MDBB_SITEMAP_TEMPLATE_PATH', plugin_dir_path(__FILE__) . 'templates/sitemap.json');
define('MDBB_SUPPORTING_TEMPLATE_PATH', plugin_dir_path(__FILE__) . 'templates/supporting-page-template.json');
define('MDBB_LOG_DIR', plugin_dir_path(__FILE__) . 'logs');
define('MDBB_SECTIONS_DIR', plugin_dir_path(__FILE__) . 'templates/sections');
if (!defined('MDBB_BREAKDANCE_ICONS_CSV')) {
    $mdbb_plugins_dir = defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : dirname(plugin_dir_path(__FILE__));
    define('MDBB_BREAKDANCE_ICONS_CSV', $mdbb_plugins_dir . '/breakdance/plugin/icons/stock-icons.csv');
}

require_once plugin_dir_path(__FILE__) . 'md-breakdance-builder-admin.php';
require_once plugin_dir_path(__FILE__) . 'class-bdpg-parser.php';
require_once plugin_dir_path(__FILE__) . 'class-bdpg-generator.php';

// ── Feature modules ───────────────────────────────────────────────────────
require_once plugin_dir_path(__FILE__) . 'includes/helpers.php';
require_once plugin_dir_path(__FILE__) . 'includes/upload-intake.php';
require_once plugin_dir_path(__FILE__) . 'includes/icon-library.php';
require_once plugin_dir_path(__FILE__) . 'includes/markdown-parsers.php';
require_once plugin_dir_path(__FILE__) . 'includes/autolink.php';
require_once plugin_dir_path(__FILE__) . 'includes/page-registry.php';
require_once plugin_dir_path(__FILE__) . 'includes/happyfiles.php';
require_once plugin_dir_path(__FILE__) . 'includes/logging.php';
require_once plugin_dir_path(__FILE__) . 'includes/static-pages.php';
require_once plugin_dir_path(__FILE__) . 'includes/generate.php';

add_action('admin_menu', 'mdbb_register_menu');
add_action('admin_enqueue_scripts', 'mdbb_admin_assets');
