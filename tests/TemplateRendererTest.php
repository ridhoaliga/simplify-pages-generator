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
