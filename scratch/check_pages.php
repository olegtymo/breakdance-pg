<?php
require_once __DIR__ . '/../../../../wp-load.php';

$all_pages = get_posts(array(
    'post_type' => 'page',
    'post_status' => array('publish', 'pending', 'future', 'private', 'draft'),
    'posts_per_page' => -1,
));

echo "TOTAL PAGES FOUND: " . count($all_pages) . "\n";
foreach ($all_pages as $p) {
    echo "- " . $p->post_title . " (Status: " . $p->post_status . ")\n";
}
