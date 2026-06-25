<?php
/**
 * Service autolinking
 *
 * Service cross-linking: rewrites service mentions in generated HTML into links.
 *
 * Part of the Breakdance PG plugin; loaded by md-breakdance-builder.php.
 */
if (!defined('ABSPATH')) {
    exit;
}


function mdbb_get_service_page_url_by_title($title)
{
    $services = get_option('mdbb_service_pages', array());
    if (is_array($services)) {
        foreach ($services as $slug => $info) {
            if (!is_array($info)) {
                continue;
            }
            $name = isset($info['page_name']) ? $info['page_name'] : '';
            $pk = isset($info['primary_keyword']) ? $info['primary_keyword'] : '';
            if (strcasecmp($name, $title) === 0 || strcasecmp($pk, $title) === 0) {
                return isset($info['url']) ? $info['url'] : $slug;
            }
        }
    }
    return '/' . sanitize_title($title) . '/';
}


function mdbb_enrich_service_items_with_links($items)
{
    $out = array();
    $services = mdbb_get_service_pages();
    foreach ($items as $it) {
        $title = isset($it['serviceitemTitle']) ? $it['serviceitemTitle'] : '';
        $desc  = isset($it['serviceitemText']) ? $it['serviceitemText'] : '';
        $link = '#';
        if (is_array($services)) {
            foreach ($services as $slug => $info) {
                if (!is_array($info)) {
                    continue;
                }
                $name = isset($info['page_name']) ? $info['page_name'] : '';
                $pk = isset($info['primary_keyword']) ? $info['primary_keyword'] : '';
                if (strcasecmp($name, $title) === 0 || strcasecmp($pk, $title) === 0) {
                    $link = isset($info['url']) ? $info['url'] : $slug;
                    break;
                }
            }
        }
        $row = array('serviceitemTitle' => $title, 'serviceitemLink' => $link);
        if ($desc !== '') {
            $desc = mdbb_paragraphs_to_html(mdbb_split_paragraphs($desc));
            // Task 1: Link only the specific service title, first occurrence
            $desc = mdbb_autolink_specific_service($desc, $link, $title);
            $row['serviceitemText'] = $desc;
        }
        $out[] = $row;
    }
    return $out;
}


function mdbb_enrich_services_v2_with_links($items)
{
    $out = array();
    $services = mdbb_get_service_pages();
    foreach ($items as $it) {
        $title = isset($it['ServiceHeading']) ? $it['ServiceHeading'] : (isset($it['title']) ? $it['title'] : (isset($it['serviceitemTitle']) ? $it['serviceitemTitle'] : ''));
        $desc  = isset($it['ServiceBody']) ? $it['ServiceBody'] : (isset($it['text']) ? $it['text'] : (isset($it['serviceitemText']) ? $it['serviceitemText'] : ''));
        $link = '#';
        if (is_array($services)) {
            foreach ($services as $slug => $info) {
                if (!is_array($info)) {
                    continue;
                }
                $name = isset($info['page_name']) ? $info['page_name'] : '';
                $pk = isset($info['primary_keyword']) ? $info['primary_keyword'] : '';
                if (strcasecmp($name, $title) === 0 || strcasecmp($pk, $title) === 0) {
                    $link = isset($info['url']) ? $info['url'] : $slug;
                    break;
                }
            }
        }
        $row = array('ServiceHeading' => $title, 'serviceLink' => $link);
        if ($desc !== '') {
            $desc = mdbb_paragraphs_to_html(mdbb_split_paragraphs($desc));
            // Task 1: Link only the specific service title, first occurrence
            $desc = mdbb_autolink_specific_service($desc, $link, $title);
            $row['ServiceBody'] = $desc;
        }
        $out[] = $row;
    }
    return $out;
}


function mdbb_autolink_services($html, $currentSlug)
{
    $services = get_option('mdbb_service_pages', array());
    if (!is_array($services) || empty($services)) {
        return $html;
    }

    $currentSlug = '/' . trim($currentSlug, '/') . '/';

    $entries = array();
    foreach ($services as $slug => $info) {
        if (!is_array($info)) {
            continue;
        }
        if ($slug === $currentSlug) {
            continue;
        }
        $href = isset($info['url']) ? $info['url'] : $slug;
        if (!$href) {
            continue;
        }
        $text = '';
        if (!empty($info['primary_keyword'])) {
            $text = $info['primary_keyword'];
        } elseif (!empty($info['page_name'])) {
            $text = $info['page_name'];
        } else {
            $text = trim(str_replace('-', ' ', trim($slug, '/')));
        }
        $text = trim($text);
        if ($text === '') {
            continue;
        }
        $entries[] = array(
            'text' => $text,
            'href' => $href
        );
    }

    if (empty($entries)) {
        return $html;
    }

    usort($entries, function ($a, $b) {
        return mb_strlen($b['text']) <=> mb_strlen($a['text']);
    });

    $wrapperStart = '<div id="mdbb-root">';
    $wrapperEnd = '</div>';

    libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="utf-8" ?>' . $wrapperStart . $html . $wrapperEnd, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();

    $root = $doc->getElementById('mdbb-root');
    if (!$root) {
        return $html;
    }

    $paragraphs = $root->getElementsByTagName('p');
    $toProcess = array();
    foreach ($paragraphs as $p) {
        $toProcess[] = $p;
    }

    if (empty($toProcess) && $root->hasChildNodes()) {
         // Fallback for when there are no <p> tags (e.g. plain text)
         mdbb_autolink_text_nodes_in($doc, $root, $entries);
    } else {
        foreach ($toProcess as $p) {
            mdbb_autolink_text_nodes_in($doc, $p, $entries);
        }
    }

    $result = '';
    foreach ($root->childNodes as $child) {
        $result .= $doc->saveHTML($child);
    }
    return $result;
}


