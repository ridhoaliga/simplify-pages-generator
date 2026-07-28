# Code & Theme-File Template Sources Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let a Simplify Pages Generator set render its virtual pages from hand-written HTML/Twig — authored either in a wp-admin code editor or as a PHP fragment in the theme — instead of requiring an Elementor page.

**Architecture:** A new `SPG_Template_Renderer` absorbs all template branching behind two methods, `resolve_template_post()` and `render_body()`, so the rest of the plugin never learns where a template came from. Two small collaborators sit beside it: `SPG_Code_Template_Sanitizer` (save-time cleaning) and `SPG_Theme_Template_Scanner` (theme-file discovery and path resolution). Twig continues to run in `filter_the_content()`, preserving the existing `wpautop → Twig → do_shortcode` ordering.

**Tech Stack:** PHP 8.3, WordPress, Twig 3.21 (already vendored), PHPUnit 11 (isolated dev tooling), core CodeMirror via `wp_enqueue_code_editor()`.

**Spec:** `docs/superpowers/specs/2026-07-27-code-template-source-design.md`

**Branch:** `feature/code-template-source` (already created)

---

## Deviations from the spec

Two refinements were forced by facts discovered while planning. Both are small; note them when reviewing.

1. **`render_body()` takes a fourth parameter.** The spec signature is `render_body(array $set, WP_Post $template_post, array $row)`, but the theme-fragment contract promises `$spg_set_id` in scope and the set ID is not a member of the `$set` array. Signature becomes `render_body(array $set, WP_Post $template_post, array $row, $set_id = 0)`.

2. **PHPUnit lives in `tools/phpunit/`, not root `require-dev`.** `vendor/` is committed so the plugin deploys as a directory copy; adding `require-dev` to the root manifest would drag PHPUnit's whole tree into git. An isolated tooling project keeps runtime `vendor/` pristine while staying reproducible.

---

## File Structure

**Create:**

| Path | Responsibility |
|---|---|
| `tools/phpunit/composer.json` | Isolated PHPUnit dev tooling |
| `phpunit.xml.dist` | Test suite configuration |
| `tests/bootstrap.php` | WordPress function/class stubs; no WP install needed |
| `src/Includes/Template/SPG_Code_Template_Sanitizer.php` | Save-time cleaning of `code_template` |
| `src/Includes/Template/SPG_Theme_Template_Scanner.php` | Theme-file discovery, caching, safe path resolution |
| `src/Includes/Template/SPG_Template_Renderer.php` | Source dispatch, template-post resolution, body rendering |
| `includes/template-functions.php` | Global `spg_field()` / `spg_the_field()` helpers |
| `tests/CodeTemplateSanitizerTest.php` | Sanitiser tests |
| `tests/ThemeTemplateScannerTest.php` | Scanner tests |
| `tests/TemplateRendererTest.php` | Renderer tests |

**Modify:**

| Path | Change |
|---|---|
| `simplify-pages-generator.php` | Require `includes/template-functions.php` |
| `src/Public_Dir/Simplify_Pages_Generator_Public.php` | Use the renderer; `wpautop` handling; SEO and sitemap adjustments |
| `src/Admin/Simplify_Pages_Generator_Admin.php` | New settings, validation notices, code editor enqueue, cache flush |
| `admin/partials/simplify-pages-generator-admin-edit.php` | Template postbox and its JS toggling |
| `.gitignore` | Ignore `tools/phpunit/vendor/` |

---

### Task 1: Test infrastructure

**Files:**
- Create: `tools/phpunit/composer.json`
- Create: `phpunit.xml.dist`
- Create: `tests/bootstrap.php`
- Create: `tests/SmokeTest.php`
- Modify: `.gitignore`

- [ ] **Step 1: Create the isolated tooling manifest**

Create `tools/phpunit/composer.json`:

```json
{
    "name": "perdesigna/spg-dev-tools",
    "description": "Development tooling for Simplify Pages Generator, kept out of the runtime vendor tree.",
    "require": {
        "phpunit/phpunit": "^11.5"
    },
    "config": {
        "vendor-dir": "vendor"
    }
}
```

- [ ] **Step 2: Ignore the tooling vendor tree**

Append to `.gitignore`:

```
# Dev tooling deps (runtime vendor/ is intentionally committed, this is not)
tools/phpunit/vendor/
tools/phpunit/composer.lock
```

- [ ] **Step 3: Install PHPUnit**

Run: `cd tools/phpunit && composer install`
Expected: `vendor/bin/phpunit` exists. Verify with `tools/phpunit/vendor/bin/phpunit --version` from the plugin root, which should print `PHPUnit 11.x`.

- [ ] **Step 4: Create the test bootstrap**

Create `tests/bootstrap.php`. These stubs let the pure logic run without a WordPress install:

```php
<?php
/**
 * Test bootstrap: loads the plugin's autoloaders and stubs the WordPress
 * functions the units under test touch. No WordPress installation required.
 */

define('ABSPATH', __DIR__ . '/');
define('SPG_PLUGIN_PATH', dirname(__DIR__) . '/');
define('SPG_PLUGIN_URL', 'http://example.test/wp-content/plugins/simplify-pages-generator/');
define('SPG_PLUGIN_BASENAME', 'simplify-pages-generator/simplify-pages-generator.php');
define('SPG_VERSION', '1.1.0');

if (!defined('MINUTE_IN_SECONDS')) { define('MINUTE_IN_SECONDS', 60); }
if (!defined('HOUR_IN_SECONDS')) { define('HOUR_IN_SECONDS', 3600); }
if (!defined('DAY_IN_SECONDS')) { define('DAY_IN_SECONDS', 86400); }

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/includes/twig/vendor/autoload.php';

/**
 * Mutable test doubles. Tests reset these via SPG_Test_State::reset().
 */
class SPG_Test_State {
    public static $transients = [];
    public static $posts = [];
    public static $can = ['unfiltered_html' => true, 'manage_options' => true];
    public static $located = [];
    public static $file_data = [];
    public static $logged = [];

    public static function reset() {
        self::$transients = [];
        self::$posts = [];
        self::$can = ['unfiltered_html' => true, 'manage_options' => true];
        self::$located = [];
        self::$file_data = [];
        self::$logged = [];
    }
}

function get_transient($key) {
    return array_key_exists($key, SPG_Test_State::$transients) ? SPG_Test_State::$transients[$key] : false;
}
function set_transient($key, $value, $expiration = 0) {
    SPG_Test_State::$transients[$key] = $value;
    return true;
}
function delete_transient($key) {
    unset(SPG_Test_State::$transients[$key]);
    return true;
}
function get_post($id) {
    return SPG_Test_State::$posts[$id] ?? null;
}
function current_user_can($cap) {
    return !empty(SPG_Test_State::$can[$cap]);
}
function locate_template($names, $load = false, $load_once = true) {
    $names = (array) $names;
    foreach ($names as $name) {
        if (isset(SPG_Test_State::$located[$name])) {
            return SPG_Test_State::$located[$name];
        }
    }
    return '';
}
function get_file_data($file, $headers, $context = '') {
    if (isset(SPG_Test_State::$file_data[$file])) {
        return SPG_Test_State::$file_data[$file];
    }
    return array_map(static fn() => '', $headers);
}
function current_time($type = 'mysql') { return '2026-07-27 10:00:00'; }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_attr($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_url($url) { return (string) $url; }
function wp_kses_post($content) {
    // Close enough for tests: core strips script/style for users without
    // unfiltered_html, which is the behaviour the sanitiser depends on.
    return preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', (string) $content);
}
function sanitize_text_field($str) { return trim(strip_tags((string) $str)); }
function apply_filters($hook, $value, ...$args) { return $value; }

/**
 * Minimal WP_Post stand-in: a plain property bag, which is all the units use.
 */
if (!class_exists('WP_Post')) {
    class WP_Post {
        public $ID = 0;
        public $post_author = 0;
        public $post_date = '';
        public $post_date_gmt = '';
        public $post_content = '';
        public $post_title = '';
        public $post_excerpt = '';
        public $post_status = 'publish';
        public $comment_status = 'closed';
        public $ping_status = 'closed';
        public $post_name = '';
        public $post_modified = '';
        public $post_modified_gmt = '';
        public $post_parent = 0;
        public $guid = '';
        public $menu_order = 0;
        public $post_type = 'post';
        public $post_mime_type = '';
        public $comment_count = 0;
        public $filter = 'raw';

        public function __construct($data = null) {
            foreach ((array) $data as $key => $value) {
                $this->{$key} = $value;
            }
        }
    }
}

require dirname(__DIR__) . '/includes/template-functions.php';
```

- [ ] **Step 5: Create the PHPUnit configuration**

Create `phpunit.xml.dist`:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="tools/phpunit/vendor/phpunit/phpunit/phpunit.xsd"
         bootstrap="tests/bootstrap.php"
         colors="true"
         cacheDirectory=".phpunit.cache">
    <testsuites>
        <testsuite name="Simplify Pages Generator">
            <directory>tests</directory>
        </testsuite>
    </testsuites>
</phpunit>
```

Append `.phpunit.cache/` to `.gitignore`.

- [ ] **Step 6: Create a placeholder helpers file so the bootstrap loads**

Create `includes/template-functions.php` with only the guard for now; Task 4 fills it in:

```php
<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
```

- [ ] **Step 7: Write a smoke test**

Create `tests/SmokeTest.php`:

```php
<?php
use PHPUnit\Framework\TestCase;

class SmokeTest extends TestCase {
    public function test_bootstrap_loads_plugin_autoloader() {
        $this->assertTrue(class_exists('Twig\\Environment'), 'Twig should autoload');
        $this->assertTrue(defined('SPG_PLUGIN_PATH'), 'Plugin path constant should be defined');
    }

