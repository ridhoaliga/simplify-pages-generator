# Code & Theme-File Template Sources

**Date:** 2026-07-27
**Status:** Approved, ready for implementation planning
**Plugin:** Simplify Pages Generator 1.1.0

## Context

SPG generates virtual pages by taking a WordPress page as a template and substituting `{{spg_column}}` placeholders from a CSV or Google Sheet row. Today that template is effectively assumed to be built with Elementor: `setup_virtual_page_query()` overwrites `post_content` with `Elementor\Plugin::$instance->frontend->get_builder_content_for_display()` whenever Elementor is active and returns non-empty output, falling back to the page's own `post_content` otherwise.

That fallback means non-Elementor templates already render. What is missing is any way to *author* a template as code — there is no editor, no theme-file convention, and no way to run a set without a backing WordPress page.

## Goals

- Let a set render from hand-written HTML + Twig instead of a page builder.
- Support two authoring locations: an editor in wp-admin, and a PHP fragment file in the theme.
- Allow a set to run with no backing WordPress page at all.
- Leave every existing Elementor set behaving byte-for-byte as it does today.

## Non-goals

- Executing PHP stored in the database.
- Replacing the theme's layout (header/footer/menu stay).
- A live rendered preview of the template in wp-admin.
- Migrating existing Elementor sets to code.

## Decisions

| # | Decision | Rationale |
|---|---|---|
| 1 | Both an admin code editor **and** a theme file | Editor suits quick work from wp-admin; theme file suits version control |
| 2 | Explicit `Template Source` dropdown per set | Consistent with the existing `Source Type` dropdown; no implicit override magic to debug |
| 3 | Editor content is HTML + Twig + shortcode, **never PHP** | Storing executable PHP in `wp_options` turns any settings-write flaw into RCE; PHP needs are served by the theme-file option, which is already trusted code |
| 3b | Twig runs inside a `SandboxExtension` allowlist | Added at final review. Decision 3 stripped PHP but left Twig itself, which is a language, not a substituter — see "Template injection" below |
| 4 | Rendered body sits inside the theme layout | Reuses `the_content`, SEO, sitemap, search and the `[spg]` shortcode unchanged |
| 5 | `template_page` becomes optional for non-Elementor sources | Delivers "no page builder" properly, while keeping the existing metadata path free for sets that already have a page |
| 6 | Theme file is a **body fragment**, not a full page template | Confines Twig to the author's own markup — see "The `{{ }}` hazard" |
| 7 | Theme files declare themselves via a header comment and are picked from a dropdown | Mirrors how core discovers `Template Name:`; file naming stays free and one file can serve several sets |

## Architecture

### New unit: `SPG_Template_Renderer`

Location: `src/Includes/Template/SPG_Template_Renderer.php`, namespace `SimplifyPagesGenerator\Includes\Template`.

It absorbs all branching so the rest of the plugin never learns where a template came from. Two responsibilities, deliberately separate:

**`resolve_template_post( array $set ): ?WP_Post`**
Returns the real `WP_Post` when `template_page` is set. When it is empty, returns a synthetic `WP_Post` built from the set's own fields. Because both branches return the same type, `create_virtual_post()`, the sitemap and the search filter are unchanged.

Synthetic post field mapping:

| Field | Source |
|---|---|
| `ID` | `Simplify_Pages_Generator_Public::VIRTUAL_POST_ID` — never queried; `create_virtual_post()` assigns the same constant anyway |
| `post_title` | `virtual_title`, falling back to `set_name` |
| `post_excerpt` | `virtual_excerpt` |
| `post_content` | `''` — the body comes from `render_body()` |
| `post_status` | `'publish'` |
| `post_type` | `'spg_virtual_page'` |
| `post_author` | `0` |
| `post_date` / `post_modified` | the set's `date_created` / `last_updated` |

`get_seo_meta_data()` **does** need changing, because it currently takes a post ID and calls `get_post_meta()` on it. Against a synthetic post that ID matches no row and every lookup returns empty. It is refactored to accept the resolved `WP_Post`: for a real post the existing Yoast / Rank Math / AIOSEO branches are untouched, and for a synthetic post it skips the meta lookups entirely and uses `virtual_title` and `virtual_excerpt`.

**`render_body( array $set, WP_Post $template_post, array $row ): string`**
Returns the **raw** body with `{{spg_}}` placeholders still intact. The row is a parameter because the `theme_file` branch executes PHP that needs `$spg_row` in scope; the `elementor` and `code` branches ignore it, since their placeholders are substituted later by Twig.

