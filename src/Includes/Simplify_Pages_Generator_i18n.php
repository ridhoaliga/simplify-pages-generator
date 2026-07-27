<?php
namespace SimplifyPagesGenerator\Includes;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Define the internationalization functionality
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @link       https://perdesigna.com
 * @since      1.0.0
 *
 * @package    Simplify_Pages_Generator
 * @subpackage Simplify_Pages_Generator/includes
 */

/**
 * Define the internationalization functionality.
 *
 * Loads and defines the internationalization files for this plugin
 * so that it is ready for translation.
 *
 * @since      1.0.0
 * @package    Simplify_Pages_Generator
 * @subpackage Simplify_Pages_Generator/includes
 * @author     Ridho Aliga <ridho@perdesigna.com>
 */
class Simplify_Pages_Generator_i18n {


    /**
     * Load the plugin text domain for translation.
     *
     * @since    1.0.0
     */
    public function load_plugin_textdomain() {

        // Resolve from the main plugin file, not from this class file: deriving
        // it here landed on <plugin>/src/languages, so no translation ever
        // loaded.
        load_plugin_textdomain(
            'simplify-pages-generator',
            false,
            dirname( SPG_PLUGIN_BASENAME ) . '/languages/'
        );

    }



}