    public function test_transient_stub_round_trips() {
        SPG_Test_State::reset();
        $this->assertFalse(get_transient('missing'));
        set_transient('present', ['a' => 1], 60);
        $this->assertSame(['a' => 1], get_transient('present'));
        delete_transient('present');
        $this->assertFalse(get_transient('present'));
    }
}
```

- [ ] **Step 8: Run the smoke test**

Run: `tools/phpunit/vendor/bin/phpunit`
Expected: `OK (2 tests, 3 assertions)`

- [ ] **Step 9: Commit**

```bash
git add .gitignore phpunit.xml.dist tools/phpunit/composer.json tests/bootstrap.php tests/SmokeTest.php includes/template-functions.php
git commit -m "test: add isolated PHPUnit tooling and WordPress stub bootstrap"
```

---

### Task 2: Code template sanitiser

**Files:**
- Create: `src/Includes/Template/SPG_Code_Template_Sanitizer.php`
- Test: `tests/CodeTemplateSanitizerTest.php`

- [ ] **Step 1: Write the failing tests**

Create `tests/CodeTemplateSanitizerTest.php`:

```php
<?php
use PHPUnit\Framework\TestCase;
use SimplifyPagesGenerator\Includes\Template\SPG_Code_Template_Sanitizer;

class CodeTemplateSanitizerTest extends TestCase {

    private SPG_Code_Template_Sanitizer $sanitizer;

    protected function setUp(): void {
        SPG_Test_State::reset();
        $this->sanitizer = new SPG_Code_Template_Sanitizer();
    }

    public function test_strips_php_open_and_close_tags() {
        $out = $this->sanitizer->sanitize('<?php echo "x"; ?><div>ok</div>');
        $this->assertStringNotContainsString('<?php', $out);
        $this->assertStringNotContainsString('?>', $out);
        $this->assertStringContainsString('<div>ok</div>', $out);
    }

    public function test_strips_short_echo_tag() {
        $this->assertStringNotContainsString('<?=', $this->sanitizer->sanitize('<?= $x ?>'));
    }

    public function test_php_stripping_is_case_insensitive() {
        $this->assertStringNotContainsString('<?PHP', $this->sanitizer->sanitize('<?PHP echo 1;'));
    }

    public function test_keeps_markup_and_placeholders_for_unfiltered_html_users() {
        $input = '<div class="x"><style>.a{}</style>{{spg_name}}</div>';
        $this->assertSame($input, $this->sanitizer->sanitize($input));
    }

    public function test_applies_kses_when_user_lacks_unfiltered_html() {
        SPG_Test_State::$can['unfiltered_html'] = false;
        $out = $this->sanitizer->sanitize('<div>ok</div><script>alert(1)</script>');
        $this->assertStringContainsString('<div>ok</div>', $out);
        $this->assertStringNotContainsString('<script>', $out);
    }

    public function test_finds_no_unsafe_tokens_for_spg_placeholders() {
        $this->assertSame([], $this->sanitizer->find_unsafe_tokens('{{spg_name}} and {{ spg_price }}'));
    }

    public function test_flags_non_spg_tokens() {
        $this->assertSame(['{{ user.name }}'], $this->sanitizer->find_unsafe_tokens('<p>{{ user.name }}</p>'));
    }

    public function test_ignores_tokens_inside_verbatim_blocks() {
        $input = '{% verbatim %}<p>{{ user.name }}</p>{% endverbatim %}{{spg_ok}}';
        $this->assertSame([], $this->sanitizer->find_unsafe_tokens($input));
    }

    public function test_deduplicates_repeated_tokens() {
        $this->assertSame(['{{ a }}'], $this->sanitizer->find_unsafe_tokens('{{ a }}{{ a }}'));
    }
}
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `tools/phpunit/vendor/bin/phpunit --filter CodeTemplateSanitizerTest`
Expected: FAIL — `Class "SimplifyPagesGenerator\Includes\Template\SPG_Code_Template_Sanitizer" not found`

- [ ] **Step 3: Write the implementation**

Create `src/Includes/Template/SPG_Code_Template_Sanitizer.php`:

```php
<?php
namespace SimplifyPagesGenerator\Includes\Template;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Cleans a code template on save.
 *
 * The stored value is never eval'd, but PHP tags are removed regardless: a
 * "<?php" sitting in wp_options is fuel for any future code path that writes
 * it to disk. Beyond that the value follows the same trust model core applies
 * to post_content.
 */
class SPG_Code_Template_Sanitizer {

    /**
     * @param string $value Raw, already-unslashed template source.
     * @return string
     */
    public function sanitize( $value ) {
        $value = str_ireplace( array( '<?php', '<?=', '?>' ), '', (string) $value );

        if ( ! current_user_can( 'unfiltered_html' ) ) {
            $value = wp_kses_post( $value );
        }

        return $value;
    }

    /**
     * Twig renders an unknown variable as an empty string rather than raising,
     * so a stray {{ ... }} from Alpine/Vue/Handlebars blanks silently. Report
     * any token that is neither spg_-prefixed nor inside {% verbatim %}.
     *
     * @param string $value
     * @return string[] Offending tokens, de-duplicated.
     */
    public function find_unsafe_tokens( $value ) {
        $value = (string) $value;

        // Tokens inside verbatim blocks are deliberately literal.
        $stripped = preg_replace( '/\{%\s*verbatim\s*%\}.*?\{%\s*endverbatim\s*%\}/s', '', $value );
        if ( ! is_string( $stripped ) || ! preg_match_all( '/\{\{(.*?)\}\}/s', $stripped, $matches ) ) {
            return array();
        }

        $unsafe = array();
        foreach ( $matches[1] as $expression ) {
            if ( ! preg_match( '/^\s*spg_[A-Za-z0-9_]*/', $expression ) ) {
                $unsafe[] = '{{' . $expression . '}}';
            }
        }

        return array_values( array_unique( $unsafe ) );
    }
}
```

- [ ] **Step 4: Run the tests to verify they pass**

Run: `tools/phpunit/vendor/bin/phpunit --filter CodeTemplateSanitizerTest`
Expected: `OK (9 tests, ...)`

- [ ] **Step 5: Commit**

```bash
git add src/Includes/Template/SPG_Code_Template_Sanitizer.php tests/CodeTemplateSanitizerTest.php
git commit -m "feat: add code template sanitiser with unsafe Twig token detection"
```

---

### Task 3: Theme template scanner

**Files:**
- Create: `src/Includes/Template/SPG_Theme_Template_Scanner.php`
- Test: `tests/ThemeTemplateScannerTest.php`

- [ ] **Step 1: Write the failing tests**

Create `tests/ThemeTemplateScannerTest.php`:

```php
<?php
use PHPUnit\Framework\TestCase;
use SimplifyPagesGenerator\Includes\Template\SPG_Theme_Template_Scanner;

/**
 * Overrides theme-file enumeration so the scanner can be tested without a
 * WordPress theme on disk.
 */
class FakeScanner extends SPG_Theme_Template_Scanner {
    public array $files = [];
    protected function get_theme_files(): array {
        return $this->files;
    }
}

class ThemeTemplateScannerTest extends TestCase {

    protected function setUp(): void {
        SPG_Test_State::reset();
    }

    public function test_collects_only_files_declaring_the_header() {
        $scanner = new FakeScanner();
        $scanner->files = [
            'spg/product.php' => '/theme/spg/product.php',
            'functions.php'   => '/theme/functions.php',
        ];
        SPG_Test_State::$file_data['/theme/spg/product.php'] = ['name' => 'Product Layout'];
        SPG_Test_State::$file_data['/theme/functions.php']   = ['name' => ''];

        $this->assertSame(['spg/product.php' => 'Product Layout'], $scanner->get_templates());
    }

    public function test_results_are_cached_in_a_transient() {
        $scanner = new FakeScanner();
        $scanner->files = ['a.php' => '/theme/a.php'];
        SPG_Test_State::$file_data['/theme/a.php'] = ['name' => 'A'];

        $scanner->get_templates();
        $this->assertSame(['a.php' => 'A'], get_transient('spg_theme_templates'));
    }

    public function test_cached_value_is_returned_without_rescanning() {
        set_transient('spg_theme_templates', ['cached.php' => 'Cached'], 60);
        $scanner = new FakeScanner();
        $scanner->files = ['other.php' => '/theme/other.php'];

        $this->assertSame(['cached.php' => 'Cached'], $scanner->get_templates());
    }

    public function test_flush_cache_removes_the_transient() {
        set_transient('spg_theme_templates', ['a.php' => 'A'], 60);
        (new FakeScanner())->flush_cache();
        $this->assertFalse(get_transient('spg_theme_templates'));
    }

    public function test_resolve_returns_located_path() {
        SPG_Test_State::$located['spg/product.php'] = '/theme/spg/product.php';
        $this->assertSame('/theme/spg/product.php', (new FakeScanner())->resolve('spg/product.php'));
    }

    public function test_resolve_rejects_empty_path() {
        $this->assertFalse((new FakeScanner())->resolve(''));
    }

    public function test_resolve_rejects_directory_traversal() {
        SPG_Test_State::$located['../../wp-config.php'] = '/wp-config.php';
        $this->assertFalse((new FakeScanner())->resolve('../../wp-config.php'));
    }

    public function test_resolve_returns_false_when_not_found() {
        $this->assertFalse((new FakeScanner())->resolve('missing.php'));
    }
}
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `tools/phpunit/vendor/bin/phpunit --filter ThemeTemplateScannerTest`
Expected: FAIL — class not found

- [ ] **Step 3: Write the implementation**

Create `src/Includes/Template/SPG_Theme_Template_Scanner.php`:

```php
<?php
namespace SimplifyPagesGenerator\Includes\Template;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Discovers theme files that declare themselves as SPG templates, mirroring
 * how core finds "Template Name:" page templates.
 */
class SPG_Theme_Template_Scanner {

    const CACHE_KEY = 'spg_theme_templates';
    const HEADER    = 'SPG Template';

    /**
     * @return array<string,string> Theme-relative path => friendly name.
     */
    public function get_templates() {
        $cached = get_transient( self::CACHE_KEY );
        if ( is_array( $cached ) ) {
            return $cached;
        }

        $templates = array();
        foreach ( $this->get_theme_files() as $relative => $absolute ) {
            $data = get_file_data( $absolute, array( 'name' => self::HEADER ) );
            if ( ! empty( $data['name'] ) ) {
                $templates[ $relative ] = $data['name'];
            }
        }
        asort( $templates );

        set_transient( self::CACHE_KEY, $templates, DAY_IN_SECONDS );

        return $templates;
    }

    public function flush_cache() {
        delete_transient( self::CACHE_KEY );
    }

