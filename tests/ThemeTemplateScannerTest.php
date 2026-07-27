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

    public function test_resolve_is_memoised_within_the_request() {
        // has_usable_template() calls this once per theme-file set on every
        // front-end request, and each miss costs up to three file_exists().
        // Dropping the stub proves the second call never reached locate_template.
        SPG_Test_State::$located['spg/product.php'] = '/theme/spg/product.php';
        $scanner = new FakeScanner();
        $this->assertSame('/theme/spg/product.php', $scanner->resolve('spg/product.php'));

        SPG_Test_State::$located = [];
        $this->assertSame('/theme/spg/product.php', $scanner->resolve('spg/product.php'));
    }

    public function test_resolve_returns_false_when_not_found() {
        $this->assertFalse((new FakeScanner())->resolve('missing.php'));
    }
}
