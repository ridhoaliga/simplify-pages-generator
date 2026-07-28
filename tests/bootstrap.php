<?php
/**
 * Test bootstrap: loads the plugin's autoloaders and stubs the WordPress
 * functions the units under test touch. No WordPress installation required.
 */

define('ABSPATH', __DIR__ . '/');
define('SPG_PLUGIN_PATH', dirname(__DIR__) . '/');
define('SPG_PLUGIN_URL', 'http://example.test/wp-content/plugins/simplify-pages-generator/');
define('SPG_PLUGIN_BASENAME', 'simplify-pages-generator/simplify-pages-generator.php');
define('SPG_VERSION', '1.1.0');

// Pretend Yoast is active. get_seo_meta_data()'s synthetic-post branch only
// differs from its fallback when an SEO plugin is installed, so without this
// the tests covering that branch would pass even with the branch deleted.
if (!defined('WPSEO_VERSION')) { define('WPSEO_VERSION', '24.0'); }

if (!defined('MINUTE_IN_SECONDS')) { define('MINUTE_IN_SECONDS', 60); }
if (!defined('HOUR_IN_SECONDS')) { define('HOUR_IN_SECONDS', 3600); }
if (!defined('DAY_IN_SECONDS')) { define('DAY_IN_SECONDS', 86400); }

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/includes/twig/vendor/autoload.php';

/**
 * Mutable test doubles. Tests reset these via SPG_Test_State::reset().
 */
class SPG_Test_State {
    public static $transients = [];
    public static $posts = [];
    public static $can = ['unfiltered_html' => true, 'manage_options' => true];
    public static $located = [];
    public static $file_data = [];
    public static $logged = [];
    /** Counts get_post_meta() calls so tests can prove a branch never queried. */
    public static $post_meta_calls = 0;
    /** post_id => [meta_key => value] */
    public static $post_meta = [];

    public static function reset() {
        self::$post_meta_calls = 0;
        self::$post_meta = [];
        self::$transients = [];
        self::$posts = [];
        self::$can = ['unfiltered_html' => true, 'manage_options' => true];
        self::$located = [];
        self::$file_data = [];
        self::$logged = [];
    }
}

function get_transient($key) {
    return array_key_exists($key, SPG_Test_State::$transients) ? SPG_Test_State::$transients[$key] : false;
}
function set_transient($key, $value, $expiration = 0) {
    SPG_Test_State::$transients[$key] = $value;
    return true;
}
function delete_transient($key) {
    unset(SPG_Test_State::$transients[$key]);
    return true;
}
function get_post($id) {
    return SPG_Test_State::$posts[$id] ?? null;
}
function current_user_can($cap) {
    return !empty(SPG_Test_State::$can[$cap]);
}
function get_post_meta($post_id, $key = '', $single = false) {
    SPG_Test_State::$post_meta_calls++;
    return SPG_Test_State::$post_meta[$post_id][$key] ?? '';
}
function locate_template($names, $load = false, $load_once = true) {
    $names = (array) $names;
    foreach ($names as $name) {
        if (isset(SPG_Test_State::$located[$name])) {
            return SPG_Test_State::$located[$name];
        }
    }
    return '';
}
function get_file_data($file, $headers, $context = '') {
    if (isset(SPG_Test_State::$file_data[$file])) {
        return SPG_Test_State::$file_data[$file];
    }
    return array_map(static fn() => '', $headers);
}
function current_time($type = 'mysql') { return '2026-07-27 10:00:00'; }
/**
 * Real WP parses in the site's timezone and converts to UTC. The stub pins the
 * site to Asia/Jakarta (UTC+7) so tests can prove a conversion really happened
 * rather than passing on an identity function.
 */
function get_gmt_from_date($date_string, $format = 'Y-m-d H:i:s') {
    $datetime = date_create($date_string, new DateTimeZone('Asia/Jakarta'));
    if (false === $datetime) {
        return gmdate($format, 0);
    }
    return $datetime->setTimezone(new DateTimeZone('UTC'))->format($format);
}
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_attr($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_url($url) { return (string) $url; }
function wp_kses_post($content) {
    // Close enough for tests: core strips script/style for users without
    // unfiltered_html, which is the behaviour the sanitiser depends on.
    return preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', (string) $content);
}
function sanitize_text_field($str) { return trim(strip_tags((string) $str)); }
function apply_filters($hook, $value, ...$args) { return $value; }

/**
 * Minimal WP_Post stand-in: a plain property bag, which is all the units use.
 */
if (!class_exists('WP_Post')) {
    class WP_Post {
        public $ID = 0;
        public $post_author = 0;
        public $post_date = '';
        public $post_date_gmt = '';
        public $post_content = '';
        public $post_title = '';
        public $post_excerpt = '';
        public $post_status = 'publish';
        public $comment_status = 'closed';
        public $ping_status = 'closed';
        public $post_name = '';
        public $post_modified = '';
        public $post_modified_gmt = '';
        public $post_parent = 0;
        public $guid = '';
        public $menu_order = 0;
        public $post_type = 'post';
        public $post_mime_type = '';
        public $comment_count = 0;
        public $filter = 'raw';

        public function __construct($data = null) {
            foreach ((array) $data as $key => $value) {
                $this->{$key} = $value;
            }
        }
    }
}

require dirname(__DIR__) . '/includes/template-functions.php';