    /**
     * Resolve a stored theme-relative path to an absolute file.
     *
     * locate_template() searches the child theme before the parent, so a child
     * override needs no extra logic here.
     *
     * @param string $relative_path
     * @return string|false
     */
    public function resolve( $relative_path ) {
        $relative_path = ltrim( (string) $relative_path, '/' );

        // The value arrives from a POST field, so refuse traversal outright.
        if ( '' === $relative_path || false !== strpos( $relative_path, '..' ) ) {
            return false;
        }

        $located = locate_template( $relative_path );

        return $located ? $located : false;
    }

    /**
     * Theme PHP files, child first, one directory deep.
     *
     * Protected so tests can supply a fixture list instead of a real theme.
     *
     * @return array<string,string> relative => absolute
     */
    protected function get_theme_files(): array {
        $files  = array();
        $themes = array( wp_get_theme() );

        $parent = $themes[0]->parent();
        if ( $parent ) {
            $themes[] = $parent;
        }

        foreach ( $themes as $theme ) {
            foreach ( $theme->get_files( 'php', 1 ) as $relative => $absolute ) {
                // Child theme is visited first; never let the parent overwrite.
                if ( ! isset( $files[ $relative ] ) ) {
                    $files[ $relative ] = $absolute;
                }
            }
        }

        return $files;
    }
}
```

- [ ] **Step 4: Run the tests to verify they pass**

Run: `tools/phpunit/vendor/bin/phpunit --filter ThemeTemplateScannerTest`
Expected: `OK (8 tests, ...)`

- [ ] **Step 5: Commit**

```bash
git add src/Includes/Template/SPG_Theme_Template_Scanner.php tests/ThemeTemplateScannerTest.php
git commit -m "feat: add theme template scanner with caching and traversal guard"
```

---

### Task 4: Global template helpers

**Files:**
- Modify: `includes/template-functions.php`
- Modify: `simplify-pages-generator.php`
- Test: `tests/TemplateFunctionsTest.php`

- [ ] **Step 1: Write the failing tests**

Create `tests/TemplateFunctionsTest.php`:

```php
<?php
use PHPUnit\Framework\TestCase;

class TemplateFunctionsTest extends TestCase {

    protected function setUp(): void {
        SPG_Test_State::reset();
        spg_set_current_row(null);
        unset($GLOBALS['wp_query']);
    }

    public function test_field_returns_value_from_current_row() {
        spg_set_current_row(['name' => 'Acme', 'price' => '10']);
        $this->assertSame('Acme', spg_field('name'));
    }

    public function test_field_returns_default_for_missing_key() {
        spg_set_current_row(['name' => 'Acme']);
        $this->assertSame('n/a', spg_field('missing', 'n/a'));
    }

    public function test_field_returns_empty_string_default() {
        spg_set_current_row([]);
        $this->assertSame('', spg_field('anything'));
    }

    public function test_field_falls_back_to_virtual_page_query_data() {
        $GLOBALS['wp_query'] = (object) ['spg_virtual_page_data' => ['city' => 'Jakarta']];
        $this->assertSame('Jakarta', spg_field('city'));
    }

    public function test_explicit_row_wins_over_query_data() {
        $GLOBALS['wp_query'] = (object) ['spg_virtual_page_data' => ['city' => 'Jakarta']];
        spg_set_current_row(['city' => 'Bandung']);
        $this->assertSame('Bandung', spg_field('city'));
    }

    public function test_the_field_echoes_escaped_value() {
        spg_set_current_row(['name' => '<script>alert(1)</script>']);
        ob_start();
        spg_the_field('name');
        $output = ob_get_clean();
        $this->assertStringNotContainsString('<script>', $output);
        $this->assertStringContainsString('&lt;script&gt;', $output);
    }

    public function test_clearing_the_row_empties_the_helpers() {
        spg_set_current_row(['name' => 'Acme']);
        spg_set_current_row(null);
        $this->assertSame('', spg_field('name'));
    }
}
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `tools/phpunit/vendor/bin/phpunit --filter TemplateFunctionsTest`
Expected: FAIL — `Call to undefined function spg_set_current_row()`

- [ ] **Step 3: Write the implementation**

Replace the contents of `includes/template-functions.php`:

```php
<?php
/**
 * Global helpers available inside SPG theme template fragments.
 *
 * These are plain functions rather than class methods so template authors can
 * call them directly, which also means they cannot be PSR-4 autoloaded from
 * src/ and are required from the main plugin file instead.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Set (or clear, with null) the row a fragment is currently rendering against.
 * Called by SPG_Template_Renderer around the include.
 *
 * @param array|null $row
 */
function spg_set_current_row( $row ) {
    $GLOBALS['spg_current_row'] = is_array( $row ) ? $row : null;
}

/**
 * The active data row: the one being rendered inside a fragment, else the one
 * attached to the current virtual page query, else empty.
 *
 * @return array
 */
function spg_get_current_row() {
    if ( isset( $GLOBALS['spg_current_row'] ) && is_array( $GLOBALS['spg_current_row'] ) ) {
        return $GLOBALS['spg_current_row'];
    }

    global $wp_query;
    if ( isset( $wp_query->spg_virtual_page_data ) && is_array( $wp_query->spg_virtual_page_data ) ) {
        return $wp_query->spg_virtual_page_data;
    }

    return array();
}

/**
 * Raw column value, for attributes the caller escapes itself.
 *
 * @param string $key
 * @param mixed  $default
 * @return mixed
 */
function spg_field( $key, $default = '' ) {
    $row = spg_get_current_row();

    return array_key_exists( $key, $row ) ? $row[ $key ] : $default;
}

/**
 * Echo a column value, already escaped for HTML text.
 *
 * @param string $key
 * @param mixed  $default
 */
function spg_the_field( $key, $default = '' ) {
    echo esc_html( (string) spg_field( $key, $default ) );
}
```

- [ ] **Step 4: Run the tests to verify they pass**

Run: `tools/phpunit/vendor/bin/phpunit --filter TemplateFunctionsTest`
Expected: `OK (7 tests, ...)`

- [ ] **Step 5: Load the helpers from the main plugin file**

In `simplify-pages-generator.php`, immediately after the `SPG_PLUGIN_BASENAME` define, add:

```php
/**
 * Global template helpers for theme fragments. Plain functions, so they are
 * required rather than autoloaded.
 */
require_once plugin_dir_path( __FILE__ ) . 'includes/template-functions.php';
```

- [ ] **Step 6: Verify the plugin file still parses**

Run: `php -l simplify-pages-generator.php`
Expected: `No syntax errors detected`

- [ ] **Step 7: Commit**

```bash
git add includes/template-functions.php simplify-pages-generator.php tests/TemplateFunctionsTest.php
git commit -m "feat: add spg_field/spg_the_field helpers for theme fragments"
```

---

### Task 5: Renderer source resolution

**Files:**
- Create: `src/Includes/Template/SPG_Template_Renderer.php`
- Test: `tests/TemplateRendererTest.php`

- [ ] **Step 1: Write the failing tests**

Create `tests/TemplateRendererTest.php`:

```php
<?php
use PHPUnit\Framework\TestCase;
use SimplifyPagesGenerator\Includes\Template\SPG_Template_Renderer;
use SimplifyPagesGenerator\Includes\Template\SPG_Theme_Template_Scanner;

class TemplateRendererTest extends TestCase {

    protected function setUp(): void {
        SPG_Test_State::reset();
        spg_set_current_row(null);
    }

    private function renderer(): SPG_Template_Renderer {
        return new SPG_Template_Renderer(new SPG_Theme_Template_Scanner());
    }

    // --- get_source -------------------------------------------------------

    public function test_missing_source_defaults_to_elementor() {
        $this->assertSame('elementor', SPG_Template_Renderer::get_source([]));
    }

    public function test_empty_source_defaults_to_elementor() {
        $this->assertSame('elementor', SPG_Template_Renderer::get_source(['template_source' => '']));
    }

    public function test_unknown_source_defaults_to_elementor() {
        $this->assertSame('elementor', SPG_Template_Renderer::get_source(['template_source' => 'bogus']));
    }

    public function test_known_sources_are_returned() {
        $this->assertSame('code', SPG_Template_Renderer::get_source(['template_source' => 'code']));
        $this->assertSame('theme_file', SPG_Template_Renderer::get_source(['template_source' => 'theme_file']));
    }

    // --- has_usable_template ---------------------------------------------

    public function test_elementor_needs_a_template_page() {
        $this->assertFalse($this->renderer()->has_usable_template(['template_source' => 'elementor']));
        $this->assertTrue($this->renderer()->has_usable_template(['template_source' => 'elementor', 'template_page' => 12]));
    }

    public function test_code_needs_non_empty_template() {
        $this->assertFalse($this->renderer()->has_usable_template(['template_source' => 'code', 'code_template' => '   ']));
        $this->assertTrue($this->renderer()->has_usable_template(['template_source' => 'code', 'code_template' => '<p>x</p>']));
    }

    public function test_theme_file_needs_a_resolvable_file() {
        $set = ['template_source' => 'theme_file', 'theme_template_file' => 'spg/a.php'];
        $this->assertFalse($this->renderer()->has_usable_template($set));

        SPG_Test_State::$located['spg/a.php'] = '/theme/spg/a.php';
        $this->assertTrue($this->renderer()->has_usable_template($set));
    }

    // --- uses_synthetic_post ---------------------------------------------

    public function test_elementor_never_uses_a_synthetic_post() {
        $this->assertFalse(SPG_Template_Renderer::uses_synthetic_post(['template_source' => 'elementor']));
    }

    public function test_code_without_template_page_uses_synthetic_post() {
        $this->assertTrue(SPG_Template_Renderer::uses_synthetic_post(['template_source' => 'code']));
    }

    public function test_code_with_template_page_uses_the_real_post() {
        $this->assertFalse(SPG_Template_Renderer::uses_synthetic_post(['template_source' => 'code', 'template_page' => 5]));
    }
}
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `tools/phpunit/vendor/bin/phpunit --filter TemplateRendererTest`
Expected: FAIL — class not found

- [ ] **Step 3: Write the implementation**

Create `src/Includes/Template/SPG_Template_Renderer.php`:

```php
<?php
namespace SimplifyPagesGenerator\Includes\Template;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Single entry point for "where does this set's markup come from".
 *
 * Everything else in the plugin asks this class and receives a WP_Post and a
 * body string, so no caller needs to know whether the template was built in
 * Elementor, typed into the admin editor, or written as a theme fragment.
 */