| `template_source` | Body |
|---|---|
| `elementor` (default) | `get_builder_content_for_display()`, falling back to `post_content` — today's behaviour verbatim |
| `code` | the set's `code_template` value |
| `theme_file` | the resolved fragment, `include`d inside `ob_start()` so its PHP executes |

### Rendering pipeline

Twig continues to run in `filter_the_content()`, not inside the renderer. The existing `the_content` ordering is therefore preserved, which was confirmed against `wp-includes/default-filters.php`:

```
wpautop (10, core)  →  filter_the_content (10, ours — Twig)  →  do_shortcode (11)
```

Two consequences fall out of that ordering and both are load-bearing:

- Shortcodes inside a code template work with no new plumbing, because `do_shortcode` runs after Twig has substituted the row.
- `wpautop` runs **before** our filter, so it would inject `<p>` and `<br>` into hand-written markup.

`wpautop` is therefore removed in `setup_virtual_page_query()` when `template_source` is `code` or `theme_file`, and **re-added at the end of `filter_the_content()`** once our content has been processed. Removing it for the whole request would also strip paragraphs from any sidebar widget that calls `the_content()` on a different post; restoring it immediately after confines the change to our own output.

### Settings schema

Five keys added to each entry in the `spg_settings` option:

| Key | Type | Default | Notes |
|---|---|---|---|
| `template_source` | string | `'elementor'` | One of `elementor`, `code`, `theme_file` |
| `code_template` | string | `''` | HTML + Twig + shortcode |
| `theme_template_file` | string | `''` | Theme-relative path, re-resolved through `locate_template()` at render time |
| `virtual_title` | string | `''` | Twig-enabled; **required** when `template_page` is empty |
| `virtual_excerpt` | string | `''` | Twig-enabled; used when `template_page` is empty |

### Backward compatibility

Existing sets have no `template_source`. An absent or empty value reads as `elementor`, so their behaviour is identical to today.

The guard in `detect_and_prepare_virtual_request()` changes from "has `template_page`" to "has a usable template":

- `elementor` requires a non-empty `template_page`
- `code` requires a non-empty `code_template`
- `theme_file` requires a `theme_template_file` that resolves

The sitemap's `<lastmod>`, which derives from the template page's `post_modified_gmt`, falls back to the set's `last_updated` when the template post is synthetic.

## Admin UI

### Reorganisation

`Template Page` currently sits in *Project Settings → General* beside `Entity Type`, which is unrelated. A new **Template** postbox collects everything template-related and `Template Page` moves into it. *Project Settings* keeps `Entity Type` in General and the two toggles in Advanced. This also stops the existing postbox from growing unwieldy once a code editor appears inside it.

### Template postbox

`Template Source` is the first field. The rest show and hide from it using the same pattern as the existing `toggleSourceFields()` for CSV/Google Sheet, so no new UI mechanism is introduced.

| Source | Visible controls |
|---|---|
| Elementor Page | `Template Page` (required) + Edit Page button — unchanged |
| Code Editor | `Template Page` (optional) + CodeMirror editor |
| Theme File | `Template Page` (optional) + theme-file dropdown + resolved path |

When `Template Page` is left empty, `Page Title` and `Meta Description` appear. Both accept `{{spg_column}}` and feed the synthetic post. `Page Title` is required in that state.

### Code editor

Uses core's `wp_enqueue_code_editor( [ 'type' => 'text/html' ] )`; CodeMirror ships with WordPress, so no new dependency. The function returns `false` when the user has disabled syntax highlighting in their profile — that case must degrade to a plain `<textarea>` rather than assume the editor initialised.

### Save-time sanitisation

`sanitize_text_field()` would destroy markup, so `code_template` needs its own handling:

1. `<?php`, `<?=` and `?>` are always stripped. The value is never `eval`'d, but storing PHP tags in the database is fuel for a future vulnerability.
2. Otherwise follow how core treats `post_content`: users with `unfiltered_html` are stored verbatim; everyone else passes through `wp_kses_post()`.

In practice a single-site administrator can write `<style>` and `<script>`, while multisite keeps core's restriction. No bespoke rule to maintain.

### Theme-file dropdown

Scans child and parent theme via `wp_get_theme()->get_files( 'php', 1 )`, reading the `SPG Template:` header with `get_file_data()`. Results are cached in a transient and flushed on `switch_theme`. The dropdown lists friendly names; the resolved absolute path is shown beneath it. A stored file that no longer resolves is flagged in red rather than failing silently at request time.

### Save-time validation

