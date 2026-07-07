# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

**Breakdance PG** (`Plugin Name: Breakdance PG`, currently v7.4.0) is a WordPress admin plugin that batch-generates [Breakdance](https://breakdance.com/) page-builder pages for local-service business sites (HVAC, roofing, etc.). It ingests page content as Markdown / TSV / XLSX, injects it into pre-built Breakdance JSON templates, and writes the result to WordPress posts as `_breakdance_data` post meta.  

It runs **inside WordPress** (Admin → Settings → Breakdance PG). There is no build step, package manager, or framework — it is plain PHP + vanilla JS/CSS loaded directly by WordPress.
 
## Pipeline (the big picture)

```
Markdown / TSV / XLSX input
   → parse (detect page type, normalize to {meta, content})
   → load matching templates/<type>.json (Breakdance tree)
   → inject content into the tree (placeholder substitution + repeater cloning)
   → wp_insert_post + save tree to _breakdance_data post meta
   → write an audit copy to logs/<slug>-<timestamp>.json
```

Generation runs in **3 passes** (`mdbb_handle_generate_pages()` in `includes/generate.php`): (1) create all WP posts and (2) register them in the `mdbb_service_pages` / `mdbb_supporting_pages` options *before* (3) injecting content, so pages can cross-link to each other by slug.

## Code layout

- **`md-breakdance-builder.php`** (~35 lines) — entry point only. Defines `MDBB_*` path constants, `require_once`s the admin file, the two `BDPG_*` classes, and every `includes/*.php` module, then registers the admin hooks. **All procedural logic lives in `includes/`** — add new functions there, not here.
- **`includes/`** — the plugin's procedural logic, split by concern. All files are plain function libraries (no load-time side effects) guarded by `if (!defined('ABSPATH')) exit;`. Load order is irrelevant (functions are lazy-bound):
  - **`markdown-parsers.php`** — positional Markdown/TSV parsers + section helpers. Entry points: `mdbb_parse_markdown()` (dispatcher), `mdbb_parse_home_markdown()`, `mdbb_parse_about_markdown()`, `mdbb_parse_ordered_markdown()`. Output shape: `['meta' => …, 'content' => …]`.
  - **`generate.php`** — `mdbb_handle_generate_pages()`, the multi-pass build invoked from the admin form (the orchestrator described above).
  - **`autolink.php`** — rewrites service mentions in generated HTML into links to the matching service pages (`mdbb_autolink_*`, `mdbb_enrich_*`).
  - **`page-registry.php`** — register/lookup generated pages in the `mdbb_service_pages` / `mdbb_supporting_pages` options, trash existing pages, resolve slug collisions.
  - **`logging.php`** — `mdbb_log_parsed_markdown()` writes the audit JSON to `logs/`; `mdbb_parse_log_json()` re-imports a `logs/*.json` file back into the parsed shape (used by `test_all_log_compatibility.php`; no runtime caller).
  - **`static-pages.php`** — generators for fixed/auxiliary pages (privacy, mobile terms, service areas, sitemap + menu, SEO descriptions, static home).
  - **`helpers.php`** — generic utilities (template loading, text/locations normalization, `mdbb_recursive_replace`, TSV warning keys).
- **`class-bdpg-parser.php`** — `BDPG_Parser`: normalizes **tabular** input (XLSX/TSV). Case-insensitive header → unified schema mapping. Handles numbered repeating fields (e.g. `Benefit 1 H3`, `Q1`/`A1`).
- **`class-bdpg-generator.php`** — `BDPG_Generator`: `apply_content()` injects parsed data into a template tree. Recursively replaces placeholder strings, and **clones repeater prototype nodes** (BenefitItems, WhyChooseItems, Services, FAQs) assigning fresh node IDs / `_parentId`s.
- **`md-breakdance-builder-admin.php`** — admin page rendering, options handling, and all AJAX endpoints. Defines the `mdbb_register_menu` / `mdbb_admin_assets` callbacks the entry file hooks.
- **`admin.js` / `admin.css`** — admin UI: file scanning/type-detection, client-side TSV preview, page-selection checklist, log viewer.
- **`templates/*.json`** — Breakdance page trees with placeholder text nodes, one per page type (`home`, `service`, `about-us`, `supporting-page`, `service-areas`, `sitemap`, `privacy-policy`, `mobile-terms-of-service`). These are large (home is ~330KB); edit with care.
- **`templates/sections/*.json`** — shared section subtrees that act as a single source of truth. At generation, `BDPG_Generator::inject_shared_section()` (called from `apply_content()`) replaces the matching inline section in each page tree with a re-id'd clone of the shared file, so one edit propagates to all page types. Currently `why-choose.json` (matched by friendlyName `/why\s*choose/i`) is shared across Home/Service/Supporting. Missing file → pages keep their inline section.
- **`logs/*.json`** — timestamped audit output of each generated page (parser-normalized form). Safe to clear (admin UI "clear logs" / Hard Reset does this).
- **`scratch/*.php`** — standalone dev test scripts (see below).
- **`input-examples/`** — sample input files used by scratch tests (note: some, e.g. the "Core Electric" sample, are not committed, so parts of `validate_plugin_changes.php` report missing-file warnings).

## Page types

`home`, `about-us`, `service` (one per service, e.g. furnace-installation), `supporting-page` (numbered repeating sections), plus static `service-areas`, `sitemap`, `privacy-policy`, `mobile-terms-of-service`. Type is auto-detected from filename / metadata. Each type has a matching template JSON and `MDBB_*_TEMPLATE_PATH` constant.

## Conventions

- **`mdbb_`** prefix — all WordPress hooks, functions, and `wp_option` keys (`mdbb_service_pages`, `mdbb_supporting_pages`, `mdbb_phone_number`, `mdbb_button_text`, `mdbb_locations_raw`, `mdbb_home_cta_*`, etc.).
- **`BDPG`** / **`bdpg`** — the two reusable classes and their filenames.
- **`MDBB_*`** — `define()`d path constants (template paths, `MDBB_LOG_DIR`).
- Home/About Markdown is parsed **positionally** — sections are split on `---` separator lines by *order*, not by heading keywords, so arbitrary client wording is accepted. Preserve section order if editing those parsers.
- Template placeholders are matched by exact node text (e.g. `IntroSectionBody`, `BenefitItemHeading`). Renaming a placeholder requires updating both the template JSON and the generator's replacement map.

## Running & testing

This is a WordPress plugin: to exercise the full pipeline, activate it in a WP install and use Admin → Settings → Breakdance PG.

The `scratch/` scripts are **plain PHP CLI** tests that **mock the WordPress API** (they `define`/`function_exists`-stub `add_action`, `get_option`, `plugin_dir_path`, etc.) — they do **not** load WordPress. Run them directly:

```bash
php scratch/validate_plugin_changes.php       # validates parser/generator after changes
php scratch/test_all_log_compatibility.php    # checks every logs/*.json still parses
php scratch/test_md_parser.php                # inspects Markdown heading structure
php scratch/test_foothills_asphalt_parsers.php # multi-file parse integration check
```

Run the relevant scratch test after changing parser or generator logic — it's the fastest feedback loop without a WP boot.

## Key AJAX actions (admin.js ↔ PHP)

`mdbb_get_header_grid_json`, `mdbb_get_header_services_json`, `mdbb_check_existing_pages`, `mdbb_ajax_get_log_json`, `mdbb_ajax_clear_all_logs`, `mdbb_ajax_get_existing_pages`, `mdbb_ajax_update_sitemap_menu`, `mdbb_ajax_search_icons` (all registered as `wp_ajax_*` in `md-breakdance-builder-admin.php`).