class SPG_Template_Renderer {

    const SOURCE_ELEMENTOR  = 'elementor';
    const SOURCE_CODE       = 'code';
    const SOURCE_THEME_FILE = 'theme_file';

    /** @var SPG_Theme_Template_Scanner */
    private $scanner;

    public function __construct( SPG_Theme_Template_Scanner $scanner = null ) {
        $this->scanner = $scanner ? $scanner : new SPG_Theme_Template_Scanner();
    }

    /**
     * Sets created before this feature have no template_source; they are
     * Elementor sets, and an unrecognised value is treated the same way.
     *
     * @param array $set
     * @return string
     */
    public static function get_source( array $set ) {
        $source  = isset( $set['template_source'] ) ? (string) $set['template_source'] : '';
        $allowed = array( self::SOURCE_ELEMENTOR, self::SOURCE_CODE, self::SOURCE_THEME_FILE );

        return in_array( $source, $allowed, true ) ? $source : self::SOURCE_ELEMENTOR;
    }

    /**
     * Whether the set has something it can actually render, which replaces the
     * old "has a template_page" guard.
     *
     * @param array $set
     * @return bool
     */
    public function has_usable_template( array $set ) {
        switch ( self::get_source( $set ) ) {
            case self::SOURCE_CODE:
                return '' !== trim( (string) ( isset( $set['code_template'] ) ? $set['code_template'] : '' ) );

            case self::SOURCE_THEME_FILE:
                return false !== $this->scanner->resolve( isset( $set['theme_template_file'] ) ? $set['theme_template_file'] : '' );

            case self::SOURCE_ELEMENTOR:
            default:
                return ! empty( $set['template_page'] );
        }
    }

    /**
     * True when this set has no backing WordPress page and its metadata comes
     * from the set itself.
     *
     * @param array $set
     * @return bool
     */
    public static function uses_synthetic_post( array $set ) {
        return empty( $set['template_page'] ) && self::SOURCE_ELEMENTOR !== self::get_source( $set );
    }
}
```

- [ ] **Step 4: Run the tests to verify they pass**

Run: `tools/phpunit/vendor/bin/phpunit --filter TemplateRendererTest`
Expected: `OK (10 tests, ...)`

- [ ] **Step 5: Commit**

```bash
git add src/Includes/Template/SPG_Template_Renderer.php tests/TemplateRendererTest.php
git commit -m "feat: add template source resolution to SPG_Template_Renderer"
```

---

### Task 6: Template post resolution

**Files:**
- Modify: `src/Includes/Template/SPG_Template_Renderer.php`
- Modify: `tests/TemplateRendererTest.php`

- [ ] **Step 1: Add the failing tests**

Append these methods inside `class TemplateRendererTest` in `tests/TemplateRendererTest.php`:

```php
    // --- resolve_template_post -------------------------------------------

    public function test_resolves_the_real_post_when_template_page_is_set() {
        SPG_Test_State::$posts[7] = new WP_Post(['ID' => 7, 'post_title' => 'Real Page']);
        $post = $this->renderer()->resolve_template_post(['template_source' => 'code', 'template_page' => 7]);
        $this->assertSame(7, $post->ID);
        $this->assertSame('Real Page', $post->post_title);
    }

    public function test_elementor_without_a_page_resolves_to_null() {
        $this->assertNull($this->renderer()->resolve_template_post(['template_source' => 'elementor']));
    }

    public function test_elementor_with_a_missing_page_resolves_to_null() {
        $this->assertNull($this->renderer()->resolve_template_post([
            'template_source' => 'elementor',
            'template_page'   => 999,
        ]));
    }

    public function test_builds_synthetic_post_from_set_fields() {
        $post = $this->renderer()->resolve_template_post([
            'template_source' => 'code',
            'virtual_title'   => 'Product {{spg_name}}',
            'virtual_excerpt' => 'Buy {{spg_name}}',
            'date_created'    => '2026-01-01 00:00:00',
            'last_updated'    => '2026-02-02 00:00:00',
        ]);

        $this->assertSame('Product {{spg_name}}', $post->post_title);
        $this->assertSame('Buy {{spg_name}}', $post->post_excerpt);
        $this->assertSame('', $post->post_content);
        $this->assertSame('spg_virtual_page', $post->post_type);
        $this->assertSame('publish', $post->post_status);
        $this->assertSame('2026-01-01 00:00:00', $post->post_date);
        $this->assertSame('2026-02-02 00:00:00', $post->post_modified_gmt);
    }

    public function test_synthetic_title_falls_back_to_set_name() {
        $post = $this->renderer()->resolve_template_post([
            'template_source' => 'code',
            'virtual_title'   => '   ',
            'set_name'        => 'My Set',
        ]);
        $this->assertSame('My Set', $post->post_title);
    }

    public function test_synthetic_post_is_used_when_template_page_is_missing_from_db() {
        $post = $this->renderer()->resolve_template_post([
            'template_source' => 'code',
            'template_page'   => 999,
            'set_name'        => 'Fallback Set',
        ]);
        $this->assertSame('Fallback Set', $post->post_title);
    }
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `tools/phpunit/vendor/bin/phpunit --filter TemplateRendererTest`
Expected: FAIL — `Call to undefined method ...::resolve_template_post()`

- [ ] **Step 3: Write the implementation**

Add these methods to `SPG_Template_Renderer`, after `uses_synthetic_post()`:

```php
    /**
     * The post that supplies title, excerpt, author and dates for this set.
     *
     * Returns the real page when template_page points at one. Otherwise, for
     * code and theme-file sets, returns a synthetic post built from the set so
     * every caller keeps receiving the same type. Elementor sets require a real
     * page and get null.
     *
     * @param array $set
     * @return WP_Post|null
     */
    public function resolve_template_post( array $set ) {
        $template_page_id = isset( $set['template_page'] ) ? (int) $set['template_page'] : 0;

        if ( $template_page_id > 0 ) {
            $post = get_post( $template_page_id );
            if ( $post ) {
                return $post;
            }
        }

        if ( self::SOURCE_ELEMENTOR === self::get_source( $set ) ) {
            return null;
        }

        return $this->build_synthetic_post( $set );
    }

    /**
     * @param array $set
     * @return WP_Post
     */
    private function build_synthetic_post( array $set ) {
        $title = trim( (string) ( isset( $set['virtual_title'] ) ? $set['virtual_title'] : '' ) );
        if ( '' === $title ) {
            $title = (string) ( isset( $set['set_name'] ) ? $set['set_name'] : '' );
        }

        $created  = (string) ( isset( $set['date_created'] ) ? $set['date_created'] : current_time( 'mysql' ) );
        $modified = (string) ( isset( $set['last_updated'] ) ? $set['last_updated'] : $created );

        return new WP_Post(
            (object) array(
                // Never queried; create_virtual_post() assigns the same constant.
                'ID'                => 2000000000,
                'post_author'       => 0,
                'post_date'         => $created,
                'post_date_gmt'     => $created,
                'post_content'      => '',
                'post_title'        => $title,
                'post_excerpt'      => (string) ( isset( $set['virtual_excerpt'] ) ? $set['virtual_excerpt'] : '' ),
                'post_status'       => 'publish',
                'comment_status'    => 'closed',
                'ping_status'       => 'closed',
                'post_name'         => '',
                'post_modified'     => $modified,
                'post_modified_gmt' => $modified,
                'post_parent'       => 0,
                'guid'              => '',
                'menu_order'        => 0,
                'post_type'         => 'spg_virtual_page',
                'post_mime_type'    => '',
                'comment_count'     => 0,
                'filter'            => 'raw',
            )
        );
    }
```

- [ ] **Step 4: Run the tests to verify they pass**

Run: `tools/phpunit/vendor/bin/phpunit --filter TemplateRendererTest`
Expected: `OK (16 tests, ...)`

- [ ] **Step 5: Commit**

```bash
git add src/Includes/Template/SPG_Template_Renderer.php tests/TemplateRendererTest.php
git commit -m "feat: resolve real or synthetic template posts"
```

---

### Task 7: Body rendering

**Files:**
- Modify: `src/Includes/Template/SPG_Template_Renderer.php`
- Modify: `tests/TemplateRendererTest.php`
- Create: `tests/fixtures/fragment-ok.php`
- Create: `tests/fixtures/fragment-throws.php`

- [ ] **Step 1: Create the fixture fragments**

Create `tests/fixtures/fragment-ok.php`:

```php
<?php
/**
 * SPG Template: Fixture OK
 */
?>
<article data-set="<?php echo (int) $spg_set_id; ?>">
    <h1>{{spg_name}}</h1>
    <span class="city"><?php spg_the_field( 'city' ); ?></span>
    <span class="raw"><?php echo $spg_row['city']; ?></span>
    <span class="post"><?php echo $spg_post->post_title; ?></span>
</article>
```

Create `tests/fixtures/fragment-throws.php`:

```php
<?php
/**
 * SPG Template: Fixture Throws
 */
echo 'partial output that must be discarded';
throw new RuntimeException( 'fragment blew up' );
```

- [ ] **Step 2: Add the failing tests**

Append these methods inside `class TemplateRendererTest`:

