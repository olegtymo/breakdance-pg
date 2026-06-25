<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (!defined('ABSPATH')) {
    define('ABSPATH', true);
}

// Mock WordPress functions if they aren't already defined
if (!function_exists('add_action')) {
    function add_action($hook, $callback) {}
}
if (!function_exists('plugin_dir_path')) {
    function plugin_dir_path($file) { return dirname($file) . '/'; }
}
if (!function_exists('plugin_dir_url')) {
    function plugin_dir_url($file) { return 'http://localhost/'; }
}
if (!function_exists('get_option')) {
    function get_option($option, $default = false) { return $default; }
}
if (!function_exists('update_option')) {
    function update_option($option, $value) { return true; }
}
if (!function_exists('wp_mkdir_p')) {
    function wp_mkdir_p($path) { return true; }
}
if (!function_exists('wp_json_encode')) {
    function wp_json_encode($data, $options = 0) { return json_encode($data, $options); }
}
if (!function_exists('get_post_meta')) {
    function get_post_meta($post_id, $key, $single = false) { return ''; }
}
if (!function_exists('update_post_meta')) {
    function update_post_meta($post_id, $key, $value) { return true; }
}
if (!function_exists('wp_insert_post')) {
    function wp_insert_post($postarr, $wp_error = false) { return 1; }
}
if (!function_exists('wp_trash_post')) {
    function wp_trash_post($post_id) { return true; }
}
if (!function_exists('wp_slash')) {
    function wp_slash($str) { return $str; }
}
if (!function_exists('esc_html')) {
    function esc_html($text) { return htmlspecialchars($text); }
}
if (!function_exists('esc_url_raw')) {
    function esc_url_raw($text) { return $text; }
}
if (!function_exists('esc_url')) {
    function esc_url($text) { return $text; }
}
if (!function_exists('sanitize_title')) {
    function sanitize_title($title) {
        return strtolower(preg_replace('/[^A-Za-z0-9-]+/', '-', $title));
    }
}
if (!function_exists('sanitize_key')) {
    function sanitize_key($key) { return $key; }
}
if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($text) { return trim($text); }
}
if (!function_exists('sanitize_textarea_field')) {
    function sanitize_textarea_field($text) { return trim($text); }
}
if (!function_exists('sanitize_email')) {
    function sanitize_email($email) { return trim($email); }
}
if (!function_exists('is_wp_error')) {
    function is_wp_error($thing) { return false; }
}
if (!class_exists('WP_Query')) {
    class WP_Query { public $posts = array(); }
}

if (!defined('MDBB_SERVICE_TEMPLATE_PATH')) {
    define('MDBB_SERVICE_TEMPLATE_PATH', __DIR__ . '/../templates/service-template.json');
}
if (!defined('MDBB_ABOUT_TEMPLATE_PATH')) {
    define('MDBB_ABOUT_TEMPLATE_PATH', __DIR__ . '/../templates/about-us-template.json');
}
if (!defined('MDBB_HOME_TEMPLATE_PATH')) {
    define('MDBB_HOME_TEMPLATE_PATH', __DIR__ . '/../templates/home-template.json');
}
if (!defined('MDBB_SUPPORTING_TEMPLATE_PATH')) {
    define('MDBB_SUPPORTING_TEMPLATE_PATH', __DIR__ . '/../templates/supporting-page-template.json');
}
if (!defined('MDBB_LOG_DIR')) {
    define('MDBB_LOG_DIR', __DIR__ . '/../logs');
}

require_once __DIR__ . '/../class-bdpg-parser.php';
require_once __DIR__ . '/../class-bdpg-generator.php';
require_once __DIR__ . '/../md-breakdance-builder.php';

echo "=== VALIDATING MD PARSING FOR NEW CORE ELECTRIC FORMAT ===\n";
$file_path = __DIR__ . '/../input-examples/Core Electric _ Tenant Electrical Improvements.md';
$content = file_get_contents($file_path);

$parsed = mdbb_parse_markdown($content, basename($file_path));

if (!$parsed || is_wp_error($parsed)) {
    echo "FAIL: Failed to parse Core Electric markdown file!\n";
    exit(1);
}

echo "Meta verification:\n";
echo "Page Name: " . $parsed['meta']['page_name'] . "\n";
echo "Page Type: " . $parsed['meta']['page_type'] . "\n";
echo "Primary Keyword: " . $parsed['meta']['primary_keyword'] . "\n";
echo "Title Tag: " . $parsed['meta']['title_tag'] . "\n";
echo "Meta Description: " . $parsed['meta']['meta_description'] . "\n";
echo "URL Slug: " . $parsed['meta']['url_slug'] . "\n";

if ($parsed['meta']['page_type'] !== 'Service Page') {
    echo "FAIL: Expected 'Service Page' meta page_type.\n";
} else {
    echo "PASS: Meta page_type is 'Service Page'.\n";
}

