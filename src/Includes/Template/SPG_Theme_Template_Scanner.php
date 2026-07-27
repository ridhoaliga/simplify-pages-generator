<?php
namespace SimplifyPagesGenerator\Includes\Template;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Discovers theme files that declare themselves as SPG templates, mirroring
 * how core finds "Template Name:" page templates.
 */
class SPG_Theme_Template_Scanner {

    const CACHE_KEY = 'spg_theme_templates';
    const HEADER    = 'SPG Template';

    /**
     * Per-request memo for resolve(), keyed by theme-relative path.
     *
     * @var array<string,string|false>
     */
    private $resolved = array();

    /**
     * @return array<string,string> Theme-relative path => friendly name.
     */
    public function get_templates() {
        $cached = get_transient( self::CACHE_KEY );
        if ( is_array( $cached ) ) {
            return $cached;
        }

        $templates = array();
        foreach ( $this->get_theme_files() as $relative => $absolute ) {
            $data = get_file_data( $absolute, array( 'name' => self::HEADER ) );
            if ( ! empty( $data['name'] ) ) {
                $templates[ $relative ] = $data['name'];
            }
        }
        asort( $templates );

        set_transient( self::CACHE_KEY, $templates, DAY_IN_SECONDS );

        return $templates;
    }

    public function flush_cache() {
        delete_transient( self::CACHE_KEY );
    }

    /**
     * Resolve a stored theme-relative path to an absolute file.
     *
     * locate_template() searches the child theme before the parent, so a child
     * override needs no extra logic here.
     *
     * @param string $relative_path
     * @return string|false
     */
    public function resolve( $relative_path ) {
        $relative_path = ltrim( (string) $relative_path, '/' );

        // The value arrives from a POST field, so refuse traversal outright.
        if ( '' === $relative_path || false !== strpos( $relative_path, '..' ) ) {
            return false;
        }

        // Memoised for the request: this is called once per theme-file set on
        // every front-end request via has_usable_template(), and each miss costs
        // up to three file_exists() calls inside locate_template().
        if ( array_key_exists( $relative_path, $this->resolved ) ) {
            return $this->resolved[ $relative_path ];
        }

        $located = locate_template( $relative_path );

        $this->resolved[ $relative_path ] = $located ? $located : false;

        return $this->resolved[ $relative_path ];
    }

    /**
     * Theme PHP files, child first, one directory deep.
     *
     * The third argument makes core walk the parent theme too. It merges with
     * "$files += scandir( parent )", and PHP's union operator keeps the left
     * operand on a key collision, so the child theme already wins. This is the
     * same call WP_Theme::get_post_templates() uses to find "Template Name:".
     *
     * Protected so tests can supply a fixture list instead of a real theme.
     *
     * @return array<string,string> relative => absolute
     */
    protected function get_theme_files(): array {
        return (array) wp_get_theme()->get_files( 'php', 1, true );
    }
}
