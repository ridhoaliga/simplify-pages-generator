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
        SPG_Test_State::$posts[5] = new WP_Post(['ID' => 5]);
        $this->assertFalse(SPG_Template_Renderer::uses_synthetic_post(['template_source' => 'code', 'template_page' => 5]));
    }

    public function test_uses_synthetic_post_agrees_with_resolve_for_a_deleted_page() {
        // A template_page pointing at a deleted post still resolves to a
        // synthetic post. If these two disagreed, the SEO branch would query
        // postmeta for an ID no row has and silently return nothing.
        $set = ['template_source' => 'code', 'template_page' => 999, 'set_name' => 'Fallback Set'];

        $this->assertTrue(SPG_Template_Renderer::uses_synthetic_post($set));
        $this->assertSame('Fallback Set', $this->renderer()->resolve_template_post($set)->post_title);
    }

    public function test_theme_file_without_a_page_uses_synthetic_post() {
        $this->assertTrue(SPG_Template_Renderer::uses_synthetic_post(['template_source' => 'theme_file']));
    }

    public function test_non_scalar_source_defaults_without_warning() {
        // Casting an array to string emits a PHP warning that would land in the
        // rendered page under WP_DEBUG_DISPLAY.
        set_error_handler(static function ($no, $str) {
            throw new ErrorException($str);
        });
        try {
            $this->assertSame('elementor', SPG_Template_Renderer::get_source(['template_source' => ['code']]));
        } finally {
            restore_error_handler();
        }
    }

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
        $this->assertSame('2026-02-02 00:00:00', $post->post_modified);

        // The set stores site-local times, so the _gmt fields must be shifted.
        // The bootstrap pins the stub site to Asia/Jakarta (UTC+7).
        $this->assertSame('2025-12-31 17:00:00', $post->post_date_gmt);
        $this->assertSame('2026-02-01 17:00:00', $post->post_modified_gmt);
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

    public function test_theme_fragment_clears_its_explicit_row_slot() {
        // Only the explicit slot is asserted here. spg_get_current_row() falls
        // back to $wp_query->spg_virtual_page_data by design, so on a real
        // request the same row stays reachable after the include - which is
        // correct, not a leak. Clearing wp_query keeps this test honest about
        // which of the two it actually checks.
        unset($GLOBALS['wp_query']);
        SPG_Test_State::$located['fragment-ok.php'] = __DIR__ . '/fixtures/fragment-ok.php';
        $this->renderer()->render_body(
            ['template_source' => 'theme_file', 'theme_template_file' => 'fragment-ok.php'],
            new WP_Post(['ID' => 1]),
            ['city' => 'Jakarta'],
            1
        );
        $this->assertSame('', spg_field('city'), 'The explicit row slot must be cleared');
    }

    public function test_query_data_still_backs_the_helpers_after_the_include() {
        // The documented fallback: on a real request the row remains reachable
        // through the query even once the explicit slot is cleared.
        SPG_Test_State::$located['fragment-ok.php'] = __DIR__ . '/fixtures/fragment-ok.php';
        $GLOBALS['wp_query'] = (object) ['spg_virtual_page_data' => ['city' => 'Jakarta']];

        $this->renderer()->render_body(
            ['template_source' => 'theme_file', 'theme_template_file' => 'fragment-ok.php'],
            new WP_Post(['ID' => 1]),
            ['city' => 'Jakarta'],
            1
        );

        $this->assertSame('Jakarta', spg_field('city'), 'Query fallback must survive');
        unset($GLOBALS['wp_query']);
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

    public function test_fragment_leaving_a_buffer_open_does_not_leak_one() {
        // A stray ob_start() in the fragment would otherwise leave OUR buffer
        // open, swallowing everything WordPress renders after this point.
        SPG_Test_State::$located['leaks.php'] = __DIR__ . '/fixtures/fragment-leaks-buffer.php';
        $before = ob_get_level();

        $body = $this->renderer()->render_body(
            ['template_source' => 'theme_file', 'theme_template_file' => 'leaks.php'],
            new WP_Post(['ID' => 1]),
            [],
            0
        );

        $this->assertSame($before, ob_get_level(), 'Buffer stack must be restored');
        $this->assertStringContainsString('BEFORE', $body, 'Output before the stray ob_start must survive');
        $this->assertStringContainsString('INNER', $body, 'The stray buffer must be folded back in');
    }

    public function test_fragment_closing_our_buffer_does_not_steal_an_outer_one() {
        // The fragment destroys our buffer, so there is nothing of ours left to
        // read. Reading "the current buffer" anyway would hand us output owned
        // by WordPress or the theme.
        SPG_Test_State::$located['overcloses.php'] = __DIR__ . '/fixtures/fragment-overcloses-buffer.php';

        ob_start();
        echo 'OUTER-OUTPUT-THAT-MUST-SURVIVE';
        $before = ob_get_level();

        $body = $this->renderer()->render_body(
            ['template_source' => 'theme_file', 'theme_template_file' => 'overcloses.php'],
            new WP_Post(['ID' => 1]),
            [],
            0
        );

        $level_after = ob_get_level();
        $outer = ob_get_clean();

        $this->assertSame($before, $level_after, 'Buffer stack must be restored');
        $this->assertSame('', $body, 'Nothing of ours survived, so return nothing');
        $this->assertStringContainsString('OUTER-OUTPUT-THAT-MUST-SURVIVE', $outer, 'Outer buffer must not be consumed');
    }

    // No automated test covers the non-removable-buffer case that
    // unwind_buffers() guards against. A fixture exists at
    // tests/fixtures/fragment-unremovable-buffer.php, but the buffer it opens
    // cannot be closed by definition, so it swallows the rest of the process:
    // in-process it eats PHPUnit's own output, and under RunInSeparateProcess
    // PHPUnit exhausts memory trying to capture it. Reproduce by hand with:
    //
    //   php -r 'require "tests/bootstrap.php";
    //     SPG_Test_State::$located["t.php"] = __DIR__."/tests/fixtures/fragment-unremovable-buffer.php";
    //     $r = new SimplifyPagesGenerator\Includes\Template\SPG_Template_Renderer();
    //     var_dump($r->render_body(["template_source"=>"theme_file","theme_template_file"=>"t.php"],
    //       new WP_Post(["ID"=>1]), [], 0));'
    //
    // It must return "" immediately. Before the guard it looped until
    // max_execution_time killed the request.

    public function test_missing_theme_file_falls_back_to_post_content() {
        $body = $this->renderer()->render_body(
            ['template_source' => 'theme_file', 'theme_template_file' => 'nope.php'],
            new WP_Post(['ID' => 1, 'post_content' => '<p>fallback</p>']),
            [],
            0
        );
        $this->assertSame('<p>fallback</p>', $body);
    }
}