if ($parsed['meta']['primary_keyword'] !== 'tenant electrical improvements') {
    echo "FAIL: Expected 'tenant electrical improvements' keyword.\n";
} else {
    echo "PASS: Meta primary keyword matches.\n";
}

if ($parsed['meta']['url_slug'] !== 'tenant-electrical-improvements') {
    echo "FAIL: Expected slug 'tenant-electrical-improvements' (got '" . $parsed['meta']['url_slug'] . "').\n";
} else {
    echo "PASS: Meta URL Slug matches.\n";
}

echo "\nContent verification:\n";
echo "Intro Title: " . $parsed['content']['introTitle'] . "\n";
echo "Intro Text (Snippet): " . substr($parsed['content']['introText'], 0, 100) . "...\n";
echo "Solution Heading: " . $parsed['content']['SolutionSectionHeading'] . "\n";
echo "Solution Body (Snippet): " . substr(implode("\n", $parsed['content']['SolutionSectionBody']), 0, 100) . "...\n";

echo "Benefits Heading: " . $parsed['content']['BenefitsSectionHeading'] . "\n";
echo "Benefits Intro: " . $parsed['content']['BenefitsSectionBody'] . "\n";
echo "Benefit Items Count: " . count($parsed['content']['BenefitItems']) . "\n";
if (count($parsed['content']['BenefitItems']) > 0) {
    echo "First Benefit Item: " . $parsed['content']['BenefitItems'][0]['title'] . " -> " . substr($parsed['content']['BenefitItems'][0]['text'], 0, 50) . "...\n";
}

echo "Why Choose Heading: " . $parsed['content']['WhychooseSectionHeading'] . "\n";
echo "Why Choose Intro: " . $parsed['content']['WhychooseBody'] . "\n";
echo "Why Choose Items Count: " . count($parsed['content']['WhyChooseItems']) . "\n";
if (count($parsed['content']['WhyChooseItems']) > 0) {
    echo "First Why Choose Item: " . $parsed['content']['WhyChooseItems'][0]['title'] . " -> " . substr($parsed['content']['WhyChooseItems'][0]['text'], 0, 50) . "...\n";
}

echo "Services Heading: " . $parsed['content']['ServicesSectionHeading'] . "\n";
echo "Services Items Count: " . count($parsed['content']['Services']) . "\n";
if (count($parsed['content']['Services']) > 0) {
    echo "First Service Item: " . $parsed['content']['Services'][0]['title'] . " -> " . substr($parsed['content']['Services'][0]['text'], 0, 50) . "...\n";
}

echo "CTA Heading: " . $parsed['content']['CTAHeading'] . "\n";
echo "CTA Body: " . $parsed['content']['CTABody'] . "\n";

echo "FAQ Heading: " . $parsed['content']['FAQHeading'] . "\n";
echo "FAQ Body: " . $parsed['content']['FAQBody'] . "\n";
echo "FAQ Items Count: " . count($parsed['content']['FAQs']) . "\n";
if (count($parsed['content']['FAQs']) > 0) {
    echo "First FAQ Item: " . $parsed['content']['FAQs'][0]['question'] . " -> " . substr($parsed['content']['FAQs'][0]['answer'], 0, 50) . "...\n";
    echo "Last FAQ Item Answer (Snippet): " . substr(end($parsed['content']['FAQs'])['answer'], -100) . "\n";
}

// Assertions on content counts
if (count($parsed['content']['BenefitItems']) === 5) {
    echo "PASS: Correct benefits count (5).\n";
} else {
    echo "FAIL: Expected 5 benefits, got " . count($parsed['content']['BenefitItems']) . "\n";
}

if (count($parsed['content']['WhyChooseItems']) === 5) {
    echo "PASS: Correct Why Choose items count (5).\n";
} else {
    echo "FAIL: Expected 5 Why Choose items, got " . count($parsed['content']['WhyChooseItems']) . "\n";
}

if (count($parsed['content']['Services']) === 12) {
    echo "PASS: Correct services count (12).\n";
} else {
    echo "FAIL: Expected 12 services, got " . count($parsed['content']['Services']) . "\n";
}

if (count($parsed['content']['FAQs']) === 5) {
    echo "PASS: Correct FAQs count (5).\n";
} else {
    echo "FAIL: Expected 5 FAQs, got " . count($parsed['content']['FAQs']) . "\n";
}

if ($parsed['content']['FAQBody'] === 'FAQs Reviewed By Lee Gibson, Owner and Founder of Core Electric.') {
    echo "PASS: FAQBody holds the reviewer line.\n";
} else {
    echo "FAIL: Expected FAQBody to be 'FAQs Reviewed By Lee Gibson, Owner and Founder of Core Electric.', got: '" . $parsed['content']['FAQBody'] . "'\n";
}


echo "\n=== VALIDATING TSV PARSING FOR VARIANT 2 HEADERS WITH SERVICE PAGE DEFAULT ===\n";

