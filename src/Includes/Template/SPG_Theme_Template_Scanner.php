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

    const HEADER    = 'SPG Template';

    /**
     * Per-request memo for resolve(), keyed by theme-relative path.
     *
     * @var array<string,string|false>
     */
    private $resolved = array();

    /**
     * Per-request memo for get_templates().
     *
     * @var array<string,string>|null
     */
    private $templates = null;

    /**
     * @return array<string,string> Theme-relative path => friendly name.
     */
    public function get_templates() {
        if ( null !== $this->templates ) {
            return $this->templates;
        }

        $templates = array();
        foreach ( $this->get_theme_files() as $relative => $absolute ) {
            $data = get_file_data( $absolute, array( 'name' => self::HEADER ) );
            if ( ! empty( $data['name'] ) ) {
                $templates[ $relative ] = $data['name'];
            }
        }
        asort( $templates );

        $this->templates = $templates;

        return $templates;
    }

    /**
     * Forget both memos, forcing the next call to look at the filesystem again.
     *
     * Nothing is persisted between requests. The only consumer of the scan is
     * the theme file dropdown on the SPG admin screens, so a stored cache would
     * buy almost nothing while hiding a template file a developer had just
     * added; the per-request memos already absorb repeat calls within a render.
     * That also means there is no cross-request invalidation to arrange.
     */
    public function flush_cache() {
        $this->templates = null;
        $this->resolved  = array();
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
