<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

define('ABSPATH', true);

// Mock WordPress functions
function add_action($hook, $callback) {}
function plugin_dir_path($file) { return dirname($file) . '/'; }
function plugin_dir_url($file) { return 'http://localhost/'; }
function get_option($option, $default = false) { return $default; }
function update_option($option, $value) { return true; }
function wp_mkdir_p($path) { return true; }
function wp_json_encode($data, $options = 0) { return json_encode($data, $options); }
function get_post_meta($post_id, $key, $single = false) { return ''; }
function update_post_meta($post_id, $key, $value) { return true; }
function wp_insert_post($postarr, $wp_error = false) { return 1; }
function wp_trash_post($post_id) { return true; }
function wp_slash($str) { return $str; }
function esc_html($text) { return htmlspecialchars($text); }
function esc_url_raw($text) { return $text; }
function esc_url($text) { return $text; }
function sanitize_title($title) {
    return strtolower(preg_replace('/[^A-Za-z0-9-]+/', '-', $title));
}
function sanitize_key($key) { return $key; }
function sanitize_text_field($text) { return trim($text); }
function sanitize_textarea_field($text) { return trim($text); }
function sanitize_email($email) { return trim($email); }
function is_wp_error($thing) { return false; }
class WP_Query { public $posts = array(); }

define('MDBB_SERVICE_TEMPLATE_PATH', __DIR__ . '/../templates/service-template.json');
define('MDBB_ABOUT_TEMPLATE_PATH', __DIR__ . '/../templates/about-us-template.json');
define('MDBB_HOME_TEMPLATE_PATH', __DIR__ . '/../templates/home-template.json');
define('MDBB_SUPPORTING_TEMPLATE_PATH', __DIR__ . '/../templates/supporting-page-template.json');
define('MDBB_LOG_DIR', __DIR__ . '/../logs');

require_once __DIR__ . '/../class-bdpg-parser.php';
require_once __DIR__ . '/../class-bdpg-generator.php';
require_once __DIR__ . '/../md-breakdance-builder.php';

// 1. Verify Homepage parsing
echo "=== TESTING HOMEPAGE PARSING ===\n";
$home_md = file_get_contents(__DIR__ . '/../input-examples/Foothills Asphalt _ Homepage.md');

// Temporarily expose the classification variable values
$text = str_replace(array("\r\n", "\r"), "\n", $home_md);
$sections = preg_split('/\n\s*(?:#*\s*)?\-+\s*\n/', $text);
$sections = array_map('trim', $sections);
$sections = array_values(array_filter($sections, function($s) { return $s !== ''; }));

echo "Total sections split in Homepage: " . count($sections) . "\n";
foreach ($sections as $idx => $sec) {
    $first_line = strtok($sec, "\n");
    echo "Section $idx: Heading = " . $first_line . "\n";
}

$home_parsed = mdbb_parse_markdown($home_md, 'Foothills Asphalt _ Homepage.md');

$services = $home_parsed['content']['Services'] ?? array();
$faqs = $home_parsed['content']['FAQs'] ?? array();

echo "Number of Services items parsed: " . count($services) . "\n";
print_r($services);
echo "Number of FAQ items parsed: " . count($faqs) . "\n";

$first_service_title = $services[0]['ServiceHeading'] ?? $services[0]['title'] ?? $services[0]['serviceitemTitle'] ?? '';
$first_faq_question = $faqs[0]['question'] ?? '';

echo "First service item title: " . $first_service_title . "\n";
echo "First FAQ item question: " . $first_faq_question . "\n";

if (strpos(strtolower($first_service_title), 'parking lot maintenance') !== false || strpos(strtolower($first_service_title), 'sealcoating') !== false) {
    echo "FAIL: FAQ questions parsed into Services section!\n";
} elseif ($first_service_title === 'Paving') {
    echo "PASS: Services section parsed correctly (first is Paving).\n";
} else {
    echo "FAIL: Unexpected service item parsed: " . $first_service_title . "\n";
}

