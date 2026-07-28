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

    public function test_the_scan_is_memoised_for_the_request() {
        $scanner = new FakeScanner();
        $scanner->files = ['a.php' => '/theme/a.php'];
        SPG_Test_State::$file_data['/theme/a.php'] = ['name' => 'A'];
        $this->assertSame(['a.php' => 'A'], $scanner->get_templates());

        // Changing the theme underneath must not be picked up by a second call:
        // that is what memoised means.
        $scanner->files = ['b.php' => '/theme/b.php'];
        SPG_Test_State::$file_data['/theme/b.php'] = ['name' => 'B'];
        $this->assertSame(['a.php' => 'A'], $scanner->get_templates());
    }

    public function test_the_scan_is_not_persisted_between_requests() {
        // A stored cache would hide a template file the developer just added,
        // and the dropdown is the only consumer, so nothing is written.
        $scanner = new FakeScanner();
        $scanner->files = ['a.php' => '/theme/a.php'];
        SPG_Test_State::$file_data['/theme/a.php'] = ['name' => 'A'];
        $scanner->get_templates();

        $this->assertSame([], SPG_Test_State::$transients, 'Nothing may be persisted');
    }

    public function test_flush_cache_forces_a_rescan() {
        $scanner = new FakeScanner();
        $scanner->files = ['a.php' => '/theme/a.php'];
        SPG_Test_State::$file_data['/theme/a.php'] = ['name' => 'A'];
        $scanner->get_templates();

        $scanner->files = ['b.php' => '/theme/b.php'];
        SPG_Test_State::$file_data['/theme/b.php'] = ['name' => 'B'];
        $scanner->flush_cache();

        $this->assertSame(['b.php' => 'B'], $scanner->get_templates());
    }

    public function test_flush_cache_also_clears_the_resolve_memo() {
        $scanner = new FakeScanner();
        SPG_Test_State::$located['a.php'] = '/theme/a.php';
        $this->assertSame('/theme/a.php', $scanner->resolve('a.php'));

        unset(SPG_Test_State::$located['a.php']);
        $scanner->flush_cache();

        $this->assertFalse($scanner->resolve('a.php'), 'The resolve memo must be dropped too');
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
