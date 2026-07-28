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
