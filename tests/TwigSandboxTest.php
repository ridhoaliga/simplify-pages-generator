<?php
use PHPUnit\Framework\TestCase;
use SimplifyPagesGenerator\Includes\Template\SPG_Template_Renderer;
use SimplifyPagesGenerator\Public_Dir\Simplify_Pages_Generator_Public;

require_once dirname(__DIR__) . '/src/Public_Dir/Simplify_Pages_Generator_Public.php';

/**
 * Twig is a language, not a placeholder substituter, and this plugin renders
 * strings it does not fully control.
 *
 * The theme-fragment source is the sharp edge: the fragment echoes row values,
 * its output becomes post_content, and post_content is then Twig-rendered. A
 * spreadsheet cell therefore becomes template source, and whoever can edit that
 * sheet need not be a WordPress user at all.
 *
 * Twig accepts a plain string where a callable is expected, so before the
 * sandbox "{{ [spg_c]|map(spg_f)|join }}" with columns c=id and f=system ran
 * system('id') on the server. These tests fail if the sandbox is removed.
 */
class TwigSandboxTest extends TestCase {

    private Simplify_Pages_Generator_Public $public;
    private ReflectionMethod $render;

    protected function setUp(): void {
        SPG_Test_State::reset();
        spg_set_current_row(null);
        unset($GLOBALS['wp_query']);

        $this->public = new Simplify_Pages_Generator_Public('simplify-pages-generator', '1.1.0');
        $this->render = new ReflectionMethod($this->public, 'render_with_data');
        $this->render->setAccessible(true);
    }

    private function render(string $template, array $row): string {
        return $this->render->invoke($this->public, $template, $row);
    }

    // --- the attack surface ------------------------------------------------

    public function test_row_supplied_callable_cannot_execute_a_command() {
        $out = $this->render(
            '{{ [spg_c]|map(spg_f)|join }}',
            ['c' => 'id', 'f' => 'system']
        );

        $this->assertStringNotContainsString('uid=', $out, 'system() must not run');
        $this->assertStringNotContainsString('gid=', $out);
    }

    public function test_literal_callable_string_cannot_execute_a_command() {
        $out = $this->render('{{ ["id"]|map("system")|join }}', []);
        $this->assertStringNotContainsString('uid=', $out);
    }

    public function test_end_to_end_a_spreadsheet_cell_cannot_reach_the_shell() {
        // The full path: fragment echoes the cell, its output becomes the body,
        // and the body is Twig-rendered.
        $row = ['name' => '{{ [spg_c]|map(spg_f)|join }}', 'c' => 'id', 'f' => 'system'];
        SPG_Test_State::$located['echo.php'] = __DIR__ . '/fixtures/fragment-echoes-row.php';

        $body = (new SPG_Template_Renderer())->render_body(
            ['template_source' => 'theme_file', 'theme_template_file' => 'echo.php'],
            new WP_Post(['ID' => 1]),
            $row,
            0
        );
        $final = $this->render($body, $row);

        $this->assertStringNotContainsString('uid=', $final, 'A sheet cell must not reach the shell');
    }

    public function test_object_methods_and_properties_are_unreachable() {
        $out = $this->render('{{ spg_obj.getName() }}', ['obj' => new ArrayObject(['a'])]);
        $this->assertStringNotContainsString('Exception', $out);
        $this->assertStringNotContainsString('a', $out);
    }

    // --- what must keep working -------------------------------------------

    public function test_placeholders_still_render() {
        $this->assertSame('Acme', $this->render('{{spg_name}}', ['name' => 'Acme']));
        $this->assertSame('Acme', $this->render('{{ spg_name }}', ['name' => 'Acme']));
    }

    public function test_conditionals_and_loops_still_work() {
        $this->assertSame(
            'has price: 1500',
            $this->render('{% if spg_price %}has price: {{spg_price}}{% endif %}', ['price' => '1500'])
        );
        $this->assertSame('12', $this->render('{% for x in [1,2] %}{{x}}{% endfor %}', []));
    }

    public function test_verbatim_still_protects_other_frameworks() {
        $this->assertSame(
            '{{ user.name }}',
            $this->render('{% verbatim %}{{ user.name }}{% endverbatim %}', [])
        );
    }

    public function test_common_display_filters_still_work() {
        $this->assertSame('ACME', $this->render('{{ spg_name|upper }}', ['name' => 'Acme']));
        $this->assertSame('n/a', $this->render('{{ spg_x|default("n/a") }}', ['x' => '']));
        $this->assertSame('1,500', $this->render('{{ spg_p|number_format(0) }}', ['p' => '1500']));
    }

    public function test_a_blocked_expression_costs_only_itself() {
        // The surrounding markup must survive; only the offending expression
        // falls through to the plain-replacement fallback.
        $out = $this->render(
            '<h1>{{spg_name}}</h1><p>{{ ["id"]|map("system")|join }}</p>',
            ['name' => 'Acme']
        );
        $this->assertStringContainsString('<h1>', $out, 'Page markup must survive');
        $this->assertStringNotContainsString('uid=', $out);
    }
}
