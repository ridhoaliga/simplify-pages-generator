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
 * @param array|null $row
 */
function spg_set_current_row( $row ) {
    $GLOBALS['spg_current_row'] = is_array( $row ) ? $row : null;
}

/**
 * The active data row: the one being rendered inside a fragment, else the one
 * attached to the current virtual page query, else empty.
 *
 * @return array
 */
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

/**
 * Raw column value, for attributes the caller escapes itself.
 *
 * @param string $key
 * @param mixed  $default
 * @return mixed
 */
function spg_field( $key, $default = '' ) {
    $row = spg_get_current_row();

    return array_key_exists( $key, $row ) ? $row[ $key ] : $default;
}

/**
 * Echo a column value, already escaped for HTML text.
 *
 * @param string $key
 * @param mixed  $default
 */
function spg_the_field( $key, $default = '' ) {
    echo esc_html( (string) spg_field( $key, $default ) );
}
