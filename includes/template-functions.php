<?php
/**
 * Global helpers available inside SPG theme template fragments.
 *
 * These are plain functions rather than class methods so template authors can
 * call them directly, which also means they cannot be PSR-4 autoloaded from
 * src/ and are required from the main plugin file instead.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Set (or clear, with null) the row a fragment is currently rendering against.
 * Called by SPG_Template_Renderer around the include.
 *
 * This is a single flat slot, not a stack: it assumes one fragment renders at
 * a time. A fragment that triggers another fragment would have its own row
 * cleared when the inner one finishes. Callers must also clear on the error
 * path, or a stale row leaks into the rest of the request.
 *
 * @param array|null $row
 */
if ( ! function_exists( 'spg_set_current_row' ) ) {
    function spg_set_current_row( $row ) {
        $GLOBALS['spg_current_row'] = is_array( $row ) ? $row : null;
    }
}

/**
 * The active data row: the one being rendered inside a fragment, else the one
 * attached to the current virtual page query, else empty.
 *
 * @return array
 */
if ( ! function_exists( 'spg_get_current_row' ) ) {
    function spg_get_current_row() {
        if ( isset( $GLOBALS['spg_current_row'] ) && is_array( $GLOBALS['spg_current_row'] ) ) {
            return $GLOBALS['spg_current_row'];
        }

        global $wp_query;
        if ( isset( $wp_query->spg_virtual_page_data ) && is_array( $wp_query->spg_virtual_page_data ) ) {
            return $wp_query->spg_virtual_page_data;
        }

        return array();
    }
}

/**
 * Raw column value, for attributes the caller escapes itself.
 *
 * Uses array_key_exists() rather than isset() so a column holding null is
 * returned as null instead of silently becoming the default.
 *
 * @param string $key
 * @param mixed  $default
 * @return mixed
 */
if ( ! function_exists( 'spg_field' ) ) {
    function spg_field( $key, $default = '' ) {
        $row = spg_get_current_row();

        return array_key_exists( $key, $row ) ? $row[ $key ] : $default;
    }
}

/**
 * Echo a column value, escaped for HTML *text*.
 *
 * Safe between tags and inside a quoted attribute value, since esc_html()
 * encodes quotes too. It is NOT safe for a URL context: esc_html() leaves
 * "javascript:..." intact, so echoing it into href/src would be an XSS hole.
 * Use spg_field() with esc_url() there, and with esc_js() inside a script.
 *
 * @param string $key
 * @param mixed  $default
 */
if ( ! function_exists( 'spg_the_field' ) ) {
    function spg_the_field( $key, $default = '' ) {
        echo esc_html( (string) spg_field( $key, $default ) );
    }
}
