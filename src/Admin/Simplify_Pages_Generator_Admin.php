<?php
namespace SimplifyPagesGenerator\Admin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use SimplifyPagesGenerator\Includes\Simplify_Pages_Generator_Data_Handler;
use SimplifyPagesGenerator\Includes\Template\SPG_Code_Template_Sanitizer;
use SimplifyPagesGenerator\Includes\Template\SPG_Template_Renderer;

/**
 * The admin-specific functionality of the plugin.
 *
 * @link       https://perdesigna.com
 * @since      1.0.0
 *
 * @package    Simplify_Pages_Generator
 * @subpackage Simplify_Pages_Generator/admin
 */

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    Simplify_Pages_Generator
 * @subpackage Simplify_Pages_Generator/admin
 * @author     Ridho Aliga <ridho@perdesigna.com>
 */
class Simplify_Pages_Generator_Admin {

    private $plugin_name;
    private $version;

    public function __construct($plugin_name, $version) {
        $this->plugin_name = $plugin_name;
        $this->version = $version;

        // admin_enqueue_scripts is registered by the loader in
        // Simplify_Pages_Generator::define_admin_hooks(); do not re-add it here.
        add_filter('parent_file', array($this, 'set_current_parent_menu'));
        add_action('admin_post_spg_save_settings', array($this, 'save_settings'));
    }

