<?php
namespace SimplifyPagesGenerator\Includes;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      1.0.0
 * @package    Simplify_Pages_Generator
 * @subpackage Simplify_Pages_Generator/includes
 * @author     Ridho Aliga <ridho@perdesigna.com>
 */
class Simplify_Pages_Generator_Activator {

    /**
     * Short Description. (use period)
     *
     * Long Description.
     *
     * @since    1.0.0
     */
    public static function activate() {
        // The plugin's rewrite rules are registered on `init`, which has not
        // run yet during activation. Flushing now would persist a rule set that
        // is missing them, so flag the flush and let the `init` handler do it.
        update_option('spg_flush_rewrite_needed', 1);
    }

}