Source `code` with an empty template, `theme_file` with an unresolvable file, or an empty `Page Title` while `Template Page` is also empty, each raise an admin notice; the set is not served on the front end.

Because Twig renders an unknown variable as an empty string rather than raising, a template containing `{{ … }}` tokens that are neither `spg_`-prefixed nor wrapped in `{% verbatim %}` also raises a non-blocking notice on save. Silent blanking is the failure mode most worth detecting early.

## Theme file contract

### Declaration and location

```php
<?php
/**
 * SPG Template: Product Layout
 */
```

Files may live in the theme root or one level below it (for example `spg/`), matching the depth of `wp_get_theme()->get_files( 'php', 1 )`. The setting stores a theme-relative path and re-resolves it through `locate_template()` at render time, so a child theme overrides the parent with no extra logic.

### Available in scope

| Symbol | Contents |
|---|---|
| `$spg_row` | The data row, keyed by original column names |
| `$spg_set_id` | The set's ID |
| `$spg_post` | The resolved template post, real or synthetic |
| `spg_field( $key, $default = '' )` | Raw value, for attributes the author escapes themselves |
| `spg_the_field( $key )` | Echoes the value already escaped |

The two helpers are global functions and therefore cannot be PSR-4 autoloaded from `src/`. They live in `includes/template-functions.php`, required from the main plugin file.

```php
<article class="product">
    <h1>{{spg_name}}</h1>
    <img src="<?php echo esc_url( spg_field( 'image_url' ) ); ?>" alt="">
    <?php if ( spg_field( 'discount' ) ) : ?>
        <span class="badge">{{spg_discount}}% off</span>
    <?php endif; ?>
</article>
```

### The `{{ }}` hazard

Twig runs over the fragment's **output**, not its source. Any literal `{{ … }}` the file emits — Alpine, Vue, Handlebars — is consumed by Twig and rendered as an empty string, with no error, because the variable is unknown. Wrap such regions in `{% verbatim %}`.

This is precisely why decision 6 keeps the fragment scoped to the body. Were Twig to run across the theme's header and footer, this hazard would reach markup the template author does not own.

### Constraints

The file is a fragment: no `get_header()`, no `get_footer()`, no `wp_redirect()`, no `exit`. Loop functions such as `the_post()` should be avoided because the include happens on the `wp` hook, before the loop runs.

Two further rules come from the fragment being `include`d rather than `include_once`d, so that the same file can legitimately render more than once in a request. Wrap any top-level `function` or `class` declaration in `function_exists()` / `class_exists()`, or a second render hits an uncatchable `Cannot redeclare` fatal. And leave the output buffer as you found it: a stray `ob_start()` or an extra `ob_end_clean()` is contained by the renderer, but a buffer PHP cannot remove costs the fragment its entire body.

That timing is an advantage elsewhere: `wp` fires before `wp_head()`, so `wp_enqueue_style()` and `wp_enqueue_script()` called from inside the fragment work normally. Per-template assets can be loaded by the template itself.

## Error handling

| Condition | Behaviour |
|---|---|
| `code` with empty `code_template` | Set skipped in `detect_and_prepare_virtual_request()`; admin notice on save |
| `theme_file` missing at render | Falls back to `template_page`'s `post_content` if present, otherwise the set is skipped. Logged via `error_log()` under `WP_DEBUG` |
| Twig error in a template | Already handled — `render_with_data()` catches `Throwable` and falls back to plain placeholder replacement |
| `template_page` and `virtual_title` both empty | Blocked at save time, since `virtual_title` is required once `template_page` is empty. Should a legacy row reach render anyway, the title falls back to `set_name`, so an empty `<title>` is never produced |
| Fragment throws `Throwable` | Caught; body becomes empty and the page survives |

**Correction (2026-07-28, found during implementation):** an earlier version of this section claimed a PHP parse error in a theme file cannot be caught and would take the page down. That is wrong. Since PHP 7, a syntax error in a file reached via `include` arrives as a catchable `ParseError`, so the existing `catch ( \Throwable )` contains it and a broken fragment costs only its own body. Verified by execution.

Two failure modes genuinely are uncatchable and do take the request down: memory exhaustion, and `Cannot redeclare` when a fragment declaring a top-level function or class is included twice in one request. The fragment contract therefore asks authors to guard declarations with `function_exists()` / `class_exists()`, which is already normal practice in theme files.

