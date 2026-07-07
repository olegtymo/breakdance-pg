<?php
if (!defined('ABSPATH')) {
    exit;
}

class BDPG_Parser
{
    /**
     * Parse uploaded file content into a unified structured array of page data.
     *
     * @param string $file_path Path to the uploaded file.
     * @param string $filename  Original filename.
     * @param string $format    File format ('xlsx', 'tsv', 'json').
     * @return array|WP_Error   Array of parsed pages, or WP_Error.
     */
    public static function parse($file_path, $filename, $format)
    {
        if ($format === 'xlsx') {
            return self::parse_xlsx($file_path);
        } elseif ($format === 'tsv') {
            return self::parse_tsv($file_path);
        }
        return new WP_Error('unsupported_format', 'Unsupported file format.');
    }

    /**
     * Parse XLSX format.
     */
    private static function parse_xlsx($file_path)
    {
        if (!class_exists('\PhpOffice\PhpSpreadsheet\IOFactory')) {
            return new WP_Error(
                'missing_phpspreadsheet',
                'The \PhpOffice\PhpSpreadsheet library is not loaded. Please ensure it is installed to parse XLSX files.'
            );
        }

        try {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file_path);
            $worksheet = $spreadsheet->getActiveSheet();
            $rows = array();
            foreach ($worksheet->getRowIterator() as $row) {
                $cellIterator = $row->getCellIterator();
                $cellIterator->setIterateOnlyExistingCells(FALSE);
                $rowData = array();
                foreach ($cellIterator as $cell) {
                    $rowData[] = $cell->getValue();
                }
                $rows[] = $rowData;
            }
            return self::parse_rows($rows);
        } catch (Exception $e) {
            return new WP_Error('xlsx_parse_error', 'Error parsing XLSX: ' . $e->getMessage());
        }
    }

    public static function parse_tsv_string($content)
    {
        $rows = array();
        $fp = fopen('php://temp', 'r+');
        if ($fp) {
            fwrite($fp, $content);
            rewind($fp);
            while (($row = fgetcsv($fp, 0, "\t", '"', '\\')) !== false) {
                $rows[] = $row;
            }
            fclose($fp);
        }

        if (empty($rows)) {
            return $rows;
        }

        $header = $rows[0];
        $num_cols = count($header);

        $combined_rows = array($header);
        $current_row = null;

        for ($i = 1; $i < count($rows); $i++) {
            $row = $rows[$i];

            // Skip completely empty rows
            $is_empty = true;
            foreach ($row as $cell) {
                if ($cell !== null && trim((string)$cell) !== '') {
                    $is_empty = false;
                    break;
                }
            }
            if ($is_empty) {
                continue;
            }

            if ($current_row === null) {
                $current_row = $row;
            } else {
                $current_count = count($current_row);
                $first_cell_empty = !isset($row[0]) || trim((string)$row[0]) === '';

                if ($current_count < $num_cols && $first_cell_empty) {
                    // Merge split row!
                    $last_idx = $current_count - 1;
                    $current_row[$last_idx] .= "\n" . (isset($row[0]) ? $row[0] : '');
                    for ($j = 1; $j < count($row); $j++) {
                        $current_row[] = $row[$j];
                    }
                } else {
                    // Pad previous row if it was short
                    if ($current_count < $num_cols) {
                        $current_row = array_pad($current_row, $num_cols, '');
                    }
                    $combined_rows[] = $current_row;
                    $current_row = $row;
                }
            }

            if ($current_row !== null && count($current_row) >= $num_cols) {
                if (count($current_row) > $num_cols) {
                    $current_row = array_slice($current_row, 0, $num_cols);
                }
                $combined_rows[] = $current_row;
                $current_row = null;
            }
        }

        if ($current_row !== null) {
            if (count($current_row) < $num_cols) {
                $current_row = array_pad($current_row, $num_cols, '');
            }
            $combined_rows[] = $current_row;
        }

        return $combined_rows;
    }

    /**
     * Parse TSV format.
     */
    private static function parse_tsv($file_path)
    {
        $content = file_get_contents($file_path);
        if ($content === false) {
            return new WP_Error('read_error', 'Could not read TSV file.');
        }
        $rows = self::parse_tsv_string($content);
        return self::parse_rows($rows);
    }

    /**
     * Parse rows from tabular format (XLSX, TSV).
     */
    public static function parse_rows($rows, $default_page_type = null)
    {
        if (empty($rows)) {
            return new WP_Error('empty_file', 'The file contains no data.');
        }

        $headers = array_map(function ($h) {
            return strtolower(trim((string)$h));
        }, array_shift($rows));

        $pages = array();
        foreach ($rows as $row) {
            // Skip empty rows
            $has_data = false;
            foreach ($row as $cell) {
                if ($cell !== null && trim((string)$cell) !== '') {
                    $has_data = true;
                    break;
                }
            }
            if (!$has_data) {
                continue;
            }

            $raw_data = array();
            foreach ($headers as $index => $header) {
                if ($header !== '') {
                    $raw_data[$header] = isset($row[$index]) ? (string)$row[$index] : '';
                }
            }

            $pages[] = self::normalize_page_data($raw_data, $default_page_type);
        }

        return $pages;
    }

    /**
     * Parse JSON format.
     */
    private static function parse_json($file_path, $filename)
    {
        $content = file_get_contents($file_path);
        if ($content === false) {
            return new WP_Error('read_error', 'Could not read JSON file.');
        }

        $decoded = json_decode($content, true);
        if ($decoded === null) {
            return new WP_Error('invalid_json', 'Invalid JSON payload: ' . json_last_error_msg());
        }

        // Support array of objects or single object
        $items = isset($decoded[0]) && is_array($decoded[0]) ? $decoded : array($decoded);
        $pages = array();

        foreach ($items as $item) {
            // If it's the old log format (which has "meta" and "content"), convert/normalize
            if (isset($item['meta']) && isset($item['content'])) {
                $pages[] = $item;
            } else {
                // If it's a flat format or custom format, map case-insensitively
                $normalized_keys = array();
                foreach ($item as $k => $v) {
                    $normalized_keys[strtolower(trim($k))] = $v;
                }
                $pages[] = self::normalize_page_data($normalized_keys);
            }
        }

        return $pages;
    }

    /**
     * Map case-insensitive raw columns to the unified page-generation schema.
     */
    private static function normalize_page_data($raw, $default_page_type = null)
    {
        $get_val = function ($keys) use ($raw) {
            foreach ((array)$keys as $k) {
                $lk = strtolower($k);
                if (isset($raw[$lk])) {
                    return $raw[$lk];
                }
            }
            return '';
        };

        $page_title = trim((string)$get_val(array('PageTitle', 'page_title', 'title', 'Page Title')));
        $primary_keyword = trim((string)$get_val(array('PrimaryKeyword', 'primary_keyword', 'Primary Keyword')));
        $seo_title = trim((string)$get_val(array('SeoTitle', 'seo_title', 'SEO Title Tag')));
        $seo_meta = trim((string)$get_val(array('SeoMeta', 'seo_meta', 'meta_description', 'SEO Meta Description')));
        $page_slug = trim((string)$get_val(array('PageSlug', 'page_slug', 'slug', 'URL Slug')));

        $page_type = trim((string)$get_val(array('page_type', 'PageType')));
        if (empty($page_type) && !empty($default_page_type)) {
            $page_type = $default_page_type;
        }

        // Auto-detect supporting-page format by checking for unique column headers
        $is_supporting_layout = false;
        foreach (array_keys($raw) as $hdr) {
            if (preg_match('/^benefit\s+\d+\s+h3$/i', $hdr) || preg_match('/^problem\s+solution\s+h2$/i', $hdr)) {
                $is_supporting_layout = true;
                break;
            }
        }

        if ($is_supporting_layout) {
            if (empty($page_type) || stripos($page_type, 'supporting') !== false) {
                return self::normalize_supporting_page_data($raw, false);
            } elseif (stripos($page_type, 'service') !== false) {
                return self::normalize_supporting_page_data($raw, true);
            }
        }

        if (empty($page_type)) {
            if (strcasecmp($page_title, 'home') === 0 || strcasecmp($page_slug, 'home') === 0 || $page_slug === '/') {
                $page_type = 'Home';
            } else {
                $page_type = 'Service Page';
            }
        }

        if (stripos($page_type, 'home') !== false) {
            $page_slug = '/';
        }

        $intro_heading = trim((string)$get_val(array('IntroSectionHeading', 'intro_heading', 'intro_section_heading')));
        $intro_body_raw = trim((string)$get_val(array('IntroSectionBody', 'intro_body', 'intro_section_body')));
        $intro_body = self::split_paragraphs($intro_body_raw);

        $solution_heading = trim((string)$get_val(array('SolutionSectionHeading', 'solution_heading', 'solution_section_heading', 'AdditionalSectionHeading', 'additional_section_heading')));
        $solution_body_raw = trim((string)$get_val(array('SolutionSectionBody', 'solution_body', 'solution_section_body', 'AdditionalSectionBody', 'additional_section_body')));
        $solution_body = self::split_paragraphs($solution_body_raw);

        $benefits_heading = trim((string)$get_val(array('BenefitsSectionHeading', 'benefits_heading', 'benefits_section_heading')));
        $benefits_body = trim((string)$get_val(array('BenefitsSectionBody', 'benefits_body', 'benefits_section_body')));
        $benefits_items_raw = trim((string)$get_val(array('BenefitItems', 'benefit_items')));
        $benefit_items = self::parse_colon_list($benefits_items_raw, 'benefits');

        $whychoose_heading = trim((string)$get_val(array('WhychooseSectionHeading', 'whychoose_heading', 'whychoose_section_heading')));
        $whychoose_body = trim((string)$get_val(array('WhychooseBody', 'whychoose_body')));
        $whychoose_items_raw = trim((string)$get_val(array('WhyChooseItems', 'whychoose_items')));
        $whychoose_items = self::parse_colon_list($whychoose_items_raw, 'whychoose');

        $services_heading = trim((string)$get_val(array('ServicesSectionHeading', 'services_heading', 'services_section_heading')));
        $services_raw = trim((string)$get_val(array('Services', 'services_items', 'services')));
        $services_items = self::parse_colon_list($services_raw, 'service');

        $cta_heading = trim((string)$get_val(array('CTAHeading', 'cta_heading')));
        $cta_body = trim((string)$get_val(array('CTABody', 'cta_body')));

        $faq_heading = trim((string)$get_val(array('FAQHeading', 'faq_heading')));
        // Accept the "Reviewed By" column with or without the trailing colon /
        // "FAQs" prefix — client sheets name it inconsistently.
        $faq_body = trim((string)$get_val(array('FAQs Reviewed By:', 'FAQs Reviewed By', 'Reviewed By:', 'Reviewed By', 'FAQBody', 'faq_body')));
        $faq_title = trim((string)$get_val(array('FAQTitle', 'faq_title')));
        if (empty($faq_title)) {
            $faq_title = $faq_heading;
        }
        $faqs_raw = trim((string)$get_val(array('FAQs', 'faq_items', 'faqs')));
        $faqs = self::parse_faq_list($faqs_raw);

        // Map to structured format required by the core page builder
        $meta = array(
            'page_name' => $page_title,
            'page_type' => $page_type,
            'primary_keyword' => $primary_keyword,
            'title_tag' => $seo_title,
            'meta_description' => $seo_meta,
            'url_slug' => $page_slug
        );

        // Render services HTML fallback for old templates
        $servicesText = '';
        foreach ($services_items as $item) {
            $servicesText .= self::render_service_block($item['title'], array($item['text']));
        }

        $content = array(
            'page_type' => stripos($page_type, 'home') !== false ? 'home' : (stripos($page_type, 'about') !== false ? 'about us' : 'service'),
            'PageTitle' => $page_title,
            'PrimaryKeyword' => $primary_keyword,
            'SeoTitle' => $seo_title,
            'SeoMeta' => $seo_meta,
            'PageSlug' => $page_slug,
            'IntroSectionHeading' => $intro_heading,
            'IntroSectionBody' => $intro_body,
            'SolutionSectionHeading' => $solution_heading,
            'SolutionSectionBody' => $solution_body,
            'BenefitsSectionHeading' => $benefits_heading,
            'BenefitsSectionBody' => $benefits_body,
            'BenefitItems' => $benefit_items,
            'WhychooseSectionHeading' => $whychoose_heading,
            'WhychooseBody' => $whychoose_body,
            'WhyChooseItems' => $whychoose_items,
            'ServicesSectionHeading' => $services_heading,
            'Services' => $services_items,
            'CTAHeading' => $cta_heading,
            'CTABody' => $cta_body,
            'FAQHeading' => $faq_heading,
            'FAQBody' => $faq_body,
            'FAQTitle' => $faq_title,
            'FAQs' => $faqs,

            // Old fields fallback
            'introTitle' => $page_title,
            'introText' => implode("\n\n", $intro_body),
            'benefitsTitle' => $benefits_heading,
            'benefitsText' => $benefits_body,
            'benefitsItems' => $benefit_items,
            'whychooseTitle' => $whychoose_heading,
            'whychooseText' => $whychoose_body,
            'whychooseItems' => $whychoose_items,
            'servicesTitle' => $services_heading,
            'servicesText' => $servicesText,
            'faqTitle' => $faq_title,
            'faqItems' => $faqs,
            'faqText' => $faq_body,
            'ctaTitle' => $cta_heading,
            'ctaText' => $cta_body
        );

        // Populate new home page specific keys case-insensitively if present
        $home_keys = array(
            'HeroHeading', 'HeroBody', 'WelcomeHeading', 'WelcomeBody', 'ReviewsHeading', 'ReviewsBody',
            'ServicesSectionHeading', 'LocationsHeading', 'LocationsBody', 'GeneralSeoHeading',
            'GeneralSeoBody', 'WhyChooseSectionHeading', 'WhyChooseBody', 'FAQHeading',
            'FAQBody', 'CTAHeading', 'CTABody'
        );
        foreach ($home_keys as $hk) {
            $val = $get_val($hk);
            if ($val !== '') {
                $content[$hk] = $val;
                // Add fallbacks to old fields as well
                if ($hk === 'HeroHeading') { $content['heroTitle'] = $val; }
                if ($hk === 'HeroBody') { $content['heroText'] = $val; }
                if ($hk === 'WelcomeHeading') { $content['welcomeTitle'] = $val; }
                if ($hk === 'WelcomeBody') { $content['welcomeText'] = $val; }
                if ($hk === 'ReviewsHeading') { $content['reviewsTitle'] = $val; }
                if ($hk === 'ReviewsBody') { $content['reviewsText'] = $val; }
                if ($hk === 'ServicesSectionHeading') { $content['serviceboxesTitle'] = $val; }
                if ($hk === 'LocationsHeading') { $content['locationsTitle'] = $val; }
                if ($hk === 'LocationsBody') { $content['locationsText'] = $val; }
                if ($hk === 'WhyChooseSectionHeading') { $content['whychooseTitle'] = $val; }
                if ($hk === 'WhyChooseBody') { $content['whychooseText'] = $val; }
                if ($hk === 'FAQHeading') { $content['faqTitle'] = $val; }
                if ($hk === 'FAQBody') { $content['faqText'] = $val; }
                if ($hk === 'CTAHeading') { $content['ctaTitle'] = $val; }
                if ($hk === 'CTABody') { $content['ctaText'] = $val; }
            }
        }
        if (!empty($content['GeneralSeoBody'])) {
            $seoHeadingHtml = !empty($content['GeneralSeoHeading']) ? '<h2>' . esc_html($content['GeneralSeoHeading']) . '</h2>' : '';
            $seoBodyHtml = '';
            $paragraphs = self::split_paragraphs($content['GeneralSeoBody']);
            foreach ($paragraphs as $p) {
                $seoBodyHtml .= '<p>' . esc_html($p) . '</p>';
            }
            $content['generalseoText'] = $seoHeadingHtml . $seoBodyHtml;
        }

        return array(
            'meta' => $meta,
            'content' => $content
        );
    }

    /**
     * Normalize supporting-page TSV data with numbered repeating fields.
     *
     * Handles columns like: Benefit 1 H3, Benefit 1 Body, ..., Benefit N H3, Benefit N Body
     * Why Choose 1 H3, Why Choose 1 Body, ..., Service 1 H3, Service 1 Body, ...
     * Q1, A1, Q2, A2, ...
     */
    private static function normalize_supporting_page_data($raw, $is_service_page = false)
    {
        $get_val = function ($keys) use ($raw) {
            foreach ((array)$keys as $k) {
                $lk = strtolower($k);
                if (isset($raw[$lk]) && trim((string)$raw[$lk]) !== '') {
                    return $raw[$lk];
                }
            }
            return '';
        };

        // Simple fields
        $page_title = trim((string)$get_val(array('Page Title', 'PageTitle', 'page_title', 'title')));
        $primary_keyword = trim((string)$get_val(array('PrimaryKeyword', 'primary_keyword', 'Primary Keyword')));
        if (empty($primary_keyword)) {
            $primary_keyword = $page_title;
        }
        $seo_title = trim((string)$get_val(array('SEO Title Tag', 'SeoTitle', 'seo_title')));
        $seo_meta = trim((string)$get_val(array('SEO Meta Description', 'SeoMeta', 'seo_meta', 'meta_description')));
        $page_slug = trim((string)$get_val(array('URL Slug', 'PageSlug', 'page_slug', 'slug')));
        $h1 = trim((string)$get_val(array('H1', 'IntroSectionHeading', 'intro_heading')));
        if (empty($h1)) {
            $h1 = $page_title;
        }

        // Intro paragraphs (numbered: Intro Paragraph 1, Intro Paragraph 2, ...)
        $intro_paragraphs = array();
        for ($i = 1; $i <= 20; $i++) {
            $val = trim((string)$get_val(array('Intro Paragraph ' . $i)));
            if ($val !== '') {
                $intro_paragraphs[] = $val;
            }
        }

        // Problem/Solution section
        $solution_heading = trim((string)$get_val(array('Problem Solution H2', 'SolutionSectionHeading', 'solution_heading')));
        $solution_paragraphs = array();
        for ($i = 1; $i <= 20; $i++) {
            $val = trim((string)$get_val(array('Problem Solution P' . $i)));
            if ($val !== '') {
                $solution_paragraphs[] = $val;
            }
        }

        // Benefits section
        $benefits_heading = trim((string)$get_val(array('Benefits H2', 'BenefitsSectionHeading', 'benefits_heading')));
        $benefits_body = trim((string)$get_val(array('Benefits Intro', 'BenefitsSectionBody', 'benefits_body')));

        // Dynamic Benefit items: Benefit 1 H3, Benefit 1 Body, ..., Benefit N H3, Benefit N Body
        $benefit_items = array();
        for ($i = 1; $i <= 50; $i++) {
            $title = trim((string)$get_val(array('Benefit ' . $i . ' H3')));
            $text = trim((string)$get_val(array('Benefit ' . $i . ' Body')));
            if ($title === '' && $text === '') {
                break;
            }
            $benefit_items[] = array(
                'title' => $title,
                'text' => $text,
                'benefitsItemTitle' => $title,
                'benefitsItemText' => $text
            );
        }

        // Why Choose section
        $whychoose_heading = trim((string)$get_val(array('Why Choose H2', 'WhychooseSectionHeading', 'whychoose_heading')));
        $whychoose_body = trim((string)$get_val(array('Why Choose Intro', 'WhychooseBody', 'whychoose_body')));

        // Dynamic Why Choose items: Why Choose 1 H3, Why Choose 1 Body, ...
        $whychoose_items = array();
        for ($i = 1; $i <= 50; $i++) {
            $title = trim((string)$get_val(array('Why Choose ' . $i . ' H3')));
            $text = trim((string)$get_val(array('Why Choose ' . $i . ' Body')));
            if ($title === '' && $text === '') {
                break;
            }
            $whychoose_items[] = array(
                'title' => $title,
                'text' => $text,
                'WhyChooseItemHeading' => $title,
                'WhyChooseItemBody' => $text,
                'whychooseItemTitle' => $title,
                'whychooseItemText' => $text
            );
        }

        // Comprehensive Services section
        $services_heading = trim((string)$get_val(array('Comp Services H2', 'ServicesSectionHeading', 'services_heading')));
        $services_body = trim((string)$get_val(array('Comp Services Intro', 'ServicesSectionBody', 'services_body')));

        // Dynamic Service items: Service 1 H3, Service 1 Body, ...
        $services_items = array();
        for ($i = 1; $i <= 50; $i++) {
            $title = trim((string)$get_val(array('Service ' . $i . ' H3')));
            $text = trim((string)$get_val(array('Service ' . $i . ' Body')));
            if ($title === '' && $text === '') {
                break;
            }
            $services_items[] = array(
                'title' => $title,
                'text' => $text
            );
        }

        // CTA
        $cta_heading = trim((string)$get_val(array('CTA H2', 'CTAHeading', 'cta_heading')));
        $cta_body = trim((string)$get_val(array('CTA Body', 'CTABody', 'cta_body')));

        // FAQ section
        $faq_heading = trim((string)$get_val(array('FAQ H2', 'FAQHeading', 'faq_heading')));
        // Accept the "Reviewed By" column with or without the trailing colon /
        // "FAQs" prefix — client sheets name it inconsistently.
        $faq_body = trim((string)$get_val(array('FAQs Reviewed By:', 'FAQs Reviewed By', 'Reviewed By:', 'Reviewed By', 'FAQBody', 'faq_body')));

        // Dynamic FAQ items: Q1, A1, Q2, A2, ...
        $faq_items = array();
        for ($i = 1; $i <= 50; $i++) {
            $question = trim((string)$get_val(array('Q' . $i)));
            $answer = trim((string)$get_val(array('A' . $i)));
            if ($question === '' && $answer === '') {
                break;
            }
            $faq_items[] = array(
                'question' => $question,
                'answer' => $answer
            );
        }

        // Render services HTML fallback
        $servicesText = '';
        foreach ($services_items as $item) {
            $servicesText .= self::render_service_block($item['title'], array($item['text']));
        }

        $meta = array(
            'page_name' => $page_title,
            'page_type' => $is_service_page ? 'Service Page' : 'supporting-page',
            'primary_keyword' => $primary_keyword,
            'title_tag' => $seo_title,
            'meta_description' => $seo_meta,
            'url_slug' => $page_slug
        );

        $content = array(
            'page_type' => $is_service_page ? 'service' : 'supporting-page',
            'PageTitle' => $page_title,
            'PrimaryKeyword' => $primary_keyword,
            'SeoTitle' => $seo_title,
            'SeoMeta' => $seo_meta,
            'PageSlug' => $page_slug,
            'IntroSectionHeading' => $h1,
            'IntroSectionBody' => $intro_paragraphs,
            'SolutionSectionHeading' => $solution_heading,
            'SolutionSectionBody' => $solution_paragraphs,
            'BenefitsSectionHeading' => $benefits_heading,
            'BenefitsSectionBody' => $benefits_body,
            'BenefitItems' => $benefit_items,
            'WhychooseSectionHeading' => $whychoose_heading,
            'WhychooseBody' => $whychoose_body,
            'WhyChooseItems' => $whychoose_items,
            'ServicesSectionHeading' => $services_heading,
            'ServicesSectionBody' => $services_body,
            'Services' => $services_items,
            'CTAHeading' => $cta_heading,
            'CTABody' => $cta_body,
            'FAQHeading' => $faq_heading,
            'FAQBody' => $faq_body,
            'FAQTitle' => $faq_heading,
            'FAQs' => $faq_items,

            // Old fields fallback
            'introTitle' => $h1,
            'introText' => implode("\n\n", $intro_paragraphs),
            'benefitsTitle' => $benefits_heading,
            'benefitsText' => $benefits_body,
            'benefitsItems' => $benefit_items,
            'whychooseTitle' => $whychoose_heading,
            'whychooseText' => $whychoose_body,
            'whychooseItems' => $whychoose_items,
            'servicesTitle' => $services_heading,
            'servicesText' => $servicesText,
            'faqTitle' => $faq_heading,
            'faqItems' => $faq_items,
            'faqText' => $faq_body,
            'ctaTitle' => $cta_heading,
            'ctaText' => $cta_body
        );

        return array(
            'meta' => $meta,
            'content' => $content
        );
    }

    /**
     * Split text by double newlines into cleaned paragraphs.
     */
    private static function split_paragraphs($text)
    {
        if (empty($text)) {
            return array();
        }
        $parts = preg_split('/\n\s*\n/', trim($text));
        $clean = array();
        foreach ($parts as $part) {
            $cleaned = trim(preg_replace('/\s+/', ' ', $part));
            if ($cleaned !== '') {
                $clean[] = $cleaned;
            }
        }
        return $clean;
    }

    /**
     * Parse lists split by double newlines and colons.
     */
    private static function parse_colon_list($text, $prefix)
    {
        if (empty($text)) {
            return array();
        }

        // Try to decode JSON first, in case the field was already passed as an array/JSON string
        if (strpos($text, '[') === 0 || strpos($text, '{') === 0) {
            $decoded = json_decode($text, true);
            if (is_array($decoded)) {
                $items = array();
                foreach ($decoded as $item) {
                    $title = isset($item['title']) ? $item['title'] : (isset($item[$prefix . 'ItemTitle']) ? $item[$prefix . 'ItemTitle'] : '');
                    $body = isset($item['text']) ? $item['text'] : (isset($item[$prefix . 'ItemText']) ? $item[$prefix . 'ItemText'] : '');
                    $items[] = array(
                        'title' => $title,
                        'text' => $body,
                        $prefix . 'ItemTitle' => $title,
                        $prefix . 'ItemText' => $body
                    );
                }
                return $items;
            }
        }

        $blocks = preg_split('/\n\s*\n/', trim($text));
        $items = array();
        foreach ($blocks as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }

            // Strip bullet markers if present (e.g. * or - or **Title**)
            $block = preg_replace('/^[\*\-\s]+/', '', $block);

            // Split by first colon
            $parts = explode(':', $block, 2);
            if (count($parts) === 2) {
                // Strip ** around title if present
                $title = trim(preg_replace('/^\*\*|\*\*$/', '', trim($parts[0])));
                $body = trim($parts[1]);
            } else {
                $title = '';
                $body = trim($block);
            }

            $items[] = array(
                'title' => $title,
                'text' => $body,
                $prefix . 'ItemTitle' => $title,
                $prefix . 'ItemText' => $body
            );
        }
        return $items;
    }

    /**
     * Parse FAQs split by double newlines.
     */
    private static function parse_faq_list($text)
    {
        if (empty($text)) {
            return array();
        }

        if (strpos($text, '[') === 0 || strpos($text, '{') === 0) {
            $decoded = json_decode($text, true);
            if (is_array($decoded)) {
                foreach ($decoded as &$item) {
                    if (isset($item['answer'])) {
                        $item['answer'] = function_exists('wp_strip_all_tags') ? wp_strip_all_tags($item['answer']) : strip_tags($item['answer']);
                    }
                }
                unset($item);
                return $decoded;
            }
        }

        $blocks = preg_split('/\n\s*\n/', trim($text));
        $faqs = array();
        foreach ($blocks as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }

            $lines = preg_split('/\r\n|\r|\n/', $block);
            $question = trim(array_shift($lines));
            // Strip any question markdown prefix (e.g. ### or **)
            $question = preg_replace('/^###\s+|^\*\*|\*\*$/', '', $question);
            $answer = implode("\n", $lines);
            
            $answerParagraphs = self::split_paragraphs($answer);
            $answerPlain = implode("\n\n", $answerParagraphs);

            $faqs[] = array(
                'question' => $question,
                'answer' => $answerPlain
            );
        }
        return $faqs;
    }

    private static function render_service_block($title, $paragraphs)
    {
        $html = '<h3>' . esc_html($title) . '</h3>';
        if (!empty($paragraphs)) {
            $html .= '<p>' . esc_html(implode(' ', $paragraphs)) . '</p>';
        }
        return $html;
    }
}
