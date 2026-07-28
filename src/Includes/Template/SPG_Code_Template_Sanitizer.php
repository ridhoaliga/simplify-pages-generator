<?php
namespace SimplifyPagesGenerator\Includes\Template;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Cleans a code template on save.
 *
 * The stored value is never eval'd, but PHP tags are removed regardless: a
 * "<?php" sitting in wp_options is fuel for any future code path that writes
 * it to disk. Beyond that the value follows the same trust model core applies
 * to post_content.
 *
 * Also provides find_unsafe_tokens(), a separate read-only lint pass that
 * flags likely-unsafe {{ ... }} placeholders without modifying the value.
 */
class SPG_Code_Template_Sanitizer {

    /**
     * @param string $value Raw, already-unslashed template source.
     * @return string
     */
    public function sanitize( $value ) {
        // Guard the cast the way SPG_Template_Renderer::get_source() does: this
        // reads $_POST, and "code_template[]=x" would otherwise emit an "Array
        // to string conversion" warning and store the literal string "Array".
        if ( ! is_scalar( $value ) ) {
            return '';
        }

        $value = str_ireplace( array( '<?php', '<?=', '?>' ), '', (string) $value );

        // Also drop a bare short open tag: PHP treats "<?" as an opener when
        // short_open_tag is enabled. This removes an "<?xml" declaration too, which
        // is the right trade for an HTML body fragment, where one is never valid.
        $value = str_replace( '<?', '', $value );

        if ( ! current_user_can( 'unfiltered_html' ) ) {
            $value = wp_kses_post( $value );
        }

        return $value;
    }

    /**
     * Twig renders an unknown variable as an empty string rather than raising,
     * so a stray {{ ... }} from Alpine/Vue/Handlebars blanks silently. Report
     * any token that is neither spg_-prefixed nor inside {% verbatim %}.
     *
     * Known precision limit: the spg_ prefix check only recognises a token
     * that *starts* with spg_, so a compound expression such as
     * "{{ upper(spg_name) }}" or '{{ "Rp " ~ spg_price }}' is reported even
     * though it is safe. That's intentional for now — this is a heuristic
     * warning pass, not expression analysis — not a bug to fix.
     *
     * @param string $value
     * @return string[] Offending tokens, de-duplicated.
     */
    public function find_unsafe_tokens( $value ) {
        $value = (string) $value;

        // Tokens inside verbatim blocks are deliberately literal.
        $stripped = $this->strip_verbatim_blocks( $value );
        if ( ! preg_match_all( '/\{\{(.*?)\}\}/s', $stripped, $matches ) ) {
            return array();
        }

        $unsafe = array();
        foreach ( $matches[1] as $expression ) {
            if ( ! preg_match( '/^\s*spg_[A-Za-z0-9_]*/', $expression ) ) {
                $unsafe[] = '{{' . $expression . '}}';
            }
        }

        return array_values( array_unique( $unsafe ) );
    }

    /**
     * Remove {% verbatim %} ... {% endverbatim %} regions.
     *
     * Done as a forward scan rather than a single regex: a pattern ending in
     * "{%\s*endverbatim\s*%}" cannot be literal-jumped by PCRE, so a template
     * with many unterminated openers degrades to O(n^2). Each search here
     * starts where the previous one stopped, keeping the whole pass linear.
     *
     * @param string $value
     * @return string
     */
    private function strip_verbatim_blocks( $value ) {
        $open_pattern  = '/\{%\s*verbatim\s*%\}/';
        $close_pattern = '/\{%\s*endverbatim\s*%\}/';

        $result = '';
        $offset = 0;
        $length = strlen( $value );

        while ( $offset < $length ) {
            if ( ! preg_match( $open_pattern, $value, $open, PREG_OFFSET_CAPTURE, $offset ) ) {
                $result .= substr( $value, $offset );
                break;
            }

            $open_at    = $open[0][1];
            $after_open = $open_at + strlen( $open[0][0] );
            $result    .= substr( $value, $offset, $open_at - $offset );

            if ( ! preg_match( $close_pattern, $value, $close, PREG_OFFSET_CAPTURE, $after_open ) ) {
                // Unterminated block. Keep scanning the remainder so its tokens
                // are still reported: warning about a safe token is cheaper than
                // silently missing an unsafe one.
                $result .= substr( $value, $after_open );
                break;
            }

            $offset = $close[0][1] + strlen( $close[0][0] );
        }

        return $result;
    }
}