A third hazard has no catch at all: a fragment that opens an output buffer PHP refuses to remove — zlib output compression, or a handler registered without `PHP_OUTPUT_HANDLER_REMOVABLE`. `ob_end_flush()` returns `false` without popping it, so the renderer's unwind loop stops rather than spinning until `max_execution_time`, and returns an empty body.

### Compatibility edge case worth locking down

`hide_template_page_action()` and `add_noindex_to_template_page()` compare `get_the_ID()` against `(int) $set['template_page']`. With `template_page` empty that cast yields `0`, while `get_the_ID()` returns `false` or a positive integer, and `false === 0` is false in PHP. No false match occurs — but this is exactly the kind of assumption that should be pinned by a test rather than trusted.

## Template injection

**Added 2026-07-28 at final review, after the rest of the branch was built and reviewed task by task.**

Decision 3 stripped PHP tags from stored templates, reasoning that executable code in `wp_options` turns any settings-write flaw into RCE. That reasoning was right and the measure was insufficient: it removed PHP but left Twig, and Twig is a language.

The `theme_file` source made this reachable from data rather than from an administrator. A fragment echoes row values, its output becomes `post_content`, and `filter_the_content()` then Twig-renders `post_content`. So a spreadsheet cell becomes template source on the second pass. Escaping does not help — `esc_html()` encodes `<` and quotes, but `{` and `}` are ordinary characters.

Verified against the vendored Twig 3.6.0: a row of `name = {{ [spg_c]|map(spg_f)|join }}`, `c = id`, `f = system` executed `system('id')` and returned the server's uid to the visitor. Twig accepts a plain string where a callable is expected. Whoever can edit the Google Sheet need not be a WordPress user at all.

Two smaller faces of the same engine:

- `code_template` is administrator-authored, but on multisite an administrator has neither `unfiltered_html` nor file editing, so arbitrary execution there is a privilege escalation.
- `replace_seo_variables()` splices the row-derived post title into a meta string via `%%title%%` — Yoast's own default syntax — and renders the result. This one predates the branch and affects Elementor sets.

**Resolution.** `render_with_data()` adds a `SandboxExtension` with an allowlist covering what a page template legitimately needs: tags `if`, `for`, `set`, `verbatim`, `apply`; display filters such as `upper`, `default`, `date`, `number_format`, `join`; functions `range`, `max`, `min`, `random`, `date`; and no object methods or properties, since rows are scalars. Anything else raises a `SecurityError`, which the existing `catch ( \Throwable )` already degrades to plain placeholder replacement — so a blocked expression costs an expression, not the page.

One sandbox on the shared environment closes all three faces at once, including the pre-existing SEO one. `tests/TwigSandboxTest.php` pins both halves: the payloads must not execute, and ordinary templating must keep working. Those tests fail with the sandbox removed.

## Testing

The plugin currently has no tests: no `tests/` directory and no `require-dev` in `composer.json`. Whatever we choose is new infrastructure, so it should stay proportionate.

**Automated.** PHPUnit as a dev dependency with `tests/bootstrap.php` providing WordPress function stubs — no WordPress installation required. Coverage targets the pure logic:

- `template_source` dispatch, including the empty-value default to `elementor`
- `resolve_template_post()` for real and synthetic cases, including the `virtual_title` → `set_name` fallback
- `get_seo_meta_data()` against a synthetic post, confirming it does not attempt `get_post_meta()`
- `SPG Template:` header parsing and child-over-parent resolution
- `code_template` sanitisation: PHP-tag stripping and the `unfiltered_html` branch
- Twig fallback on malformed templates
- The `get_the_ID()` / `template_page = 0` comparison above

The verification harnesses written during the 2026-07-27 bugfix pass already use this pattern and caught four real defects; they can seed `tests/`.

**Manual.** A documented checklist run against the local Herd site, for behaviour that genuinely needs WordPress:

- An existing Elementor set renders identically to before
- A code set renders inside the theme layout
- A theme fragment renders and successfully enqueues its own assets
- Markup is not mangled by `wpautop`, and sidebar widgets still get their paragraphs
- Sitemap `<lastmod>` is correct for a synthetic template post
- Search inclusion still works

**Deliberately not automated:** tests that bootstrap `wp-load.php` against the real database. Reading core behaviour that way is valuable during development, but as a test suite it pollutes real data and its results depend on site content.

## Future work, explicitly out of scope

- Live rendered preview of a template in wp-admin
- A standalone-document mode that bypasses the theme layout
- The P2 items deferred from the 2026-07-27 audit: three divergent copies of the URL builder, dead `register_setting` calls, hardcoded admin screen hook suffixes, and bundling Select2 locally