```php
    // --- render_body ------------------------------------------------------

    public function test_code_source_returns_the_stored_template_verbatim() {
        $body = $this->renderer()->render_body(
            ['template_source' => 'code', 'code_template' => '<p>{{spg_name}}</p>'],
            new WP_Post(['ID' => 1]),
            ['name' => 'Acme'],
            3
        );
        // Placeholders stay intact: Twig runs later, in filter_the_content().
        $this->assertSame('<p>{{spg_name}}</p>', $body);
    }

    public function test_elementor_source_falls_back_to_post_content() {
        $body = $this->renderer()->render_body(
            ['template_source' => 'elementor'],
            new WP_Post(['ID' => 1, 'post_content' => '<p>from page</p>']),
            [],
            0
        );
        $this->assertSame('<p>from page</p>', $body);
    }

    public function test_theme_fragment_executes_php_and_keeps_placeholders() {
        SPG_Test_State::$located['fragment-ok.php'] = __DIR__ . '/fixtures/fragment-ok.php';

        $body = $this->renderer()->render_body(
            ['template_source' => 'theme_file', 'theme_template_file' => 'fragment-ok.php'],
            new WP_Post(['ID' => 1, 'post_title' => 'Tmpl']),
            ['city' => 'Jakarta'],
            9
        );

        $this->assertStringContainsString('{{spg_name}}', $body, 'Twig placeholders must survive');
        $this->assertStringContainsString('data-set="9"', $body, '$spg_set_id must be in scope');
        $this->assertStringContainsString('<span class="city">Jakarta</span>', $body, 'spg_the_field must work');
        $this->assertStringContainsString('<span class="raw">Jakarta</span>', $body, '$spg_row must be in scope');
        $this->assertStringContainsString('<span class="post">Tmpl</span>', $body, '$spg_post must be in scope');
    }

    public function test_theme_fragment_row_is_cleared_afterwards() {
        SPG_Test_State::$located['fragment-ok.php'] = __DIR__ . '/fixtures/fragment-ok.php';
        $this->renderer()->render_body(
            ['template_source' => 'theme_file', 'theme_template_file' => 'fragment-ok.php'],
            new WP_Post(['ID' => 1]),
            ['city' => 'Jakarta'],
            1
        );
        $this->assertSame('', spg_field('city'), 'Row must not leak past the include');
    }

    public function test_throwing_fragment_yields_empty_body_and_discards_output() {
        SPG_Test_State::$located['boom.php'] = __DIR__ . '/fixtures/fragment-throws.php';

        $body = $this->renderer()->render_body(
            ['template_source' => 'theme_file', 'theme_template_file' => 'boom.php'],
            new WP_Post(['ID' => 1, 'post_content' => 'ignored']),
            [],
            0
        );

        $this->assertSame('', $body);
        $this->assertStringNotContainsString('partial output', $body);
    }

    public function test_missing_theme_file_falls_back_to_post_content() {
        $body = $this->renderer()->render_body(
            ['template_source' => 'theme_file', 'theme_template_file' => 'nope.php'],
            new WP_Post(['ID' => 1, 'post_content' => '<p>fallback</p>']),
            [],
            0
        );
        $this->assertSame('<p>fallback</p>', $body);
    }
```

- [ ] **Step 3: Run the tests to verify they fail**

Run: `tools/phpunit/vendor/bin/phpunit --filter TemplateRendererTest`
Expected: FAIL — `Call to undefined method ...::render_body()`

- [ ] **Step 4: Write the implementation**

Add these methods to `SPG_Template_Renderer`, after `resolve_template_post()`:

```php
    /**
     * The raw body for this set, with {{spg_}} placeholders still intact.
     *
     * Twig deliberately runs later, in filter_the_content(), which preserves
     * the existing wpautop -> Twig -> do_shortcode ordering on the_content.
     *
     * @param array   $set
     * @param WP_Post $template_post
     * @param array   $row           Needed by theme fragments, ignored elsewhere.
     * @param int     $set_id        Exposed to fragments as $spg_set_id.
     * @return string
     */
    public function render_body( array $set, WP_Post $template_post, array $row, $set_id = 0 ) {
        switch ( self::get_source( $set ) ) {
            case self::SOURCE_CODE:
                return (string) ( isset( $set['code_template'] ) ? $set['code_template'] : '' );

            case self::SOURCE_THEME_FILE:
                return $this->render_theme_file( $set, $template_post, $row, $set_id );

            case self::SOURCE_ELEMENTOR:
            default:
                return $this->render_elementor( $template_post );
        }
    }

    /**
     * @param WP_Post $template_post
     * @return string
     */
    private function render_elementor( WP_Post $template_post ) {
        if ( class_exists( '\Elementor\Plugin' ) ) {
            $html = \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $template_post->ID );
            if ( ! empty( $html ) ) {
                return $html;
            }
        }

        return (string) $template_post->post_content;
    }

    /**
     * @return string
     */
    private function render_theme_file( array $set, WP_Post $template_post, array $row, $set_id ) {
        $file = $this->scanner->resolve( isset( $set['theme_template_file'] ) ? $set['theme_template_file'] : '' );

        if ( false === $file ) {
            $this->log( 'theme template not found: ' . (string) ( isset( $set['theme_template_file'] ) ? $set['theme_template_file'] : '' ) );

            return (string) $template_post->post_content;
        }

        return $this->include_fragment( $file, $row, $template_post, (int) $set_id );
    }

    /**
     * Execute a fragment and capture its output.
     *
     * A PHP parse error in the file cannot be caught and will still fatal, the
     * same as any other theme file. Everything throwable is contained here.
     *
     * @return string
     */
    private function include_fragment( $file, array $row, WP_Post $template_post, $set_id ) {
        // Names the fragment contract promises; used by the included file.
        $spg_row    = $row;
        $spg_post   = $template_post;
        $spg_set_id = $set_id;

        spg_set_current_row( $row );
        ob_start();

        try {
            include $file;
        } catch ( \Throwable $e ) {
            ob_end_clean();
            spg_set_current_row( null );
            $this->log( 'theme template threw: ' . $e->getMessage() );

            return '';
        }

        $output = ob_get_clean();
        spg_set_current_row( null );

        return (string) $output;
    }

    private function log( $message ) {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( 'SPG: ' . $message );
        }
    }
```

- [ ] **Step 5: Run the tests to verify they pass**

Run: `tools/phpunit/vendor/bin/phpunit`
Expected: all suites green, `OK (48 tests, ...)` — 2 smoke, 9 sanitiser, 8 scanner, 7 helpers, 22 renderer

- [ ] **Step 6: Commit**

```bash
git add src/Includes/Template/SPG_Template_Renderer.php tests/TemplateRendererTest.php tests/fixtures/
git commit -m "feat: render bodies from Elementor, code editor or theme fragment"
```

---

### Task 8: Wire the renderer into the public request path

**Files:**
- Modify: `src/Public_Dir/Simplify_Pages_Generator_Public.php:153-175` (`detect_and_prepare_virtual_request`)
- Modify: `src/Public_Dir/Simplify_Pages_Generator_Public.php:177-226` (`setup_virtual_page_query`)

- [ ] **Step 1: Add the imports and new state**

At the top of `src/Public_Dir/Simplify_Pages_Generator_Public.php`, add to the existing `use` block:

```php
use SimplifyPagesGenerator\Includes\Template\SPG_Template_Renderer;
```

Then add these properties beside `$virtual_seo_data`:

```php
    /** @var array|null Settings of the set serving this request. */
    private $virtual_set = null;

    /** @var int|string|null Key of the set serving this request. */
    private $virtual_set_id = null;

    /** @var \WP_Post|null Resolved template post, real or synthetic. */
    private $virtual_template_post = null;

    /** @var bool Whether wpautop was removed and must be restored. */
    private $restore_wpautop = false;

    /** @var SPG_Template_Renderer|null */
    private $renderer = null;
```

And add this accessor near the other private helpers:

```php
    private function renderer() {
        if ( null === $this->renderer ) {
            $this->renderer = new SPG_Template_Renderer();
        }

        return $this->renderer;
    }
```

- [ ] **Step 2: Replace the request-detection guard**

In `detect_and_prepare_virtual_request()`, replace the whole `foreach` body with:

```php
        foreach ($all_settings as $set_id => $set) {
            if (empty($set['url_format'])) continue;
            // Replaces the old "must have a template_page" guard: code and
            // theme-file sets are valid without one.
            if (!$this->renderer()->has_usable_template($set)) continue;

            $slug_map = $this->get_slug_map_for_set($set, $set_id);
            if (empty($slug_map) || !isset($slug_map[$requested_path])) continue;

            $row = $slug_map[$requested_path];
            $template_post = $this->renderer()->resolve_template_post($set);
            if ($template_post) {
                $this->virtual_post_to_display = $this->create_virtual_post($template_post, $row, $set);
                $this->current_virtual_page_row = $row;
                $this->virtual_template_page_id = isset($set['template_page']) ? (int)$set['template_page'] : 0;
                $this->virtual_template_post = $template_post;
                $this->virtual_set = $set;
                $this->virtual_set_id = $set_id;
                $this->virtual_seo_data = $this->get_seo_meta_data($template_post, $set);
            }
            return;
        }
```

- [ ] **Step 3: Replace the Elementor block in setup_virtual_page_query**

In `setup_virtual_page_query()`, replace this block:

```php
        // If the template page is built with Elementor, use its rendered output.
        // Otherwise keep the template's own post_content (set in create_virtual_post)
        // so non-Elementor template pages still render instead of going blank.
        if (class_exists('\Elementor\Plugin')) {
            $elementor_html_content = \Elementor\Plugin::$instance->frontend->get_builder_content_for_display($this->virtual_template_page_id);
            if (!empty($elementor_html_content)) {
                $this->virtual_post_to_display->post_content = $elementor_html_content;
            }
        }
```

with:

```php
        // The renderer decides whether the body comes from Elementor, the admin
        // code editor, or a theme fragment. An empty result keeps whatever
        // create_virtual_post() already put in post_content.
        $body = $this->renderer()->render_body(
            (array) $this->virtual_set,
            $this->virtual_template_post,
            (array) $this->current_virtual_page_row,
            $this->virtual_set_id
        );
        if ('' !== $body) {
            $this->virtual_post_to_display->post_content = $body;
        }
```

- [ ] **Step 4: Verify the file parses**

Run: `php -l src/Public_Dir/Simplify_Pages_Generator_Public.php`
Expected: `No syntax errors detected`

- [ ] **Step 5: Commit**

```bash
git add src/Public_Dir/Simplify_Pages_Generator_Public.php
git commit -m "refactor: route virtual page bodies through SPG_Template_Renderer"
```

---

### Task 9: wpautop removal and restoration

**Files:**
- Modify: `src/Public_Dir/Simplify_Pages_Generator_Public.php` (`setup_virtual_page_query`, `filter_the_content`)

- [ ] **Step 1: Remove wpautop for code-authored bodies**