if (strpos(strtolower($first_faq_question), 'parking lot maintenance') !== false) {
    echo "PASS: FAQs section parsed correctly.\n";
} else {
    echo "FAIL: Unexpected FAQ question parsed: " . $first_faq_question . "\n";
}

// 2. Verify About Us parsing
echo "\n=== TESTING ABOUT US PARSING ===\n";
$about_md = file_get_contents(__DIR__ . '/../input-examples/Foothills Asphalt _ About Us.md');
$about_parsed = mdbb_parse_markdown($about_md, 'Foothills Asphalt _ About Us.md');

$about_services_heading = $about_parsed['content']['ServicesSectionHeading'] ?? '';
$about_services = $about_parsed['content']['Services'] ?? array();
$about_whychoose_heading = $about_parsed['content']['WhyChooseSectionHeading'] ?? '';
$about_whychoose_body = $about_parsed['content']['WhyChooseBody'] ?? '';
$about_whychoose_items = $about_parsed['content']['WhyChooseItems'] ?? array();

echo "ServicesSectionHeading: " . $about_services_heading . "\n";
echo "Number of Services: " . count($about_services) . "\n";
echo "WhyChooseSectionHeading: " . $about_whychoose_heading . "\n";
echo "WhyChooseBody: " . $about_whychoose_body . "\n";
echo "Number of WhyChooseItems: " . count($about_whychoose_items) . "\n";

if (empty($about_services_heading)) {
    echo "FAIL: ServicesSectionHeading is empty!\n";
} else {
    echo "PASS: ServicesSectionHeading is populated.\n";
}

if (empty($about_services)) {
    echo "FAIL: Services section has no items!\n";
} else {
    echo "PASS: Services items successfully parsed.\n";
}

if (empty($about_whychoose_heading)) {
    echo "FAIL: WhyChooseSectionHeading is empty!\n";
} else {
    echo "PASS: WhyChooseSectionHeading is populated.\n";
}

if (empty($about_whychoose_items)) {
    echo "FAIL: WhyChooseItems is empty!\n";
} else {
    echo "PASS: WhyChooseItems successfully parsed.\n";
}

// 3. Verify Balcony Brothers Homepage parsing
echo "\n=== TESTING BALCONY BROTHERS HOMEPAGE PARSING ===\n";
$bb_md = file_get_contents(__DIR__ . '/../input-examples/Balcony Brothers LLC _ Homepage.md');
$bb_parsed = mdbb_parse_markdown($bb_md, 'Balcony Brothers LLC _ Homepage.md');

$bb_services = $bb_parsed['content']['Services'] ?? array();
$bb_faqs = $bb_parsed['content']['FAQs'] ?? array();

echo "Number of Balcony Brothers Services items: " . count($bb_services) . "\n";
echo "Number of Balcony Brothers FAQs: " . count($bb_faqs) . "\n";

$first_bb_service = $bb_services[0]['ServiceHeading'] ?? '';
if ($first_bb_service === 'Windows') {
    echo "PASS: Balcony Brothers Services section parsed correctly (first is Windows).\n";
} else {
    echo "FAIL: Balcony Brothers first service item was: '" . $first_bb_service . "'\n";
}

$bb_why_heading = $bb_parsed['content']['WhyChooseSectionHeading'] ?? '';
$bb_why_items = $bb_parsed['content']['WhyChooseItems'] ?? array();
echo "WhyChooseSectionHeading: " . $bb_why_heading . "\n";
echo "Number of WhyChooseItems: " . count($bb_why_items) . "\n";

if (empty($bb_why_heading)) {
    echo "FAIL: Balcony Brothers WhyChooseSectionHeading is empty!\n";
} else {
    echo "PASS: Balcony Brothers WhyChooseSectionHeading is populated.\n";
}
if (empty($bb_why_items)) {
    echo "FAIL: Balcony Brothers WhyChooseItems is empty!\n";
} else {
    echo "PASS: Balcony Brothers WhyChooseItems successfully parsed.\n";
}
