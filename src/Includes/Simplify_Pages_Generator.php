<?php
namespace SimplifyPagesGenerator\Includes;

use SimplifyPagesGenerator\Admin\Simplify_Pages_Generator_Admin;
use SimplifyPagesGenerator\Public_Dir\Simplify_Pages_Generator_Public;

class Simplify_Pages_Generator {

    /**
     * The loader that's responsible for maintaining and registering all hooks that power the plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var      Simplify_Pages_Generator_Loader    $loader    Maintains and registers all hooks for the plugin.
     */
    protected $loader;

    /**
     * The unique identifier of this plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var      string    $plugin_name    The string used to uniquely identify this plugin.
     */
    protected $plugin_name;

    /**
     * The current version of the plugin.
     *
     * @since    1.0.0
     * @access   protected
     * @var      string    $version    The current version of the plugin.
     */
    protected $version;

    /**
     * Define the core functionality of the plugin.
     *
     * Set the plugin name and the plugin version that can be used throughout the plugin.
     * Load the dependencies, define the locale, and set the hooks for the admin area and
     * the public-facing side of the site.
     *
     * @since    1.0.0
     */
    public function __construct() {
        if ( defined( 'SPG_VERSION' ) ) {
            $this->version = SPG_VERSION;
        } else {
            $this->version = '1.0.0';
        }
        $this->plugin_name = 'simplify-pages-generator';

        $this->load_dependencies();
        $this->set_locale();
        $this->define_admin_hooks();
        $this->define_public_hooks();
        
        // Initialize Elementor integration
        $this->loader->add_action('plugins_loaded', $this, 'init_elementor_integration');
    }

    public function init_elementor_integration() {
        if (did_action('elementor/loaded')) {
            require_once __DIR__ . '/Elementor/SPG_Elementor_Integration.php';
            new \SimplifyPagesGenerator\Includes\Elementor\SPG_Elementor_Integration();
        }
    }

    /**
     * Load the required dependencies for this plugin.
     *
     * Include the following files that make up the plugin:
     *
     * - Simplify_Pages_Generator_Loader. Orchestrates the hooks of the plugin.
     * - Simplify_Pages_Generator_i18n. Defines internationalization functionality.
     * - Simplify_Pages_Generator_Admin. Defines all hooks for the admin area.
     * - Simplify_Pages_Generator_Public. Defines all hooks for the public side of the site.
     *
     * Create an instance of the loader which will be used to register the hooks with WordPress.
     *
     * @since    1.0.0
     * @access   private
     */
    private function load_dependencies() {

        /**
         * The class responsible for orchestrating the actions and filters of the
         * core plugin.
         */
        require_once __DIR__ . '/Simplify_Pages_Generator_Loader.php';

        /**
         * The class responsible for defining internationalization functionality
         * of the plugin.
         */
        require_once __DIR__ . '/Simplify_Pages_Generator_i18n.php';

        /**
         * The class responsible for defining all actions that occur in the admin area.
         */
        require_once dirname(__DIR__) . '/Admin/Simplify_Pages_Generator_Admin.php';

        /**
         * The class responsible for defining all actions that occur in the public-facing side of the site.
         */
        require_once dirname(__DIR__) . '/Public_Dir/Simplify_Pages_Generator_Public.php';

        $this->loader = new Simplify_Pages_Generator_Loader();

    }

    /**
     * Define the locale for this plugin for internationalization.
     *
     * @since    1.0.0
     * @access   private
     */
    private function set_locale() {

        $plugin_i18n = new Simplify_Pages_Generator_i18n();

        // WP 6.7+ flags textdomains loaded before `init` as "too early".
        $this->loader->add_action( 'init', $plugin_i18n, 'load_plugin_textdomain' );

    }

    /**
     * Register all of the hooks related to the admin area functionality
     * of the plugin.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_admin_hooks() {

        $plugin_admin = new Simplify_Pages_Generator_Admin( $this->get_plugin_name(), $this->get_version() );

        $this->loader->add_action( 'admin_init', $plugin_admin, 'register_settings' );
        $this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts' );
        $this->loader->add_action( 'admin_menu', $plugin_admin, 'add_admin_menu' );

    }

    /**
     * Register all of the hooks related to the public-facing functionality
     * of the plugin.
     *
     * @since    1.0.0
     * @access   private
     */
    private function define_public_hooks() {

        $plugin_public = new Simplify_Pages_Generator_Public( $this->get_plugin_name(), $this->get_version() );
        $plugin_public->init_hooks();

    }

    /**
     * Run the loader to execute all of the hooks with WordPress.
     *
     * @since    1.0.0
     */
    public function run() {
        $this->loader->run();
    }

    /**
     * The name of the plugin used to uniquely identify it within the context of WordPress and
     * to define internationalization functionality.
     *
     * @since     1.0.0
     * @return    string    The name of the plugin.
     */
    public function get_plugin_name() {
        return $this->plugin_name;
    }

    /**
     * The reference to the class that orchestrates the hooks with the plugin.
     *
     * @since     1.0.0
     * @return    Simplify_Pages_Generator_Loader    Orchestrates the hooks of the plugin.
     */
    public function get_loader() {
        return $this->loader;
    }

    /**
     * Retrieve the version number of the plugin.
     *
     * @since     1.0.0
     * @return    string    The version number of the plugin.
     */
    public function get_version() {
        return $this->version;
    }

}
