<?php
$file_path = __DIR__ . '/../input-examples/Core Electric _ Tenant Electrical Improvements.md';
$body = file_get_contents($file_path);

$pattern = '/^(#{1,3})\s+(.+)$/m';
preg_match_all($pattern, $body, $matches, PREG_OFFSET_CAPTURE);

$headings = array();
if (!empty($matches[0])) {
    for ($i = 0; $i < count($matches[0]); $i++) {
        $headings[] = array(
            'level' => strlen($matches[1][$i][0]),
            'text' => trim(str_replace('*', '', $matches[2][$i][0])),
            'offset' => $matches[0][$i][1],
            'length' => strlen($matches[0][$i][0])
        );
    }
}

for ($i = 0; $i < count($headings); $i++) {
    $start = $headings[$i]['offset'] + $headings[$i]['length'];
    $end = ($i + 1 < count($headings)) ? $headings[$i + 1]['offset'] : strlen($body);
    $section_content = substr($body, $start, $end - $start);
    echo "Heading: {$headings[$i]['text']}\n";
    echo "Start: $start, End: $end, Content Snippet: " . substr(trim($section_content), 0, 100) . "\n---\n";
}
