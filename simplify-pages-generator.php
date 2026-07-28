<?php
namespace SimplifyPagesGenerator;

/**
 * Plugin Name:       Simplify Pages Generator
 * Plugin URI:        https://perdesigna.com/simplify-pages-generator
 * Description:       Create virtual pages from a CSV file or Google Sheet.
 * Version:           1.1.0
 * Author:            Ridho Aliga
 * Author URI:        https://perdesigna.com
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       simplify-pages-generator
 * Domain Path:       /languages
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Composer Autoloader
 */
require_once plugin_dir_path( __FILE__ ) . 'vendor/autoload.php';

/**
 * Twig Autoloader
 */
require_once plugin_dir_path( __FILE__ ) . 'includes/twig/vendor/autoload.php';

/**
 * Current plugin version.
 */
define( 'SPG_VERSION', '1.1.0' );
define( 'SPG_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'SPG_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SPG_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Global template helpers for theme fragments. Plain functions, so they are
 * required rather than autoloaded.
 */
require_once plugin_dir_path( __FILE__ ) . 'includes/template-functions.php';


/**
 * The core plugin class that is used to define internationalization,
 * admin-specific hooks, and public-facing site hooks.
 */

/**
 * The code that runs during plugin activation.
 */
function activate_simplify_pages_generator() {
    Includes\Simplify_Pages_Generator_Activator::activate();
}
register_activation_hook( __FILE__, 'SimplifyPagesGenerator\activate_simplify_pages_generator' );

/**
 * The code that runs during plugin deactivation.
 */
function deactivate_simplify_pages_generator() {
    delete_option('spg_flush_rewrite_needed');
    flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'SimplifyPagesGenerator\deactivate_simplify_pages_generator' );


/**
 * Begins execution of the plugin.
 *
 * Since everything within the plugin is registered via hooks,
 * kicking off the plugin from this point in the file does
 * not affect the page life cycle.
 *
 * @since    1.0.0
 */
function run_simplify_pages_generator() {
    $plugin = new Includes\Simplify_Pages_Generator();
    $plugin->run();
}
run_simplify_pages_generator();