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

        $located = locate_template( $relative_path );

        return $located ? $located : false;
    }

    /**
     * Theme PHP files, child first, one directory deep.
     *
     * Protected so tests can supply a fixture list instead of a real theme.
     *
     * @return array<string,string> relative => absolute
     */
    protected function get_theme_files(): array {
        $files  = array();
        $themes = array( wp_get_theme() );

        $parent = $themes[0]->parent();
        if ( $parent ) {
            $themes[] = $parent;
        }

        foreach ( $themes as $theme ) {
            foreach ( $theme->get_files( 'php', 1 ) as $relative => $absolute ) {
                // Child theme is visited first; never let the parent overwrite.
                if ( ! isset( $files[ $relative ] ) ) {
                    $files[ $relative ] = $absolute;
                }
            }
        }

        return $files;
    }
}
