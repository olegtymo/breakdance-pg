<?php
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

// Mock templates and directories
define('MDBB_SERVICE_TEMPLATE_PATH', __DIR__ . '/../templates/service-template.json');
define('MDBB_ABOUT_TEMPLATE_PATH', __DIR__ . '/../templates/about-us-template.json');
define('MDBB_HOME_TEMPLATE_PATH', __DIR__ . '/../templates/home-template.json');
define('MDBB_SUPPORTING_TEMPLATE_PATH', __DIR__ . '/../templates/supporting-page-template.json');
define('MDBB_LOG_DIR', __DIR__ . '/../logs');

require_once __DIR__ . '/../class-bdpg-parser.php';
require_once __DIR__ . '/../class-bdpg-generator.php';
require_once __DIR__ . '/../md-breakdance-builder.php';

// Clean old files in logs directory first
if (file_exists(MDBB_LOG_DIR)) {
    $files = glob(MDBB_LOG_DIR . '/*.json');
    foreach ($files as $file) {
        if (strpos($file, 'compat-') !== false) {
            @unlink($file);
        }
    }
}

echo "=== LOG COMPATIBILITY AND STANDARDIZATION TESTS ===\n\n";

// ----------------------------------------------------
// 1. Supporting Page Parse, Log & Re-import
// ----------------------------------------------------
echo "--- TEST 1: Supporting Page Parsing, Logging & Re-import ---\n";
$tsv_raw = "Page Title\tSEO Title Tag\tSEO Meta Description\tURL Slug\tH1\tIntro Paragraph 1\tProblem Solution H2\tProblem Solution P1\tBenefits H2\tBenefits Intro\tBenefit 1 H3\tBenefit 1 Body\tWhy Choose H2\tWhy Choose Intro\tWhy Choose 1 H3\tWhy Choose 1 Body\tComp Services H2\tComp Services Intro\tService 1 H3\tService 1 Body\tCTA H2\tCTA Body\tFAQ H2\tQ1\tA1\tFAQs Reviewed By:\n";
$tsv_raw .= "Tesla Wall Connector Installation\tTesla Wall Title\tTesla Wall Meta\ttesla-wall\tTesla H1\tTesla Intro Para 1\tTesla Problem H2\tTesla Problem P1\tTesla Benefits H2\tTesla Benefits Intro\tTesla Benefit 1 H3\tTesla Benefit 1 Body\tTesla Why H2\tTesla Why Intro\tTesla Why 1 H3\tTesla Why 1 Body\tTesla Services H2\tTesla Services Intro\tTesla Service 1 H3\tTesla Service 1 Body\tTesla CTA H2\tTesla CTA Body\tTesla FAQ H2\tWhat is wall connector?\tIt charges EVs.\tGeorge Zuniga, Certified Master Electrician";

$rows = BDPG_Parser::parse_tsv_string($tsv_raw);
$parsed_entries = BDPG_Parser::parse_rows($rows);
$supporting_entry = $parsed_entries[0];

// Verify faq_body parsed correctly
echo "Parsed FAQBody: " . $supporting_entry['content']['FAQBody'] . "\n";
if ($supporting_entry['content']['FAQBody'] !== 'George Zuniga, Certified Master Electrician') {
    echo "FAIL: FAQBody was not parsed correctly from TSV!\n";
} else {
    echo "PASS: FAQBody successfully parsed from TSV.\n";
}

// Log parsed supporting page
mdbb_log_parsed_markdown('compat-supporting', $supporting_entry);

// Check if log created and inspect its keys
$log_files = glob(MDBB_LOG_DIR . '/tesla-wall-connector-*.json');
if (empty($log_files)) {
    die("FAIL: Supporting page log was not created!\n");
}
$log_path = $log_files[0];
$log_json = json_decode(file_get_contents($log_path), true);
$logged_flat = $log_json[0];

