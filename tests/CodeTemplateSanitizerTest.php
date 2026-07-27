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

    public function test_strips_bare_short_open_tag() {
        $this->assertStringNotContainsString('<?', $this->sanitizer->sanitize('<? echo 1; '));
    }

    public function test_strips_php_tags_even_without_unfiltered_html() {
        SPG_Test_State::$can['unfiltered_html'] = false;
        $out = $this->sanitizer->sanitize('<?php echo "x"; ?><?= $y ?><? echo 2; ?><div>ok</div>');
        $this->assertStringNotContainsString('<?', $out);
        $this->assertStringNotContainsString('?>', $out);
        $this->assertStringContainsString('<div>ok</div>', $out);
    }
}