In `setup_virtual_page_query()`, directly after the `$body` block added in Task 8, insert:

```php
        // wpautop is registered on the_content at priority 10 ahead of our own
        // filter, so it would inject <p>/<br> into hand-written markup. Drop it
        // here; filter_the_content() puts it back once our content is done, so
        // sidebar widgets calling the_content() on other posts keep theirs.
        if (SPG_Template_Renderer::SOURCE_ELEMENTOR !== SPG_Template_Renderer::get_source((array) $this->virtual_set)) {
            $this->restore_wpautop = (bool) remove_filter('the_content', 'wpautop');
        }
```

- [ ] **Step 2: Restore it after our content is rendered**

Replace `filter_the_content()` entirely with:

```php
    public function filter_the_content($content) {
        if ($this->virtual_post_to_display !== null && is_main_query() && in_the_loop()) {
            $rendered = $this->render_with_data($content, $this->current_virtual_page_row);

            // Put wpautop back now that our markup is past it, so any later
            // the_content() call in the page still gets paragraph handling.
            if ($this->restore_wpautop) {
                add_filter('the_content', 'wpautop');
                $this->restore_wpautop = false;
            }

            return $rendered;
        }
        return $content;
    }
```

- [ ] **Step 3: Verify the file parses**

Run: `php -l src/Public_Dir/Simplify_Pages_Generator_Public.php`
Expected: `No syntax errors detected`

- [ ] **Step 4: Commit**

```bash
git add src/Public_Dir/Simplify_Pages_Generator_Public.php
git commit -m "fix: keep wpautop from mangling hand-written template markup"
```

---

### Task 10: SEO metadata for synthetic posts

**Files:**
- Modify: `src/Public_Dir/Simplify_Pages_Generator_Public.php:421` (`get_seo_meta_data`)

- [ ] **Step 1: Change the signature and add the synthetic branch**

Replace `get_seo_meta_data()` with:

```php
    /**
     * @param \WP_Post|null $template_post Resolved template post, real or synthetic.
     * @param array         $set           The set being served.
     * @return array{title:string,description:string}
     */
    private function get_seo_meta_data($template_post, array $set) {
        $seo_data = ['title' => '', 'description' => ''];
        if (!$template_post) { return $seo_data; }

        // A synthetic post has no row in wp_posts, so every get_post_meta()
        // below would miss. Its metadata lives on the set instead.
        if (SPG_Template_Renderer::uses_synthetic_post($set)) {
            $seo_data['title']       = (string) $template_post->post_title;
            $seo_data['description'] = (string) $template_post->post_excerpt;
            return $seo_data;
        }

        $template_id = $template_post->ID;
        if (defined('WPSEO_VERSION')) { $yoast_title = get_post_meta($template_id, '_yoast_wpseo_title', true); $seo_data['title'] = $yoast_title; $seo_data['description'] = (string)get_post_meta($template_id, '_yoast_wpseo_metadesc', true); }
        elseif (defined('RANK_MATH_VERSION')) { $seo_data['title'] = (string)get_post_meta($template_id, 'rank_math_title', true); $seo_data['description'] = (string)get_post_meta($template_id, 'rank_math_description', true); }
        elseif (defined('AIOSEO_VERSION')) { $aioseo_post_data = get_post_meta($template_id, '_aioseo_meta', true); $aioseo_meta = $aioseo_post_data ? json_decode($aioseo_post_data, true) : []; $seo_data['title'] = !empty($aioseo_meta['title']) ? (string)$aioseo_meta['title'] : (string)get_the_title($template_id); $seo_data['description'] = isset($aioseo_meta['description']) ? (string)$aioseo_meta['description'] : ''; }
        else { $seo_data['title'] = $template_post->post_title; $seo_data['description'] = $template_post->post_excerpt; }

        return $seo_data;
    }
```

Note: the unused `$rank_math_options` local from the original Rank Math branch is dropped; it was assigned and never read.

- [ ] **Step 2: Confirm the only caller was already updated**

Run: `grep -n "get_seo_meta_data" src/Public_Dir/Simplify_Pages_Generator_Public.php`
Expected: exactly two lines — the definition, and the call in `detect_and_prepare_virtual_request()` already passing `($template_post, $set)` from Task 8.

- [ ] **Step 3: Verify the file parses**

Run: `php -l src/Public_Dir/Simplify_Pages_Generator_Public.php`
Expected: `No syntax errors detected`

- [ ] **Step 4: Commit**

```bash
git add src/Public_Dir/Simplify_Pages_Generator_Public.php
git commit -m "fix: source SEO metadata from the set for synthetic template posts"
```

---

### Task 11: Sitemap and search adjustments

**Files:**
- Modify: `src/Public_Dir/Simplify_Pages_Generator_Public.php` (`generate_sitemap`, `include_virtual_pages_in_search_results`)

- [ ] **Step 1: Fall back to the set's own timestamp for lastmod**

In `generate_sitemap()`, replace:

```php
        $template_post = !empty($set['template_page']) ? get_post((int) $set['template_page']) : null;
        $lastmod_source = ($template_post && !empty($template_post->post_modified_gmt) && $template_post->post_modified_gmt !== '0000-00-00 00:00:00')
            ? strtotime($template_post->post_modified_gmt . ' UTC')
            : time();
        $lastmod = gmdate('c', $lastmod_source);
```

with:

```php
        $template_post = !empty($set['template_page']) ? get_post((int) $set['template_page']) : null;
        if ($template_post && !empty($template_post->post_modified_gmt) && $template_post->post_modified_gmt !== '0000-00-00 00:00:00') {
            $lastmod_source = strtotime($template_post->post_modified_gmt . ' UTC');
        } elseif (!empty($set['last_updated'])) {
            // Synthetic template posts have no wp_posts row; the set's own
            // last_updated is the closest honest signal of change.
            $lastmod_source = strtotime($set['last_updated']);
        } else {
            $lastmod_source = time();
        }
        $lastmod = gmdate('c', $lastmod_source ?: time());
```

- [ ] **Step 2: Let search resolve synthetic template posts too**

In `include_virtual_pages_in_search_results()`, replace:

```php
            if (empty($set['include_in_search']) || empty($set['template_page']) || empty($set['url_format'])) continue;
            $template_post = get_post((int)$set['template_page']);
            if (!$template_post) continue;
```

with:

```php
            if (empty($set['include_in_search']) || empty($set['url_format'])) continue;
            if (!$this->renderer()->has_usable_template($set)) continue;
            $template_post = $this->renderer()->resolve_template_post($set);
            if (!$template_post) continue;
```

- [ ] **Step 3: Verify the file parses**

Run: `php -l src/Public_Dir/Simplify_Pages_Generator_Public.php`
Expected: `No syntax errors detected`

- [ ] **Step 4: Run the full test suite for regressions**

Run: `tools/phpunit/vendor/bin/phpunit`
Expected: all green

- [ ] **Step 5: Commit**

```bash
git add src/Public_Dir/Simplify_Pages_Generator_Public.php
git commit -m "fix: support synthetic template posts in sitemap and search"
```

---

### Task 12: Persist the new settings

**Files:**
- Modify: `src/Admin/Simplify_Pages_Generator_Admin.php:282` (`save_settings`)

- [ ] **Step 1: Import the sanitiser**

Add to the `use` block at the top of `src/Admin/Simplify_Pages_Generator_Admin.php`:

```php
use SimplifyPagesGenerator\Includes\Template\SPG_Code_Template_Sanitizer;
use SimplifyPagesGenerator\Includes\Template\SPG_Template_Renderer;
```

- [ ] **Step 2: Add the five new fields**

In `save_settings()`, inside the `$sanitized_set_data` array, insert after the `'template_page'` line:

```php
            'template_source'          => $this->sanitize_template_source($_POST),
            'code_template'            => isset($_POST['code_template']) ? (new SPG_Code_Template_Sanitizer())->sanitize(wp_unslash($_POST['code_template'])) : '',
            'theme_template_file'      => isset($_POST['theme_template_file']) ? sanitize_text_field(wp_unslash($_POST['theme_template_file'])) : '',
            'virtual_title'            => isset($_POST['virtual_title']) ? sanitize_text_field(wp_unslash($_POST['virtual_title'])) : '',
            'virtual_excerpt'          => isset($_POST['virtual_excerpt']) ? sanitize_textarea_field(wp_unslash($_POST['virtual_excerpt'])) : '',
```

- [ ] **Step 3: Add the source whitelist helper**

Add this private method to the class:

```php
    /**
     * Only ever store a source the renderer recognises; anything else would
     * silently fall back to Elementor at render time.
     *
     * @param array $post_data
     * @return string
     */
    private function sanitize_template_source($post_data) {
        $allowed = array(
            SPG_Template_Renderer::SOURCE_ELEMENTOR,
            SPG_Template_Renderer::SOURCE_CODE,
            SPG_Template_Renderer::SOURCE_THEME_FILE,
        );
        $value = isset($post_data['template_source'])
            ? sanitize_text_field(wp_unslash($post_data['template_source']))
            : SPG_Template_Renderer::SOURCE_ELEMENTOR;

        return in_array($value, $allowed, true) ? $value : SPG_Template_Renderer::SOURCE_ELEMENTOR;
    }
```

- [ ] **Step 4: Verify the file parses**

Run: `php -l src/Admin/Simplify_Pages_Generator_Admin.php`
Expected: `No syntax errors detected`

- [ ] **Step 5: Commit**

```bash
git add src/Admin/Simplify_Pages_Generator_Admin.php
git commit -m "feat: persist template source, code template and metadata settings"
```

---

### Task 13: Save-time validation notices

**Files:**
- Modify: `src/Admin/Simplify_Pages_Generator_Admin.php`

- [ ] **Step 1: Collect notices during save**

In `save_settings()`, immediately before `update_option('spg_settings', $settings);`, insert:

```php
        $this->store_validation_notices($sanitized_set_data);
```

- [ ] **Step 2: Add the validation and notice methods**

Add these methods to the class:

```php
    /**
     * Queue admin notices for a set that saved but cannot render.
     *
     * The set is stored either way so the user does not lose their work; the
     * front end simply skips it until the problem is fixed.
     *
     * @param array $set
     */
    private function store_validation_notices($set) {
        $notices = array();
        $source  = SPG_Template_Renderer::get_source($set);

        if (SPG_Template_Renderer::SOURCE_CODE === $source && '' === trim((string) $set['code_template'])) {
            $notices[] = __('Template Source is set to Code Editor but the template is empty. This set will not serve any pages until you add markup.', 'simplify-pages-generator');
        }

        if (SPG_Template_Renderer::SOURCE_THEME_FILE === $source) {
            $scanner = new \SimplifyPagesGenerator\Includes\Template\SPG_Theme_Template_Scanner();
            if (false === $scanner->resolve($set['theme_template_file'])) {
                $notices[] = __('The selected theme template file could not be found. This set will not serve any pages until you choose an existing file.', 'simplify-pages-generator');
            }
        }

        if (SPG_Template_Renderer::uses_synthetic_post($set) && '' === trim((string) $set['virtual_title'])) {
            $notices[] = __('Page Title is required when no Template Page is selected, otherwise generated pages would have an empty title.', 'simplify-pages-generator');
        }

        if (SPG_Template_Renderer::SOURCE_CODE === $source) {
            $unsafe = (new SPG_Code_Template_Sanitizer())->find_unsafe_tokens($set['code_template']);
            if (!empty($unsafe)) {
                $notices[] = sprintf(
                    /* translators: %s: comma-separated list of template tokens */
                    __('These placeholders are not SPG columns and Twig will render them as empty text: %s. Wrap them in {%% verbatim %%} if they belong to another framework.', 'simplify-pages-generator'),
                    implode(', ', array_slice($unsafe, 0, 5))
                );
            }
        }

        if (!empty($notices)) {
            set_transient('spg_admin_notices_' . get_current_user_id(), $notices, 60);
        }
    }

    /**
     * Render and clear any notices queued by the last save.
     */
    public function render_admin_notices() {
        $key     = 'spg_admin_notices_' . get_current_user_id();
        $notices = get_transient($key);
        if (empty($notices) || !is_array($notices)) {
            return;
        }
        delete_transient($key);

        foreach ($notices as $notice) {
            printf('<div class="notice notice-warning is-dismissible"><p>%s</p></div>', esc_html($notice));
        }
    }
```

- [ ] **Step 3: Hook the notice renderer**

In `register_settings()`, add alongside the other `add_action` calls:

```php
        add_action('admin_notices', array($this, 'render_admin_notices'));
```

- [ ] **Step 4: Verify the file parses**

Run: `php -l src/Admin/Simplify_Pages_Generator_Admin.php`
Expected: `No syntax errors detected`

- [ ] **Step 5: Commit**

```bash
git add src/Admin/Simplify_Pages_Generator_Admin.php
git commit -m "feat: warn when a saved set cannot render"
```

---

### Task 14: Code editor assets and cache flush

**Files:**
- Modify: `src/Admin/Simplify_Pages_Generator_Admin.php:45` (`enqueue_scripts`), `register_settings`

- [ ] **Step 1: Enqueue the code editor**

Replace `enqueue_scripts()` with:

```php
    public function enqueue_scripts($hook) {
        // Only load on our plugin's add/edit page
        if ($hook !== 'toplevel_page_spg-main' && $hook !== 'spg_page_spg-add-new') {
            return;
        }
        wp_enqueue_media(); // Enqueue WordPress media scripts

        // Enqueue Select2
        wp_enqueue_style('select2', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css', array(), '4.1.0-rc.0');
        wp_enqueue_script('select2', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js', array('jquery'), '4.1.0-rc.0', true);

        // CodeMirror for the template editor. wp_enqueue_code_editor() returns
        // false when the user has disabled syntax highlighting in their
        // profile, in which case the field stays a plain textarea.
        $editor_settings = wp_enqueue_code_editor(array('type' => 'text/html'));
        if (false !== $editor_settings) {
            wp_add_inline_script(
                'code-editor',
                sprintf('window.spgCodeEditorSettings = %s;', wp_json_encode($editor_settings)),
                'after'
            );
        }
    }
```

- [ ] **Step 2: Flush the theme template cache when the theme changes**

In `register_settings()`, add:

```php
        add_action('switch_theme', array($this, 'flush_theme_template_cache'));
```

Then add the method:

```php
    /**
     * A new theme means a different set of template files.
     */
    public function flush_theme_template_cache() {
        (new \SimplifyPagesGenerator\Includes\Template\SPG_Theme_Template_Scanner())->flush_cache();
    }
```

- [ ] **Step 3: Verify the file parses**

Run: `php -l src/Admin/Simplify_Pages_Generator_Admin.php`
Expected: `No syntax errors detected`

- [ ] **Step 4: Commit**

```bash
git add src/Admin/Simplify_Pages_Generator_Admin.php
git commit -m "feat: enqueue core code editor and flush template cache on theme switch"
```

---

### Task 15: Template postbox UI

**Files:**
- Modify: `admin/partials/simplify-pages-generator-admin-edit.php`

- [ ] **Step 1: Remove the Template Page row from Project Settings**

In `admin/partials/simplify-pages-generator-admin-edit.php`, delete the entire `<tr>` beginning with `<th scope="row"><?php _e('Template Page', ...)` through its closing `</tr>` (currently lines 128–144). `Entity Type` stays where it is.

- [ ] **Step 2: Insert the Template postbox**

Immediately after the closing `</div>` of the `Project Settings` postbox and before the `<?php if ($set_id !== -1) : ?>` guard, insert:

```php
                        <div class="postbox">
                            <h2 class="hndle"><span><?php _e('Template', 'simplify-pages-generator'); ?></span></h2>
                            <div class="inside">
                                <table class="form-table">
                                    <tr>
                                        <th scope="row"><label for="spg_template_source"><?php _e('Template Source', 'simplify-pages-generator'); ?></label></th>
                                        <td>
                                            <?php $template_source = isset($current_set['template_source']) ? $current_set['template_source'] : 'elementor'; ?>
                                            <select id="spg_template_source" name="template_source">
                                                <option value="elementor" <?php selected($template_source, 'elementor'); ?>><?php _e('Elementor Page', 'simplify-pages-generator'); ?></option>
                                                <option value="code" <?php selected($template_source, 'code'); ?>><?php _e('Code Editor', 'simplify-pages-generator'); ?></option>
                                                <option value="theme_file" <?php selected($template_source, 'theme_file'); ?>><?php _e('Theme File', 'simplify-pages-generator'); ?></option>
                                            </select>
                                            <p class="description"><?php _e('Where the markup for each generated page comes from.', 'simplify-pages-generator'); ?></p>
                                        </td>
                                    </tr>
                                    <tr id="spg_template_page_row">
                                        <th scope="row"><?php _e('Template Page', 'simplify-pages-generator'); ?></th>
                                        <td>
                                            <select id="spg_template_page_select" name="template_page" style="width: 75%;">
                                                <?php
                                                $selected_page_id = isset($current_set['template_page']) ? $current_set['template_page'] : 0;
                                                if ($selected_page_id) {
                                                    $page = get_post($selected_page_id);
                                                    if ($page) {
                                                        echo '<option value="' . esc_attr($page->ID) . '" selected="selected">' . esc_html($page->post_title) . '</option>';
                                                    }
                                                }
                                                ?>
                                            </select>
                                            <a href="<?php echo esc_url(get_edit_post_link($selected_page_id)); ?>" id="spg_edit_template_link" target="_blank" class="button button-secondary" style="margin-left: 10px; <?php echo $selected_page_id ? '' : 'display:none;'; ?>"><?php _e('Edit Page', 'simplify-pages-generator'); ?></a>
                                            <p class="description spg-template-page-optional" style="display:none;"><?php _e('Optional. Leave empty to run without a WordPress page and supply the title below instead.', 'simplify-pages-generator'); ?></p>
                                        </td>
                                    </tr>
                                    <tr id="spg_code_template_row" style="display:none;">
                                        <th scope="row"><label for="spg_code_template"><?php _e('Template Code', 'simplify-pages-generator'); ?></label></th>
                                        <td>
                                            <textarea id="spg_code_template" name="code_template" rows="18" class="large-text code"><?php echo esc_textarea(isset($current_set['code_template']) ? $current_set['code_template'] : ''); ?></textarea>
                                            <p class="description"><?php _e('HTML with Twig placeholders such as <code>{{spg_name}}</code>. Shortcodes work. PHP is not executed and its tags are stripped on save.', 'simplify-pages-generator'); ?></p>
                                        </td>
                                    </tr>
                                    <tr id="spg_theme_file_row" style="display:none;">
                                        <th scope="row"><label for="spg_theme_template_file"><?php _e('Theme File', 'simplify-pages-generator'); ?></label></th>
                                        <td>
                                            <?php
                                            $scanner = new \SimplifyPagesGenerator\Includes\Template\SPG_Theme_Template_Scanner();
                                            $theme_templates = $scanner->get_templates();
                                            $selected_theme_file = isset($current_set['theme_template_file']) ? $current_set['theme_template_file'] : '';
                                            ?>
                                            <select id="spg_theme_template_file" name="theme_template_file">
                                                <option value=""><?php _e('— Select a file —', 'simplify-pages-generator'); ?></option>
                                                <?php foreach ($theme_templates as $relative => $label) : ?>
                                                    <option value="<?php echo esc_attr($relative); ?>" <?php selected($selected_theme_file, $relative); ?>><?php echo esc_html($label . ' (' . $relative . ')'); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <?php if (empty($theme_templates)) : ?>
                                                <p class="description"><?php _e('No theme files declare an SPG template. Add a header comment <code>/* SPG Template: My Layout */</code> to a PHP file in your theme.', 'simplify-pages-generator'); ?></p>
                                            <?php endif; ?>
                                            <?php
                                            if ($selected_theme_file) {
                                                $resolved = $scanner->resolve($selected_theme_file);
                                                if ($resolved) {
                                                    echo '<p class="description" style="color:#1e7e34;">' . esc_html__('Resolved:', 'simplify-pages-generator') . ' <code>' . esc_html($resolved) . '</code></p>';
                                                } else {
                                                    echo '<p class="description" style="color:#b32d2e;"><strong>' . esc_html__('Not found:', 'simplify-pages-generator') . '</strong> <code>' . esc_html($selected_theme_file) . '</code></p>';
                                                }
                                            }
                                            ?>
                                        </td>
                                    </tr>
                                    <tr class="spg-virtual-meta-row" style="display:none;">
                                        <th scope="row"><label for="spg_virtual_title"><?php _e('Page Title', 'simplify-pages-generator'); ?></label></th>
                                        <td>
                                            <input type="text" id="spg_virtual_title" name="virtual_title" class="large-text" value="<?php echo esc_attr(isset($current_set['virtual_title']) ? $current_set['virtual_title'] : ''); ?>" />
                                            <p class="description"><?php _e('Required when no Template Page is selected. Accepts <code>{{spg_column}}</code>.', 'simplify-pages-generator'); ?></p>
                                        </td>
                                    </tr>
                                    <tr class="spg-virtual-meta-row" style="display:none;">
                                        <th scope="row"><label for="spg_virtual_excerpt"><?php _e('Meta Description', 'simplify-pages-generator'); ?></label></th>
                                        <td>
                                            <textarea id="spg_virtual_excerpt" name="virtual_excerpt" rows="3" class="large-text"><?php echo esc_textarea(isset($current_set['virtual_excerpt']) ? $current_set['virtual_excerpt'] : ''); ?></textarea>
                                            <p class="description"><?php _e('Accepts <code>{{spg_column}}</code>.', 'simplify-pages-generator'); ?></p>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>
```

