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
        // Guard the cast: this runs on parse_request for every front-end
        // request, and casting an array would emit a PHP warning straight into
        // the rendered page when WP_DEBUG_DISPLAY is on.
        $source = '';
        if ( isset( $set['template_source'] ) && is_scalar( $set['template_source'] ) ) {
            $source = (string) $set['template_source'];
        }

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
     * This must agree with resolve_template_post() for every input, including a
     * template_page that points at a deleted post: that case still yields a
     * synthetic post, and a caller that believed otherwise would query postmeta
     * for an ID no row has and silently get empty SEO data back.
     *
     * @param array $set
     * @return bool
     */
    public static function uses_synthetic_post( array $set ) {
        if ( self::SOURCE_ELEMENTOR === self::get_source( $set ) ) {
            return false;
        }

        $template_page_id = isset( $set['template_page'] ) ? (int) $set['template_page'] : 0;

        return $template_page_id <= 0 || ! get_post( $template_page_id );
    }

    /**
     * The post that supplies title, excerpt, author and dates for this set.
     *
     * Returns the real page when template_page points at one. Otherwise, for
     * code and theme-file sets, returns a synthetic post built from the set so
     * every caller keeps receiving the same type. Elementor sets require a real
     * page and get null.
     *
     * @param array $set
     * @return WP_Post|null
     */
    public function resolve_template_post( array $set ) {
        $template_page_id = isset( $set['template_page'] ) ? (int) $set['template_page'] : 0;

        if ( $template_page_id > 0 ) {
            $post = get_post( $template_page_id );
            if ( $post ) {
                return $post;
            }
        }

        if ( self::SOURCE_ELEMENTOR === self::get_source( $set ) ) {
            return null;
        }

        return $this->build_synthetic_post( $set );
    }

    /**
     * @param array $set
     * @return WP_Post
     */
    private function build_synthetic_post( array $set ) {
        $title = trim( (string) ( isset( $set['virtual_title'] ) ? $set['virtual_title'] : '' ) );
        if ( '' === $title ) {
            $title = (string) ( isset( $set['set_name'] ) ? $set['set_name'] : '' );
        }

        $created  = (string) ( isset( $set['date_created'] ) ? $set['date_created'] : current_time( 'mysql' ) );
        $modified = (string) ( isset( $set['last_updated'] ) ? $set['last_updated'] : $created );

        return new WP_Post(
            (object) array(
                // Never queried; create_virtual_post() assigns the same constant.
                'ID'                => 2000000000,
                'post_author'       => 0,
                'post_date'         => $created,
                'post_date_gmt'     => $created,
                'post_content'      => '',
                'post_title'        => $title,
                'post_excerpt'      => (string) ( isset( $set['virtual_excerpt'] ) ? $set['virtual_excerpt'] : '' ),
                'post_status'       => 'publish',
                'comment_status'    => 'closed',
                'ping_status'       => 'closed',
                'post_name'         => '',
                'post_modified'     => $modified,
                'post_modified_gmt' => $modified,
                'post_parent'       => 0,
                'guid'              => '',
                'menu_order'        => 0,
                'post_type'         => 'spg_virtual_page',
                'post_mime_type'    => '',
                'comment_count'     => 0,
                'filter'            => 'raw',
            )
        );
    }
}
