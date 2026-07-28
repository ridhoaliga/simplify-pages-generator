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

    public function test_null_column_value_is_returned_rather_than_defaulted() {
        // Pins array_key_exists() over isset(): a present-but-null column must
        // not silently become the default.
        spg_set_current_row(['note' => null]);
        $this->assertNull(spg_field('note', 'fallback'));
    }

    public function test_clearing_the_row_empties_the_helpers() {
        spg_set_current_row(['name' => 'Acme']);
        spg_set_current_row(null);
        $this->assertSame('', spg_field('name'));
    }
}