    public function enqueue_scripts($hook) {
        // Only load on our plugin's add/edit page
        if ($hook !== 'toplevel_page_spg-main' && $hook !== 'spg_page_spg-add-new') {
            return;
        }

        // Drop the theme-template scan here, on the only screens that read it.
        // Its day-long transient exists to absorb repeat calls within one page
        // render; kept across page loads it would instead hide a template file
        // a developer just added for up to 24 hours. The front end resolves
        // paths through locate_template() and never touches this cache.
        $this->flush_theme_template_cache();

        wp_enqueue_media(); // Enqueue WordPress media scripts

        // Enqueue Select2
        wp_enqueue_style('select2', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css', array(), '4.1.0-rc.0');
        wp_enqueue_script('select2', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js', array('jquery'), '4.1.0-rc.0', true);

        // CodeMirror for the template editor. wp_enqueue_code_editor() returns
        // false when the user has disabled syntax highlighting in their
        // profile, in which case the field stays a plain textarea.
        $editor_settings = wp_enqueue_code_editor(array('type' => 'text/html'));
        if (false !== $editor_settings) {
            wp_add_inline_script(
                'code-editor',
                sprintf('window.spgCodeEditorSettings = %s;', wp_json_encode($editor_settings)),
                'after'
            );
        }
    }

    public function add_admin_menu() {
        add_menu_page(
            __('Simplify Page Generator', 'simplify-pages-generator'),
            __('SPG', 'simplify-pages-generator'),
            'manage_options',
            'spg-main',
            array($this, 'display_main_page'),
            'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjAiIGhlaWdodD0iMjAiIHZpZXdCb3g9IjAgMCAyNCAyNCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIiBmaWxsPSJjdXJyZW50Q29sb3IiPjxwYXRoIGZpbGwtcnVsZT0iZXZlbm9kZCIgY2xpcC1ydWxlPSJldmVub2RkIiBkPSJNMTIgMjEuMzVsLTEuNDUtMS4zMkM1LjQgMTUuMzYgMiAxMi4yOCAyIDguNSAyIDUuNDIgNC40MiAzIDcuNSAzYzEuNzQgMCAzLjQxLjgxIDQuNSAyLjA5QzEzLjA5IDMuODEgMTQuNzYgMyAxNi41IDMgMTkuNTggMyAyMiA1LjQyIDIyIDguNWMwIDMuNzgtMy40IDYuODYtOC41NSAxMS41NEwxMiAyMS4zNXogTTExIDdoMnY0aDR2MmgtNHY0aC0ydjAtNEg3di0yaDRWN3oiLz48L3N2Zz4=',
            25
        );

        // Submenu for "All Projects" (points to the same page as the main menu)
        add_submenu_page(
            'spg-main', // parent slug
            __('All Projects', 'simplify-pages-generator'), // page title
            __('All Projects', 'simplify-pages-generator'), // menu title
            'manage_options', // capability
            'spg-main', // menu slug (same as parent to make it default)
            array($this, 'display_main_page') // callback
        );

        // Submenu for "Add New"
        add_submenu_page(
            'spg-main', // parent slug
            __('Add New', 'simplify-pages-generator'), // page title
            __('Add New', 'simplify-pages-generator'), // menu title
            'manage_options', // capability
            'spg-add-new', // menu slug (unique for add/edit page)
            array($this, 'display_edit_page') // callback
        );
    }

    public function display_main_page() {
        include_once plugin_dir_path( dirname( __FILE__, 2 ) ) . 'admin/partials/simplify-pages-generator-admin-display.php';
    }

    public function display_edit_page() {
        include_once plugin_dir_path( dirname( __FILE__, 2 ) ) . 'admin/partials/simplify-pages-generator-admin-edit.php';
    }

    public function register_settings() {
        register_setting('spg_options_group', 'spg_settings', array($this, 'sanitize_settings'));

        // Note: admin_post_spg_save_settings is already hooked in the constructor.
        add_action('admin_post_spg_delete_set', array($this, 'delete_set'));

        // Register sitemap settings
        register_setting('spg_sitemap_options_group', 'spg_sitemap_frequency');
        register_setting('spg_sitemap_options_group', 'spg_sitemap_priority');

        // AJAX hooks for data preview
        add_action('wp_ajax_spg_get_preview_data', array($this, 'ajax_get_preview_data'));
        add_action('wp_ajax_spg_get_all_generated_urls', array($this, 'ajax_get_all_generated_urls'));
        add_action('wp_ajax_spg_fetch_now', array($this, 'ajax_fetch_now'));
        add_action('wp_ajax_spg_get_posts_for_entity_type', array($this, 'ajax_get_posts_for_entity_type'));

        add_action('admin_notices', array($this, 'render_admin_notices'));

        add_action('switch_theme', array($this, 'flush_theme_template_cache'));
    }

    /**
     * A new theme means a different set of template files.
     */
    public function flush_theme_template_cache() {
        (new \SimplifyPagesGenerator\Includes\Template\SPG_Theme_Template_Scanner())->flush_cache();
    }

    public function ajax_get_posts_for_entity_type() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])),'spg_get_posts_nonce')) {
            wp_send_json_error('Invalid nonce');
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
        }

        $post_type = isset($_POST['post_type']) ? sanitize_text_field(wp_unslash($_POST['post_type'])) : 'page';

        $posts = get_posts(array(
            'post_type' => $post_type,
            'posts_per_page' => -1,
            'post_status' => 'any', // Include drafts, private, etc.
        ));

        $results = array();
        foreach ($posts as $post) {
            $results[] = array(
                'id' => $post->ID,
                'text' => $post->post_title
            );
        }

        wp_send_json_success($results);
    }

    public function ajax_fetch_now() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])),'spg_fetch_now_nonce')) {
            wp_send_json_error('Invalid nonce');
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
        }

        $set_id = intval($_POST['set_id']);
        $settings = get_option('spg_settings', array());
        $current_set = isset($settings[$set_id]) ? $settings[$set_id] : null;

        if (!$current_set) {
            wp_send_json_error('Settings not found.');
        }

        // Delete the caches to force a refetch (data + derived slug map)
        delete_transient('spg_data_cache_' . $set_id);
        delete_transient('spg_slugmap_' . $set_id);

        // Refetch the data to repopulate the cache
        $data_handler = new Simplify_Pages_Generator_Data_Handler();
        $data = $data_handler->get_source_data_for_set($current_set, $set_id);

        if (empty($data)) {
            wp_send_json_error('No data found in source.');
        }

        wp_send_json_success(sprintf('Successfully fetched %d rows.', count($data)));
    }

    public function ajax_get_all_generated_urls() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])),'spg_preview_nonce')) {
            wp_send_json_error('Invalid nonce');
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
        }

        $set_id = intval($_POST['set_id']);
        $settings = get_option('spg_settings', array());
        $current_set = isset($settings[$set_id]) ? $settings[$set_id] : null;

        if (!$current_set || empty($current_set['url_format'])) {
            wp_send_json_error('Settings or URL format not found.');
        }

        $data_handler = new Simplify_Pages_Generator_Data_Handler();
        $data = $data_handler->get_source_data_for_set($current_set, $set_id);

        if (empty($data)) {
            wp_send_json_error('No data found in source.');
        }
        
        $url_format = $current_set['url_format'];
        $home_url = home_url('/');
        $generated_urls = [];

        foreach ($data as $row) {
            $url = $url_format;
            foreach ($row as $key => $value) {
                $url = str_replace('{{spg_' . $key . '}}', sanitize_title((string)$value), $url);
            }

            $trailing_slash_setting = isset($current_set['trailing_slash_setting']) ? $current_set['trailing_slash_setting'] : 'default';

            switch ($trailing_slash_setting) {
                case 'without':
                    $url = untrailingslashit($url);
                    break;
                case 'default':
                default:
                    $url = user_trailingslashit($url);
                    break;
            }

            $generated_urls[] = $home_url . ltrim($url, '/');
        }

        $per_page = isset($_POST['per_page']) ? intval($_POST['per_page']) : 10;
        $page = max(1, isset($_POST['page']) ? intval($_POST['page']) : 1);
        $total_items = count($generated_urls);

        // -1 means "all". Clamp to at least 1 either way so the division below
        // cannot raise DivisionByZeroError on a crafted per_page=0.
        $per_page = ($per_page === -1) ? max(1, $total_items) : max(1, $per_page);

        $total_pages = (int) ceil($total_items / $per_page);
        $offset = ($page - 1) * $per_page;

        $paginated_urls = array_slice($generated_urls, $offset, $per_page);

        wp_send_json_success(array(
            'urls' => $paginated_urls,
            'total_pages' => $total_pages,
            'current_page' => $page,
            'total_items' => $total_items
        ));
    }

    public function ajax_get_preview_data() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])),'spg_preview_nonce')) {
            wp_send_json_error('Invalid nonce');
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
        }

        $set_id = intval($_POST['set_id']);
        $settings = get_option('spg_settings', array());
        $current_set = isset($settings[$set_id]) ? $settings[$set_id] : null;

        if (!$current_set) {
            wp_send_json_error('Settings not found.');
        }

        $data_handler = new Simplify_Pages_Generator_Data_Handler();
        $data = $data_handler->get_source_data_for_set($current_set, $set_id);

        if (empty($data)) {
            wp_send_json_error('No data found in source.');
        }

        $per_page = max(1, isset($_POST['per_page']) ? intval($_POST['per_page']) : 5);
        $page = max(1, isset($_POST['page']) ? intval($_POST['page']) : 1);
        $total_items = count($data);
        $total_pages = (int) ceil($total_items / $per_page);
        $offset = ($page - 1) * $per_page;

        $paginated_data = array_slice($data, $offset, $per_page);

        wp_send_json_success(array(
            'data' => $paginated_data,
            'total_pages' => $total_pages,
            'current_page' => $page,
            'header' => !empty($data) ? array_keys(reset($data)) : [],
            'first_row' => !empty($data) ? reset($data) : null,
            'total_items' => $total_items
        ));
    }

    public function save_settings() {
        // Verify nonce
        if (!isset($_POST['spg_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['spg_nonce'])), 'spg_save_action')) {
            wp_die('Nonce verification failed!');
        }
        if (!current_user_can('manage_options')) {
            wp_die('Permission denied');
        }

        // Get existing settings and the current set ID
        $settings = get_option('spg_settings', array());
        $set_id = isset($_POST['set_id']) ? intval($_POST['set_id']) : -1;

        // If it's a new set, find the next available ID
        if ($set_id === -1) {
            $set_id = !empty($settings) ? max(array_keys($settings)) + 1 : 0;
        }

        // Get existing data for this set, primarily to preserve the creation date
        $existing_set_data = isset($settings[$set_id]) ? $settings[$set_id] : [];

        // Build the final, fully sanitized data array from scratch to avoid nulls.
        // Every $_POST read goes through wp_unslash() first: WordPress slashes
        // the superglobals, so without it a name like O'Brien is stored as
        // O\'Brien and the extra slash compounds on each save.
        $sanitized_set_data = array(
            'set_name'                 => isset($_POST['set_name']) ? sanitize_text_field(wp_unslash($_POST['set_name'])) : '',
            'source_type'              => isset($_POST['source_type']) ? sanitize_text_field(wp_unslash($_POST['source_type'])) : 'csv',
            'csv_attachment_id'        => isset($_POST['csv_attachment_id']) ? intval($_POST['csv_attachment_id']) : 0,
            'gsheet_url'               => isset($_POST['gsheet_url']) ? esc_url_raw(wp_unslash($_POST['gsheet_url'])) : '',
            'entity_type'              => isset($_POST['entity_type']) ? sanitize_text_field(wp_unslash($_POST['entity_type'])) : 'page',
            'template_page'            => isset($_POST['template_page']) ? intval($_POST['template_page']) : 0,
            'template_source'          => $this->sanitize_template_source($_POST),
            'code_template'            => isset($_POST['code_template']) ? (new SPG_Code_Template_Sanitizer())->sanitize(wp_unslash($_POST['code_template'])) : '',
            'theme_template_file'      => isset($_POST['theme_template_file']) ? sanitize_text_field(wp_unslash($_POST['theme_template_file'])) : '',
            'virtual_title'            => isset($_POST['virtual_title']) ? sanitize_text_field(wp_unslash($_POST['virtual_title'])) : '',
            'virtual_excerpt'          => isset($_POST['virtual_excerpt']) ? sanitize_textarea_field(wp_unslash($_POST['virtual_excerpt'])) : '',
            'url_format'               => isset($_POST['url_format']) ? sanitize_text_field(trim(wp_unslash($_POST['url_format']))) : '',
            'sitemap_filename'         => isset($_POST['sitemap_filename']) ? sanitize_title(trim(wp_unslash($_POST['sitemap_filename']))) : '',
            'sitemap_frequency'        => isset($_POST['sitemap_frequency']) ? sanitize_text_field(wp_unslash($_POST['sitemap_frequency'])) : 'daily',
            'sitemap_priority'         => isset($_POST['sitemap_priority']) ? floatval($_POST['sitemap_priority']) : 0.5,
            'trailing_slash_setting'   => isset($_POST['trailing_slash_setting']) ? sanitize_text_field(wp_unslash($_POST['trailing_slash_setting'])) : 'default',
            'sync_frequency'           => isset($_POST['sync_frequency']) ? sanitize_text_field(wp_unslash($_POST['sync_frequency'])) : 'live',
            'hide_template_page'       => isset($_POST['hide_template_page']) ? 1 : 0,
            'include_in_search'        => isset($_POST['include_in_search']) ? 1 : 0,
            'last_updated'             => current_time('mysql'),
            'date_created'             => isset($existing_set_data['date_created']) ? $existing_set_data['date_created'] : current_time('mysql'),
        );

        // Delete the caches for this set ID to force a refresh on next load
        delete_transient('spg_data_cache_' . $set_id);
        delete_transient('spg_slugmap_' . $set_id);

        // Calculate total rows from the source data (this will also refresh the cache)
        $data_handler = new Simplify_Pages_Generator_Data_Handler();
        $source_data = $data_handler->get_source_data_for_set($sanitized_set_data, $set_id);
        $sanitized_set_data['total_rows'] = count($source_data);

        // Assign the fully sanitized data to the main settings array
        $settings[$set_id] = $sanitized_set_data;

        $this->store_validation_notices($sanitized_set_data);

        // Save the entire settings array back to the database
        update_option('spg_settings', $settings);

        // Flush rewrite rules to make the new URLs work immediately
        flush_rewrite_rules();

        // Redirect back to the edit page
        wp_redirect(add_query_arg(
            array(
                'page' => 'spg-add-new',
                'action' => 'edit',
                'id' => $set_id,
                'settings-updated' => 'true'
            ),
            admin_url('admin.php')
        ));
        exit;
    }

    public function delete_set() {
        if (!current_user_can('manage_options')) {
            wp_die('Permission denied');
        }

        $set_id = isset($_GET['id']) ? intval($_GET['id']) : -1;
        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        if ($set_id < 0 || !wp_verify_nonce($nonce, 'spg_delete_set_' . $set_id)) {
            wp_die('Security check failed');
        }

        $settings = get_option('spg_settings', array());

        if (isset($settings[$set_id])) {
            unset($settings[$set_id]);
            update_option('spg_settings', $settings);
            // Clean up derived caches for the removed set.
            delete_transient('spg_data_cache_' . $set_id);
            delete_transient('spg_slugmap_' . $set_id);
        }

        wp_redirect(admin_url('admin.php?page=spg-main&deleted=true'));
        exit;
    }

    public function sanitize_settings($input) {
        // This is a fallback, main sanitization is in save_settings
        return $input;
    }

    /**
     * Only ever store a source the renderer recognises; anything else would
     * silently fall back to Elementor at render time.
     *
     * @param array $post_data
     * @return string
     */
    private function sanitize_template_source($post_data) {
        $allowed = array(
            SPG_Template_Renderer::SOURCE_ELEMENTOR,
            SPG_Template_Renderer::SOURCE_CODE,
            SPG_Template_Renderer::SOURCE_THEME_FILE,
        );
        $value = isset($post_data['template_source'])
            ? sanitize_text_field(wp_unslash($post_data['template_source']))
            : SPG_Template_Renderer::SOURCE_ELEMENTOR;

        return in_array($value, $allowed, true) ? $value : SPG_Template_Renderer::SOURCE_ELEMENTOR;
    }

    /**
     * Queue admin notices for a set that saved but cannot render.
     *
     * The set is stored either way so the user does not lose their work; the
     * front end simply skips it until the problem is fixed.
     *
     * @param array $set
     */
    private function store_validation_notices($set) {
        $notices = array();
        $source  = SPG_Template_Renderer::get_source($set);

        if (SPG_Template_Renderer::SOURCE_CODE === $source && '' === trim((string) $set['code_template'])) {
            $notices[] = __('Template Source is set to Code Editor but the template is empty. This set will not serve any pages until you add markup.', 'simplify-pages-generator');
        }

        if (SPG_Template_Renderer::SOURCE_THEME_FILE === $source) {
            $scanner = new \SimplifyPagesGenerator\Includes\Template\SPG_Theme_Template_Scanner();
            if (false === $scanner->resolve($set['theme_template_file'])) {
                $notices[] = __('The selected theme template file could not be found. This set will not serve any pages until you choose an existing file.', 'simplify-pages-generator');
            }
        }

        if (SPG_Template_Renderer::uses_synthetic_post($set) && '' === trim((string) $set['virtual_title'])) {
            $notices[] = __('Page Title is required when no Template Page is selected, otherwise generated pages would have an empty title.', 'simplify-pages-generator');
        }

        if (SPG_Template_Renderer::SOURCE_CODE === $source) {
            $unsafe = (new SPG_Code_Template_Sanitizer())->find_unsafe_tokens($set['code_template']);
            if (!empty($unsafe)) {
                $notices[] = sprintf(
                    /* translators: %s: comma-separated list of template tokens */
                    __('These placeholders are not SPG columns and Twig will render them as empty text: %s. Wrap them in {%% verbatim %%} if they belong to another framework.', 'simplify-pages-generator'),
                    implode(', ', array_slice($unsafe, 0, 5))
                );
            }
        }

        if (!empty($notices)) {
            set_transient('spg_admin_notices_' . get_current_user_id(), $notices, 60);
        }
    }

    /**
     * Render and clear any notices queued by the last save.
     */
    public function render_admin_notices() {
        $key     = 'spg_admin_notices_' . get_current_user_id();
        $notices = get_transient($key);
        if (empty($notices) || !is_array($notices)) {
            return;
        }
        delete_transient($key);

        foreach ($notices as $notice) {
            printf('<div class="notice notice-warning is-dismissible"><p>%s</p></div>', esc_html($notice));
        }
    }

    /**
     * Sets the current parent menu file to highlight the main plugin menu.
     *
     * @param string $parent_file The parent file.
     * @return string The modified parent file.
     */
    public function set_current_parent_menu($parent_file) {
        global $submenu_file;

        if (isset($_GET['page']) && $_GET['page'] === 'spg-add-new') {
            $submenu_file = 'spg-main'; // Highlight 'All Projects' submenu
            return 'spg-main'; // Highlight main 'SPG' menu
        }
        return $parent_file;
    }
}
