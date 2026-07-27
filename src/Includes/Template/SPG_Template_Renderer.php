<?php
namespace SimplifyPagesGenerator\Includes\Template;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Single entry point for "where does this set's markup come from".
 *
 * Everything else in the plugin asks this class and receives a WP_Post and a
 * body string, so no caller needs to know whether the template was built in
 * Elementor, typed into the admin editor, or written as a theme fragment.
 */
class SPG_Template_Renderer {

    const SOURCE_ELEMENTOR  = 'elementor';
    const SOURCE_CODE       = 'code';
    const SOURCE_THEME_FILE = 'theme_file';

    /** @var SPG_Theme_Template_Scanner */
    private $scanner;

    public function __construct( SPG_Theme_Template_Scanner $scanner = null ) {
        $this->scanner = $scanner ? $scanner : new SPG_Theme_Template_Scanner();
    }

    /**
     * Sets created before this feature have no template_source; they are
     * Elementor sets, and an unrecognised value is treated the same way.
     *
     * @param array $set
     * @return string
     */
    public static function get_source( array $set ) {
        $source  = isset( $set['template_source'] ) ? (string) $set['template_source'] : '';
        $allowed = array( self::SOURCE_ELEMENTOR, self::SOURCE_CODE, self::SOURCE_THEME_FILE );

        return in_array( $source, $allowed, true ) ? $source : self::SOURCE_ELEMENTOR;
    }

    /**
     * Whether the set has something it can actually render, which replaces the
     * old "has a template_page" guard.
     *
     * @param array $set
     * @return bool
     */
    public function has_usable_template( array $set ) {
        switch ( self::get_source( $set ) ) {
            case self::SOURCE_CODE:
                return '' !== trim( (string) ( isset( $set['code_template'] ) ? $set['code_template'] : '' ) );

            case self::SOURCE_THEME_FILE:
                return false !== $this->scanner->resolve( isset( $set['theme_template_file'] ) ? $set['theme_template_file'] : '' );

            case self::SOURCE_ELEMENTOR:
            default:
                return ! empty( $set['template_page'] );
        }
    }

    /**
     * True when this set has no backing WordPress page and its metadata comes
     * from the set itself.
     *
     * @param array $set
     * @return bool
     */
    public static function uses_synthetic_post( array $set ) {
        return empty( $set['template_page'] ) && self::SOURCE_ELEMENTOR !== self::get_source( $set );
    }
}
