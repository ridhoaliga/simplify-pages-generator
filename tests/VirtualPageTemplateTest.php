<?php
use PHPUnit\Framework\TestCase;
use SimplifyPagesGenerator\Public_Dir\Simplify_Pages_Generator_Public;

require_once dirname(__DIR__) . '/src/Public_Dir/Simplify_Pages_Generator_Public.php';

/**
 * A theme's singular templates are written for real posts: they print
 * the_title() in a heading and wrap the content in an <article> carrying a
 * datePublished stamp. A generated landing page supplies its own hero, so those
 * produce a second H1 and a duplicated title above the design.
 *
 * spg-virtual-page.php lets a theme give generated pages a wrapper of their own.
 * The rest of the chain is unchanged so themes that do not opt in are unaffected.
 */
class VirtualPageTemplateTest extends TestCase {

    private Simplify_Pages_Generator_Public $public;

    protected function setUp(): void {
        SPG_Test_State::reset();
        $this->public = new Simplify_Pages_Generator_Public('simplify-pages-generator', '1.1.0');
        $GLOBALS['wp_query'] = (object) ['spg_is_virtual_page' => true];
    }

    protected function tearDown(): void {
        unset($GLOBALS['wp_query']);
    }

    public function test_a_dedicated_spg_template_wins_over_the_theme_singular_chain() {
        SPG_Test_State::$located['spg-virtual-page.php'] = '/theme/spg-virtual-page.php';
        SPG_Test_State::$located['single.php']           = '/theme/single.php';

        $this->assertSame(
            '/theme/spg-virtual-page.php',
            $this->public->force_page_template('/theme/index.php')
        );
    }

    public function test_the_existing_chain_still_applies_when_a_theme_does_not_opt_in() {
        // Exactly today's behaviour: this theme has no page.php, so single.php wins.
        SPG_Test_State::$located['single.php'] = '/theme/single.php';
        SPG_Test_State::$located['index.php']  = '/theme/index.php';

        $this->assertSame(
            '/theme/single.php',
            $this->public->force_page_template('/theme/original.php')
        );
    }

    public function test_page_php_still_outranks_single_php_when_present() {
        SPG_Test_State::$located['page.php']   = '/theme/page.php';
        SPG_Test_State::$located['single.php'] = '/theme/single.php';

        $this->assertSame('/theme/page.php', $this->public->force_page_template('/theme/original.php'));
    }

    public function test_the_original_template_survives_when_the_theme_offers_nothing() {
        $this->assertSame('/theme/original.php', $this->public->force_page_template('/theme/original.php'));
    }

    public function test_a_normal_page_is_left_alone() {
        $GLOBALS['wp_query'] = (object) [];
        SPG_Test_State::$located['spg-virtual-page.php'] = '/theme/spg-virtual-page.php';

        $this->assertSame('/theme/original.php', $this->public->force_page_template('/theme/original.php'));
    }
}