function mdbb_autolink_text_nodes_in($doc, $node, &$entries)
{
    if (empty($entries)) {
        return;
    }
    if ($node->nodeName === 'a') {
        return;
    }
    if ($node->nodeType === XML_TEXT_NODE) {
        $text = $node->nodeValue;
        $frag = $doc->createDocumentFragment();
        $replaced = false;

        $parts = array(array('text' => $text, 'href' => null));
        
        // Use a copy of entries for iteration to avoid issues while modifying the reference
        $currentEntries = $entries;

        foreach ($currentEntries as $entry) {
            // Check if this entry is still needed (it might have been removed by another recursive call if we were parallel, 
            // but here we are single threaded. However, we should check if it exists in the reference to be safe/consistent)
            $foundInGlobal = false;
            $globalKey = -1;
            foreach ($entries as $k => $e) {
                if ($e['text'] === $entry['text']) {
                    $foundInGlobal = true;
                    $globalKey = $k;
                    break;
                }
            }
            if (!$foundInGlobal) {
                continue;
            }

            $nextParts = array();
            $pattern = '/' . mdbb_regex_quote_words($entry['text']) . '/i';
            $matched_this_entry = false;

            foreach ($parts as $part) {
                if ($part['href'] !== null) {
                    $nextParts[] = $part;
                    continue;
                }
                
                if ($matched_this_entry) {
                    $nextParts[] = $part;
                    continue;
                }

                // Match only the FIRST occurrence
                if (preg_match($pattern, $part['text'], $match, PREG_OFFSET_CAPTURE)) {
                    $pos = $match[0][1];
                    $matchStr = $match[0][0];
                    $matchLen = strlen($matchStr);
                    
                    $before = substr($part['text'], 0, $pos);
                    $after = substr($part['text'], $pos + $matchLen);

                    if ($before !== '') {
                        $nextParts[] = array('text' => $before, 'href' => null);
                    }
                    $nextParts[] = array('text' => $matchStr, 'href' => $entry['href']);
                    if ($after !== '') {
                        $nextParts[] = array('text' => $after, 'href' => null);
                    }
                    
                    $matched_this_entry = true;
                    
                    // Remove from global entries so it is not matched again in the document
                    if ($globalKey !== -1) {
                        unset($entries[$globalKey]);
                    }
                } else {
                    $nextParts[] = $part;
                }
            }
            $parts = $nextParts;
            
            if ($matched_this_entry) {
                $replaced = true;
            }
        }

        if ($replaced) {
            foreach ($parts as $part) {
                if ($part['href'] === null) {
                    if ($part['text'] !== '') {
                        $frag->appendChild($doc->createTextNode($part['text']));
                    }
                } else {
                    $a = $doc->createElement('a');
                    $a->setAttribute('href', $part['href']);
                    $a->appendChild($doc->createTextNode($part['text']));
                    $frag->appendChild($a);
                }
            }
            $node->parentNode->replaceChild($frag, $node);
        }
        return;
    }
    
    if ($node->hasChildNodes()) {
        $children = array();
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }
        foreach ($children as $child) {
            mdbb_autolink_text_nodes_in($doc, $child, $entries);
        }
    }
}


function mdbb_regex_quote_words($text)
{
    $q = preg_quote($text, '/');
    $q = str_replace('\ ', '\s+', $q);
    return '(?<![A-Za-z0-9])' . $q . '(?![A-Za-z0-9])';
}


function mdbb_autolink_specific_service($html, $url, $textToLink)
{
    if (empty($url) || empty($textToLink)) {
        return $html;
    }

    $wrapperStart = '<div id="mdbb-specific-root">';
    $wrapperEnd = '</div>';

    libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="utf-8" ?>' . $wrapperStart . $html . $wrapperEnd, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();

    $root = $doc->getElementById('mdbb-specific-root');
    if (!$root) {
        return $html;
    }

    $replaced = false;
    mdbb_autolink_text_node_once($doc, $root, $textToLink, $url, $replaced);

    $result = '';
    foreach ($root->childNodes as $child) {
        $result .= $doc->saveHTML($child);
    }
    return $result;
}


function mdbb_autolink_text_node_once($doc, $node, $textToLink, $url, &$replaced)
{
    if ($replaced) {
        return;
    }
    if ($node->nodeName === 'a') {
        return;
    }
    if ($node->nodeType === XML_TEXT_NODE) {
        $text = $node->nodeValue;
        $pattern = '/' . mdbb_regex_quote_words($textToLink) . '/i';
        if (preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE)) {
            $frag = $doc->createDocumentFragment();
            $pos = $match[0][1];
            $matchStr = $match[0][0];
            $matchLen = strlen($matchStr);
            
            $before = substr($text, 0, $pos);
            $after = substr($text, $pos + $matchLen);

            if ($before !== '') {
                $frag->appendChild($doc->createTextNode($before));
            }
            $a = $doc->createElement('a');
            $a->setAttribute('href', $url);
            $a->appendChild($doc->createTextNode($matchStr));
            $frag->appendChild($a);
            
            if ($after !== '') {
                $frag->appendChild($doc->createTextNode($after));
            }
            
            $node->parentNode->replaceChild($frag, $node);
            $replaced = true;
        }
        return;
    }
    
    if ($node->hasChildNodes()) {
        $children = array();
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }
        foreach ($children as $child) {
            mdbb_autolink_text_node_once($doc, $child, $textToLink, $url, $replaced);
            if ($replaced) {
                return;
            }
        }
    }
}