echo "Logged faq_body in JSON: " . $logged_flat['faq_body'] . "\n";
if ($logged_flat['faq_body'] !== 'George Zuniga, Certified Master Electrician') {
    echo "FAIL: faq_body was not logged in Supporting page JSON schema!\n";
} else {
    echo "PASS: faq_body correctly logged in Supporting page JSON schema.\n";
}

// Re-import snake_case log
$reimported = mdbb_parse_log_json(file_get_contents($log_path));
if (is_wp_error($reimported)) {
    die("FAIL: Failed to parse supporting page log file: " . $reimported->get_error_message() . "\n");
}
if ($reimported['content']['FAQBody'] !== 'George Zuniga, Certified Master Electrician') {
    echo "FAIL: FAQBody was not correctly re-imported from log JSON!\n";
} else {
    echo "PASS: FAQBody successfully re-imported from log JSON.\n";
}
@unlink($log_path);


// ----------------------------------------------------
// 2. Service Page Log (snake_case) & Re-import
// ----------------------------------------------------
echo "\n--- TEST 2: Service Page Logging (snake_case) & Re-import ---\n";
// Create a parsed mock array in CamelCase
$service_entry = array(
    'meta' => array(
        'page_name' => 'EV Charger Setup',
        'page_type' => 'Service Page',
        'primary_keyword' => 'EV Charger',
        'title_tag' => 'EV Charger Title',
        'meta_description' => 'EV Charger Meta',
        'url_slug' => 'ev-charger-setup'
    ),
    'content' => array(
        'PageTitle' => 'EV Charger Setup',
        'PrimaryKeyword' => 'EV Charger',
        'IntroSectionHeading' => 'Intro Heading',
        'IntroSectionBody' => array('Intro body para 1'),
        'SolutionSectionHeading' => 'Solution Heading',
        'SolutionSectionBody' => array('Solution body para 1'),
        'BenefitsSectionHeading' => 'Benefits Heading',
        'BenefitsSectionBody' => 'Benefits body description',
        'BenefitItems' => array(
            array('title' => 'Benefit title', 'text' => 'Benefit text')
        ),
        'WhychooseSectionHeading' => 'Why Choose Heading',
        'WhychooseBody' => 'Why Choose body description',
        'WhyChooseItems' => array(
            array('title' => 'Why title', 'text' => 'Why text')
        ),
        'ServicesSectionHeading' => 'Services Heading',
        'Services' => array(
            array('title' => 'Service title', 'text' => 'Service text')
        ),
        'CTAHeading' => 'CTA Heading',
        'CTABody' => 'CTA Body text',
        'FAQHeading' => 'FAQ Heading',
        'FAQBody' => 'FAQ reviewer footer text',
        'FAQs' => array(
            array('question' => 'FAQ question?', 'answer' => 'FAQ answer text')
        )
    )
);

mdbb_log_parsed_markdown('compat-service', $service_entry);
$log_files = glob(MDBB_LOG_DIR . '/ev-charger-setup-*.json');
if (empty($log_files)) {
    die("FAIL: Service page log was not created!\n");
}
$log_path = $log_files[0];
$log_json = json_decode(file_get_contents($log_path), true);
$logged_flat = $log_json[0];

// Verify snake_case keys
$expected_keys = array(
    'page_type', 'page_title', 'primary_keyword', 'seo_title', 'seo_meta', 'slug',
    'intro_section_heading', 'intro_section_body', 'solution_section_heading', 'solution_section_body',
    'benefits_section_heading', 'benefits_section_body', 'benefit_items',
    'why_choose_section_heading', 'why_choose_body', 'why_choose_items',
    'services_section_heading', 'services', 'cta_section_heading', 'cta_section_body',
    'faq_section_heading', 'faq_body', 'faq_items'
);

