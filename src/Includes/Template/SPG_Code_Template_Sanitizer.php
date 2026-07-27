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
 */
class SPG_Code_Template_Sanitizer {

    /**
     * @param string $value Raw, already-unslashed template source.
     * @return string
     */
    public function sanitize( $value ) {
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
     * @param string $value
     * @return string[] Offending tokens, de-duplicated.
     */
    public function find_unsafe_tokens( $value ) {
        $value = (string) $value;

        // Tokens inside verbatim blocks are deliberately literal.
        $stripped = preg_replace( '/\{%\s*verbatim\s*%\}.*?\{%\s*endverbatim\s*%\}/s', '', $value );
        if ( ! is_string( $stripped ) || ! preg_match_all( '/\{\{(.*?)\}\}/s', $stripped, $matches ) ) {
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
}
