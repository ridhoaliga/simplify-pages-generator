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

    /**
     * Fake ID for the in-memory virtual post. MUST be > 0: WP_Post::get_instance()
     * rejects IDs <= 0 before consulting the object cache, so a negative ID makes
     * get_post() return null for the virtual page and triggers "Attempt to read
     * property post_type on null" in core (shortlink, SEO, admin bar, ...).
     * Chosen far above any realistic real post ID so it never collides.
     */
    const VIRTUAL_POST_ID = 2000000000;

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
     * The raw body for this set, with {{spg_}} placeholders still intact.
     *
     * Twig deliberately runs later, in filter_the_content(), which preserves
     * the existing wpautop -> Twig -> do_shortcode ordering on the_content.
     *
     * @param array   $set
     * @param WP_Post $template_post
     * @param array   $row           Needed by theme fragments, ignored elsewhere.
     * @param int     $set_id        Exposed to fragments as $spg_set_id.
     * @return string
     */
    public function render_body( array $set, WP_Post $template_post, array $row, $set_id = 0 ) {
        switch ( self::get_source( $set ) ) {
            case self::SOURCE_CODE:
                return (string) ( isset( $set['code_template'] ) ? $set['code_template'] : '' );

            case self::SOURCE_THEME_FILE:
                return $this->render_theme_file( $set, $template_post, $row, $set_id );

            case self::SOURCE_ELEMENTOR:
            default:
                return $this->render_elementor( $template_post );
        }
    }

    /**
     * @param WP_Post $template_post
     * @return string
     */
    private function render_elementor( WP_Post $template_post ) {
        if ( class_exists( '\Elementor\Plugin' ) ) {
            $html = \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $template_post->ID );
            if ( ! empty( $html ) ) {
                return $html;
            }
        }

        return (string) $template_post->post_content;
    }

    /**
     * @return string
     */
    private function render_theme_file( array $set, WP_Post $template_post, array $row, $set_id ) {
        $file = $this->scanner->resolve( isset( $set['theme_template_file'] ) ? $set['theme_template_file'] : '' );

        if ( false === $file ) {
            $this->log( 'theme template not found: ' . (string) ( isset( $set['theme_template_file'] ) ? $set['theme_template_file'] : '' ) );

            return (string) $template_post->post_content;
        }

        return $this->include_fragment( $file, $row, $template_post, (int) $set_id );
    }

    /**
     * Execute a fragment and capture its output.
     *
     * Everything throwable is contained, which since PHP 7 includes a syntax
     * error in the included file: that arrives as a catchable ParseError, so a
     * broken fragment costs its own body rather than the whole page. The
     * genuinely uncatchable cases are memory exhaustion and "Cannot redeclare"
     * (see the note at the include below).
     *
     * @return string
     */
    private function include_fragment( $file, array $row, WP_Post $template_post, $set_id ) {
        // Names the fragment contract promises. They look unused here because
        // the consumer is the included file, not this method - do not remove.
        $spg_row    = $row;
        $spg_post   = $template_post;
        $spg_set_id = $set_id;

        spg_set_current_row( $row );

        // Remember the depth. A fragment is arbitrary theme PHP and may leave
        // its own buffer open, or close one too many; unwind_buffers() below
        // restores this exact level either way.
        $level = ob_get_level();
        ob_start();

        try {
            // include, not include_once: the same fragment may legitimately be
            // rendered more than once in a request. The cost is that a fragment
            // declaring a top-level function or class hits an uncatchable
            // "Cannot redeclare" fatal on the second pass, so the documented
            // contract asks authors to wrap declarations in function_exists() /
            // class_exists() - the rule theme authors already follow.
            // A failed include is a warning, not a Throwable, so the catch below
            // would not see it and the warning text would land inside our own
            // buffer and ship to the visitor. resolve() checked the file exists,
            // but it can vanish between then and now.
            if ( ! is_readable( $file ) ) {
                $this->log( 'theme template vanished before include: ' . $file );
                $this->unwind_buffers( $level );

                return '';
            }

            include $file;

            return $this->unwind_buffers( $level );
        } catch ( \Throwable $e ) {
            $this->log( 'theme template threw: ' . $e->getMessage() );
            $this->unwind_buffers( $level );

            return '';
        } finally {
            // Every path clears the row, so no future branch can forget to.
            // A fragment calling exit/die still escapes this; PHP gives no way
            // to intercept that, and the request is ending anyway.
            spg_set_current_row( null );
        }
    }

    /**
     * Restore the output-buffer stack to $level and return what we captured.
     *
     * Guards two ways a fragment can unbalance the stack:
     *
     * - It calls ob_start() and never closes it. A plain ob_get_clean() would
     *   then close the fragment's buffer and leave ours open, swallowing the
     *   whole rest of the page. We fold the strays back into ours instead.
     * - It calls ob_end_clean() once too often and destroys our buffer. Reading
     *   "the current buffer" would then steal output belonging to WordPress or
     *   the theme, so we return nothing and leave the stack alone.
     *
     * @param int $level Depth recorded before our own ob_start().
     * @return string
     */
    private function unwind_buffers( $level ) {
        while ( ob_get_level() > $level + 1 ) {
            // ob_end_flush() returns false WITHOUT popping when the buffer
            // refuses to be removed - zlib output compression, or a handler
            // registered without PHP_OUTPUT_HANDLER_REMOVABLE. Looping on that
            // spins until max_execution_time kills the request, so give up and
            // let PHP's shutdown flush deal with the stack instead.
            if ( ! @ob_end_flush() ) {
                return '';
            }
        }

        if ( ob_get_level() <= $level ) {
            return '';
        }

        $output = ob_get_clean();

        return false === $output ? '' : (string) $output;
    }

    private function log( $message ) {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( 'SPG: ' . $message );
        }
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

        // get_gmt_from_date() returns the 1970 epoch for anything it cannot
        // parse, which would surface as a nonsense <lastmod>. Fall back to now.
        $created_gmt  = self::to_gmt( $created );
        $modified_gmt = self::to_gmt( $modified );

        return new WP_Post(
            (object) array(
                'ID'                => self::VIRTUAL_POST_ID,
                'post_author'       => 0,
                'post_date'         => $created,
                // The set stores these with current_time('mysql'), i.e. site
                // local. The _gmt fields must really be GMT, or every consumer
                // (feeds, SEO plugins, sitemap lastmod) drifts by the site's
                // whole UTC offset.
                'post_date_gmt'     => $created_gmt,
                'post_content'      => '',
                'post_title'        => $title,
                'post_excerpt'      => (string) ( isset( $set['virtual_excerpt'] ) ? $set['virtual_excerpt'] : '' ),
                'post_status'       => 'publish',
                'comment_status'    => 'closed',
                'ping_status'       => 'closed',
                'post_name'         => '',
                'post_modified'     => $modified,
                'post_modified_gmt' => $modified_gmt,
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

    /**
     * Site-local datetime string to GMT, falling back to now.
     *
     * get_gmt_from_date() answers with the 1970 epoch for anything it cannot
     * parse, and a virtual page dated 1970 is worse than one dated today.
     *
     * @param string $local
     * @return string
     */
    private static function to_gmt( $local ) {
        $gmt = get_gmt_from_date( $local );

        return ( '' === $gmt || 0 === strpos( $gmt, '1970-01-01' ) )
            ? get_gmt_from_date( current_time( 'mysql' ) )
            : $gmt;
    }
}