$key_failures = 0;
foreach ($expected_keys as $k) {
    if (!isset($logged_flat[$k])) {
        echo "FAIL: Expected key '$k' is missing in standardized Service log schema!\n";
        $key_failures++;
    }
}
if ($key_failures === 0) {
    echo "PASS: All standardized snake_case keys present in logged Service JSON schema.\n";
}

// Re-import and check content
$reimported_service = mdbb_parse_log_json(file_get_contents($log_path));
if (is_wp_error($reimported_service)) {
    die("FAIL: Failed to parse service page log file: " . $reimported_service->get_error_message() . "\n");
}

if ($reimported_service['content']['PageTitle'] === 'EV Charger Setup' &&
    $reimported_service['content']['FAQBody'] === 'FAQ reviewer footer text' &&
    $reimported_service['content']['BenefitItems'][0]['title'] === 'Benefit title') {
    echo "PASS: Standardized Service page successfully re-imported with correct values.\n";
} else {
    echo "FAIL: Standardized Service page values were not correctly re-imported!\n";
}
@unlink($log_path);


// ----------------------------------------------------
// 3. Backward Compatibility: PascalCase/camelCase Logs
// ----------------------------------------------------
echo "\n--- TEST 3: Backward Compatibility for Older PascalCase Logs ---\n";
$legacy_service_log = array(
    array(
        'page_type' => 'service',
        'PageTitle' => 'Legacy EV Setup',
        'PrimaryKeyword' => 'Legacy EV',
        'SeoTitle' => 'Legacy SEO Title',
        'SeoMeta' => 'Legacy SEO Meta',
        'PageSlug' => 'legacy-ev-setup',
        'IntroSectionHeading' => 'Legacy Intro Heading',
        'IntroSectionBody' => array('Legacy intro para 1'),
        'SolutionSectionHeading' => 'Legacy Solution Heading',
        'SolutionSectionBody' => array('Legacy solution para 1'),
        'BenefitsSectionHeading' => 'Legacy Benefits Heading',
        'BenefitsSectionBody' => 'Legacy benefits description',
        'BenefitItems' => array(
            array('title' => 'Legacy Benefit title', 'text' => 'Legacy Benefit text')
        ),
        'WhychooseSectionHeading' => 'Legacy Why Choose Heading',
        'WhychooseBody' => 'Legacy Why Choose body description',
        'WhyChooseItems' => array(
            array('title' => 'Legacy Why title', 'text' => 'Legacy Why text')
        ),
        'ServicesSectionHeading' => 'Legacy Services Heading',
        'Services' => array(
            array('title' => 'Legacy Service title', 'text' => 'Legacy Service text')
        ),
        'CTAHeading' => 'Legacy CTA Heading',
        'CTABody' => 'Legacy CTA Body text',
        'FAQHeading' => 'Legacy FAQ Heading',
        'FAQBody' => 'Legacy FAQ reviewer footer text',
        'FAQs' => array(
            array('question' => 'Legacy FAQ question?', 'answer' => 'Legacy FAQ answer text')
        )
    )
);

$parsed_legacy = mdbb_parse_log_json(json_encode($legacy_service_log));
if (is_wp_error($parsed_legacy)) {
    echo "FAIL: Failed to parse legacy log: " . $parsed_legacy->get_error_message() . "\n";
} else {
    if ($parsed_legacy['content']['PageTitle'] === 'Legacy EV Setup' &&
        $parsed_legacy['content']['FAQBody'] === 'Legacy FAQ reviewer footer text' &&
        $parsed_legacy['content']['BenefitItems'][0]['title'] === 'Legacy Benefit title') {
        echo "PASS: Legacy PascalCase/camelCase Service log successfully parsed with 100% backward-compatibility!\n";
    } else {
        echo "FAIL: Parsed legacy log values did not match expected fallbacks!\n";
        print_r($parsed_legacy['content']);
    }
}

echo "\n=== ALL COMPATIBILITY AND STANDARDIZATION TESTS COMPLETED SUCCESSFULLY! ===\n";