- [ ] **Step 3: Add the toggling JavaScript**

Inside the existing `jQuery(document).ready(function($) { ... })` block, immediately after the `toggleSourceFields();` / `$('#spg_source_type').on('change', toggleSourceFields);` pair, insert:

```javascript
        // Template source switching. Mirrors toggleSourceFields() above so the
        // page has one consistent show/hide idiom.
        function toggleTemplateSourceFields() {
            const source = $('#spg_template_source').val();
            const isElementor = source === 'elementor';

            $('#spg_code_template_row').toggle(source === 'code');
            $('#spg_theme_file_row').toggle(source === 'theme_file');
            $('.spg-template-page-optional').toggle(!isElementor);

            // Metadata fields only matter when there is no page to take it from.
            const hasPage = !!$('#spg_template_page_select').val();
            $('.spg-virtual-meta-row').toggle(!isElementor && !hasPage);
        }

        toggleTemplateSourceFields();
        $('#spg_template_source').on('change', toggleTemplateSourceFields);
        $('#spg_template_page_select').on('change', toggleTemplateSourceFields);

        // Initialise CodeMirror when core provided settings and the editor is
        // actually on screen; initialising a hidden textarea mis-measures it.
        let spgEditorInstance = null;
        function initCodeEditor() {
            if (spgEditorInstance || !window.spgCodeEditorSettings || !wp.codeEditor) {
                return;
            }
            if (!$('#spg_code_template_row').is(':visible')) {
                return;
            }
            spgEditorInstance = wp.codeEditor.initialize($('#spg_code_template'), window.spgCodeEditorSettings);
        }

        initCodeEditor();
        $('#spg_template_source').on('change', initCodeEditor);
```

- [ ] **Step 4: Verify the partial parses**

Run: `php -l admin/partials/simplify-pages-generator-admin-edit.php`
Expected: `No syntax errors detected`

- [ ] **Step 5: Verify the inline JavaScript parses**

Run:

```bash
sed -n '/<script type="text\/javascript">/,/<\/script>/p' admin/partials/simplify-pages-generator-admin-edit.php \
  | sed '1d;$d' \
  | php -r 'echo preg_replace("/<\?php.*?\?>/s","0",stream_get_contents(STDIN));' > /tmp/spg-adminjs.js
node --check /tmp/spg-adminjs.js
```

Expected: no output (a clean parse)

- [ ] **Step 6: Commit**

```bash
git add admin/partials/simplify-pages-generator-admin-edit.php
git commit -m "feat: add Template postbox with source switching and code editor"
```

---

### Task 16: Documentation and manual verification

**Files:**
- Create: `docs/theme-templates.md`
- Create: `docs/superpowers/plans/2026-07-27-manual-verification.md`

- [ ] **Step 1: Write the theme template guide**

Create `docs/theme-templates.md`:

````markdown
# Writing an SPG theme template

Declare a PHP file in your theme (root, or one directory deep such as `spg/`):

```php
<?php
/**
 * SPG Template: Product Layout
 */
```

It appears in **SPG → your set → Template → Theme File** once saved.

## What is in scope

| Symbol | Contents |
|---|---|
| `$spg_row` | The data row, keyed by original column names |
| `$spg_set_id` | The set's ID |
| `$spg_post` | The resolved template post |
| `spg_field( $key, $default = '' )` | Raw value; escape it yourself |
| `spg_the_field( $key )` | Echoes the value already escaped |

## Example

```php
<article class="product">
    <h1>{{spg_name}}</h1>
    <img src="<?php echo esc_url( spg_field( 'image_url' ) ); ?>" alt="">
    <?php if ( spg_field( 'discount' ) ) : ?>
        <span class="badge">{{spg_discount}}% off</span>
    <?php endif; ?>
</article>
```

## Rules

The file is a **body fragment**. Do not call `get_header()`, `get_footer()`,
`wp_redirect()` or `exit`. Avoid loop functions such as `the_post()`: the file
is included on the `wp` hook, before the loop runs.

That timing is useful, though — `wp` fires before `wp_head()`, so
`wp_enqueue_style()` and `wp_enqueue_script()` called from the fragment work.

## The `{{ }}` hazard

Twig runs over this file's **output**. Any literal `{{ ... }}` you emit — Alpine,
Vue, Handlebars — is consumed by Twig and rendered as an empty string, with no
error. Wrap those regions:

```
{% verbatim %}
<div x-text="{{ user.name }}"></div>
{% endverbatim %}
```
````

- [ ] **Step 2: Write the manual verification checklist**

Create `docs/superpowers/plans/2026-07-27-manual-verification.md`:

```markdown
# Manual verification: code & theme-file template sources

Run against the local Herd site. Tick each line.

## Regression — nothing existing changed
- [ ] An existing Elementor set renders exactly as before
- [ ] Its SEO title/description are unchanged (view source)
- [ ] Its sitemap still lists every URL
- [ ] Elementor SPG visibility conditions still hide/show correctly per row

## Code Editor source
- [ ] Set Template Source to Code Editor; the code field appears with syntax highlighting
- [ ] Saving `<?php echo 1; ?><p>{{spg_name}}</p>` strips the PHP tags
- [ ] The generated page renders inside the theme layout, header and footer present
- [ ] `{{spg_column}}` is substituted per row
- [ ] A shortcode in the template is executed
- [ ] Hand-written markup is NOT broken up by stray `<p>`/`<br>`
- [ ] A sidebar widget on the same page still has its paragraphs (wpautop restored)
- [ ] Saving a template containing `{{ user.name }}` raises the warning notice

## Theme File source
- [ ] A theme file with `/* SPG Template: ... */` appears in the dropdown
- [ ] The resolved absolute path is shown in green
- [ ] Deleting the file makes the path show in red and the set stops serving
- [ ] `$spg_row`, `$spg_set_id`, `$spg_post` are all populated
- [ ] `spg_the_field()` escapes; `spg_field()` returns raw
- [ ] `wp_enqueue_style()` called inside the fragment actually loads
- [ ] A child theme copy overrides the parent version

## No Template Page
- [ ] Clearing Template Page reveals Page Title and Meta Description
- [ ] Saving with an empty Page Title raises the required-field notice
- [ ] `{{spg_column}}` works in both metadata fields
- [ ] `<title>` and `<meta name="description">` are correct in page source
- [ ] Sitemap `<lastmod>` reflects the set's last_updated, not the current time
- [ ] The set's pages appear in site search when Include in search is on
```

- [ ] **Step 3: Run the full test suite one last time**

Run: `tools/phpunit/vendor/bin/phpunit`
Expected: all green

- [ ] **Step 4: Lint every PHP file**

Run:

```bash
for f in simplify-pages-generator.php admin/partials/*.php includes/*.php includes/elementor/*.php src/Admin/*.php src/Includes/*.php src/Includes/Elementor/*.php src/Includes/Template/*.php src/Public_Dir/*.php; do php -l "$f"; done | grep -v "No syntax errors" || echo "all files OK"
```

Expected: `all files OK`

- [ ] **Step 5: Commit**

```bash
git add docs/
git commit -m "docs: add theme template guide and manual verification checklist"
```

- [ ] **Step 6: Work through the manual checklist**

Open `docs/superpowers/plans/2026-07-27-manual-verification.md` and verify every line on the running site. Anything that fails is a bug in this plan's implementation, not a checklist error — fix it before considering the feature done.

---

## Self-Review

**Spec coverage.** Every spec section maps to a task: renderer and dispatch → Tasks 5–7; synthetic post → Task 6; pipeline and `wpautop` → Tasks 8–9; settings schema → Task 12; backward compatibility → Task 5 (`get_source` default) and Task 8 (guard); admin reorganisation, editor, sanitisation, theme dropdown → Tasks 12–15; validation notices → Task 13; theme file contract and helpers → Tasks 4, 7, 16; error handling → Tasks 7, 11, 13; testing → Tasks 1–7 automated, Task 16 manual. The `get_seo_meta_data()` refactor called out in the spec is Task 10.

**Naming consistency.** `SPG_Template_Renderer::get_source()`, `has_usable_template()`, `uses_synthetic_post()`, `resolve_template_post()` and `render_body()` are used with identical names and signatures in Tasks 5–15. `SPG_Theme_Template_Scanner::get_templates()`, `flush_cache()` and `resolve()` likewise. `SPG_Code_Template_Sanitizer::sanitize()` and `find_unsafe_tokens()` likewise. Setting keys (`template_source`, `code_template`, `theme_template_file`, `virtual_title`, `virtual_excerpt`) match the spec table exactly.

**Known constraint carried forward.** `SPG_Test_State` stubs `wp_kses_post()` approximately; it strips `<script>`/`<style>`, which is the only behaviour the sanitiser test depends on. Real kses behaviour is covered by the manual checklist, not the unit suite.
