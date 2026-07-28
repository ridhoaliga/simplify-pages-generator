<?php
use PHPUnit\Framework\TestCase;
use SimplifyPagesGenerator\Includes\Template\SPG_Template_Renderer;
use SimplifyPagesGenerator\Public_Dir\Simplify_Pages_Generator_Public;

/**
 * Covers get_seo_meta_data(), whose failure mode is silent: against a synthetic
 * template post the old ID-based lookups matched no postmeta row, so pages
 * shipped with empty SEO tags and nothing anywhere reported a problem.
 */
class SeoMetaDataTest extends TestCase {

    protected function setUp(): void {
        SPG_Test_State::reset();
    }

    /**
     * get_seo_meta_data() is private; it is the unit under test, not the class.
     */
    private function seo(array $set, $template_post): array {
        $public = new Simplify_Pages_Generator_Public('simplify-pages-generator', '1.1.0');
        $method = new ReflectionMethod($public, 'get_seo_meta_data');
        $method->setAccessible(true);

        return $method->invoke($public, $template_post, $set);
    }

    private function renderer(): SPG_Template_Renderer {
        return new SPG_Template_Renderer();
    }

    public function test_synthetic_post_takes_its_seo_from_the_set() {
        $set = [
            'template_source' => 'code',
            'virtual_title'   => 'Buy {{spg_name}}',
            'virtual_excerpt' => 'The best {{spg_name}} around',
        ];

        $seo = $this->seo($set, $this->renderer()->resolve_template_post($set));

        // Placeholders stay raw here; replace_seo_variables() renders them later.
        $this->assertSame('Buy {{spg_name}}', $seo['title']);
        $this->assertSame('The best {{spg_name}} around', $seo['description']);
    }

    public function test_synthetic_post_never_queries_postmeta() {
        // The whole point of the branch: the synthetic ID matches no row, so a
        // postmeta lookup can only ever come back empty.
        $set = ['template_source' => 'code', 'virtual_title' => 'T'];

        $this->seo($set, $this->renderer()->resolve_template_post($set));

        $this->assertSame(0, SPG_Test_State::$post_meta_calls);
    }

    public function test_deleted_template_page_still_uses_the_set() {
        // resolve_template_post() falls back to a synthetic post here, so
        // get_seo_meta_data() must agree rather than querying the dead ID.
        $set = [
            'template_source' => 'code',
            'template_page'   => 999,
            'virtual_title'   => 'From the set',
        ];

        $seo = $this->seo($set, $this->renderer()->resolve_template_post($set));

        $this->assertSame('From the set', $seo['title']);
        $this->assertSame(0, SPG_Test_State::$post_meta_calls);
    }

    public function test_real_post_reads_the_seo_plugin_meta() {
        // The bootstrap defines WPSEO_VERSION, so a real post must take the
        // Yoast branch. This is the behaviour the synthetic branch must NOT
        // reach, which is what makes the assertions above meaningful.
        SPG_Test_State::$posts[7] = new WP_Post(['ID' => 7, 'post_title' => 'Real Title']);
        SPG_Test_State::$post_meta[7] = [
            '_yoast_wpseo_title'    => 'Yoast Title',
            '_yoast_wpseo_metadesc' => 'Yoast Description',
        ];
        $set = ['template_source' => 'code', 'template_page' => 7];

        $seo = $this->seo($set, $this->renderer()->resolve_template_post($set));

        $this->assertSame('Yoast Title', $seo['title']);
        $this->assertSame('Yoast Description', $seo['description']);
        $this->assertGreaterThan(0, SPG_Test_State::$post_meta_calls);
    }

    public function test_missing_template_post_yields_empty_strings() {
        $seo = $this->seo(['template_source' => 'elementor'], null);

        $this->assertSame(['title' => '', 'description' => ''], $seo);
    }
}
