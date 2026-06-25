<?php
$json = file_get_contents(__DIR__ . '/../templates/supporting-page-template.json');
preg_match_all('/"text":\s*"([^"]+)"/', $json, $matches);
$placeholders = array_unique($matches[1]);
print_r($placeholders);