$tsv_cols = "Page Title\tSEO Title Tag\tSEO Meta Description\tURL Slug\tH1\tIntro Paragraph 1\tIntro Paragraph 2\tProblem Solution H2\tProblem Solution P1\tProblem Solution P2\tProblem Solution P3\tProblem Solution P4\tBenefits H2\tBenefits Intro\tBenefit 1 H3\tBenefit 1 Body\tBenefit 2 H3\tBenefit 2 Body\tBenefit 3 H3\tBenefit 3 Body\tBenefit 4 H3\tBenefit 4 Body\tBenefit 5 H3\tBenefit 5 Body\tWhy Choose H2\tWhy Choose Intro\tWhy Choose 1 H3\tWhy Choose 1 Body\tWhy Choose 2 H3\tWhy Choose 2 Body\tWhy Choose 3 H3\tWhy Choose 3 Body\tWhy Choose 4 H3\tWhy Choose 4 Body\tWhy Choose 5 H3\tWhy Choose 5 Body\tComp Services H2\tComp Services Intro\tService 1 H3\tService 1 Body\tService 2 H3\tService 2 Body\tService 3 H3\tService 3 Body\tCTA H2\tCTA Body\tFAQ H2\tQ1\tA1\tQ2\tA2\tQ3\tA3\tQ4\tA4\tQ5\tA5\tFAQs Reviewed By:";
$tsv_row = "TSV Service Page Title\tTSV SEO Title Tag\tTSV SEO Meta Description\ttsv-url-slug\tTSV H1\tTSV Intro P1\tTSV Intro P2\tTSV Problem Solution H2\tTSV Problem Solution P1\tTSV Problem Solution P2\t\t\tTSV Benefits H2\tTSV Benefits Intro\tTSV Benefit 1 H3\tTSV Benefit 1 Body\t\t\t\t\t\t\t\t\tTSV Why Choose H2\tTSV Why Choose Intro\tTSV Why Choose 1 H3\tTSV Why Choose 1 Body\t\t\t\t\t\t\t\t\tTSV Comp Services H2\tTSV Comp Services Intro\tTSV Service 1 H3\tTSV Service 1 Body\t\t\t\t\tTSV CTA H2\tTSV CTA Body\tTSV FAQ H2\tTSV Q1\tTSV A1\t\t\t\t\t\t\t\t\tTSV Reviewed By Signature";

$tsv_content = $tsv_cols . "\n" . $tsv_row;
$rows = BDPG_Parser::parse_tsv_string($tsv_content);
$parsed_tsv = BDPG_Parser::parse_rows($rows, 'service-page');

if (!$parsed_tsv || is_wp_error($parsed_tsv)) {
    echo "FAIL: Failed to parse TSV rows!\n";
    exit(1);
}

$tsv_page = $parsed_tsv[0];

echo "TSV Meta verification:\n";
echo "Page Name: " . $tsv_page['meta']['page_name'] . "\n";
echo "Page Type: " . $tsv_page['meta']['page_type'] . "\n";
echo "Primary Keyword: " . $tsv_page['meta']['primary_keyword'] . "\n";
echo "Title Tag: " . $tsv_page['meta']['title_tag'] . "\n";
echo "Meta Description: " . $tsv_page['meta']['meta_description'] . "\n";
echo "URL Slug: " . $tsv_page['meta']['url_slug'] . "\n";

if ($tsv_page['meta']['page_type'] !== 'Service Page') {
    echo "FAIL: Expected 'Service Page' meta page_type for TSV.\n";
} else {
    echo "PASS: TSV Meta page_type is 'Service Page'.\n";
}

if ($tsv_page['content']['page_type'] !== 'service') {
    echo "FAIL: Expected 'service' content page_type for TSV, got '" . $tsv_page['content']['page_type'] . "'.\n";
} else {
    echo "PASS: TSV Content page_type is 'service'.\n";
}

if ($tsv_page['meta']['primary_keyword'] !== 'TSV Service Page Title') {
    echo "FAIL: Expected primary keyword to fall back to 'TSV Service Page Title', got '" . $tsv_page['meta']['primary_keyword'] . "'.\n";
} else {
    echo "PASS: TSV Meta primary keyword fallback matches.\n";
}

if ($tsv_page['content']['FAQBody'] !== 'TSV Reviewed By Signature') {
    echo "FAIL: Expected FAQBody to be 'TSV Reviewed By Signature', got '" . $tsv_page['content']['FAQBody'] . "'.\n";
} else {
    echo "PASS: TSV Content FAQBody is correct.\n";
}

if (count($tsv_page['content']['BenefitItems']) === 1) {
    echo "PASS: Correct TSV benefits count (1).\n";
} else {
    echo "FAIL: Expected 1 TSV benefits, got " . count($tsv_page['content']['BenefitItems']) . "\n";
}

if (count($tsv_page['content']['FAQs']) === 1) {
    echo "PASS: Correct TSV FAQs count (1).\n";
} else {
    echo "FAIL: Expected 1 TSV FAQs, got " . count($tsv_page['content']['FAQs']) . "\n";
}

echo "\nAll verification checks complete!\n";
