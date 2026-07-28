<?php
namespace SimplifyPagesGenerator\Public_Dir;

use SimplifyPagesGenerator\Includes\Simplify_Pages_Generator_Data_Handler;
use SimplifyPagesGenerator\Includes\Template\SPG_Template_Renderer;
use Twig\Loader\ArrayLoader;
use Twig\Environment;
use Twig\Extension\SandboxExtension;
use Twig\Sandbox\SecurityPolicy;
use WP_Post;

class Simplify_Pages_Generator_Public {

    /**
     * Kept as an alias so existing references keep working; the renderer owns
     * the value, since it also builds synthetic posts that must use it.
     */
    const VIRTUAL_POST_ID = SPG_Template_Renderer::VIRTUAL_POST_ID;

    private $plugin_name;
    private $version;
    private $virtual_request_data = null;
    private $virtual_post_to_display = null;
    private $current_virtual_page_row = null;
    private $virtual_template_page_id = null;
    private $virtual_seo_data = ['title' => '', 'description' => ''];

    /** @var array|null Settings of the set serving this request. */
    private $virtual_set = null;

    /** @var int|string|null Key of the set serving this request. */
    private $virtual_set_id = null;

    /** @var \WP_Post|null Resolved template post, real or synthetic. */
    private $virtual_template_post = null;

    /** @var SPG_Template_Renderer|null */
    private $renderer = null;

    /** @var bool Whether wpautop was removed and still needs restoring. */
    private $restore_wpautop = false;

    /** @var Environment|null Shared Twig environment, see render_with_data(). */
    private static $twig_env = null;

    /** @var ArrayLoader|null Loader backing $twig_env. */
    private static $twig_loader = null;

    public function __construct($plugin_name, $version) {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
    }

    private function renderer() {
        if ( null === $this->renderer ) {
            $this->renderer = new SPG_Template_Renderer();
        }

        return $this->renderer;
    }

    public function init_hooks() {
        add_action('init', [$this, 'add_sitemap_rewrite_rules']);
        add_filter('query_vars', [$this, 'add_sitemap_query_var']);
        add_action('parse_request', [$this, 'detect_and_prepare_virtual_request']);
        add_action('wp', [$this, 'setup_virtual_page_query']);
        add_filter('the_content', [$this, 'filter_the_content']);
        add_action('template_redirect', [$this, 'hide_template_page_action']);
        add_filter('post_type_link', [$this, 'filter_virtual_post_link'], 10, 2);
        add_filter('the_posts', [$this, 'include_virtual_pages_in_search_results'], 10, 2);
        add_action('init', [$this, 'register_virtual_post_type']);
        add_action('wp_head', [$this, 'add_noindex_to_template_page'], 1);
        add_filter('template_include', [$this, 'force_page_template']);
        add_action('parse_request', [$this, 'intercept_sitemap_request']);
        add_shortcode('spg', [$this, 'spg_conditional_shortcode']);
    }

    public function spg_conditional_shortcode($atts, $content = null) {
        global $wp_query;

        if (!isset($wp_query->spg_is_virtual_page) || !$wp_query->spg_is_virtual_page || empty($wp_query->spg_virtual_page_data)) {
            return ''; // Shortcode is only active on SPG virtual pages
        }

        $data_row = $wp_query->spg_virtual_page_data;

        // Do NOT use shortcode_atts() here: it only keeps keys present in its
        // $pairs argument, so an empty $pairs would silently discard every
        // if{n}_column / if{n}_condition / if{n}_value attribute and make the
        // shortcode render its content unconditionally.
        $atts = is_array($atts) ? $atts : [];

        // --- Render Placeholders in Attributes ---
        $search = [];
        $replace = [];
        foreach ($data_row as $key => $value) {
            $search[] = '{{spg_' . $key . '}}';
            $replace[] = (string) $value;
        }

        $rendered_atts = [];
        foreach ($atts as $key => $value) {
            $rendered_atts[$key] = str_replace($search, $replace, (string) $value);
        }
        // --- End Rendering ---

        $conditions = [];
        $logic = $rendered_atts['logic'] ?? 'all';

        foreach ($rendered_atts as $key => $value) {
            if (preg_match('/^if(\d+)_(column|condition|value)$/', $key, $matches)) {
                $index = (int)$matches[1];
                $type = $matches[2];
                $conditions[$index][$type] = $value;
            }
        }

        if (empty($conditions)) {
            return do_shortcode($content);
        }
        
        ksort($conditions);

        if (!class_exists('\SimplifyPagesGenerator\Includes\Elementor\SPG_Condition_Evaluator')) {
             require_once SPG_PLUGIN_PATH . 'src/Includes/Elementor/SPG_Condition_Evaluator.php';
        }
        $evaluator = new \SimplifyPagesGenerator\Includes\Elementor\SPG_Condition_Evaluator();
        
        // The evaluator expects keys like 'spg_column_name', so we remap them.
        $remapped_conditions = [];
        foreach ($conditions as $condition) {
            $remapped_conditions[] = [
                'spg_column_name' => $condition['column'] ?? null,
                'spg_condition'   => $condition['condition'] ?? null,
                'spg_value'       => $condition['value'] ?? null,
            ];
        }

        if ($evaluator->evaluate($remapped_conditions, $logic, $data_row)) {
            return do_shortcode($content);
        }

        return '';
    }

    public function add_sitemap_rewrite_rules() {
        $all_settings = get_option('spg_settings', array());
        foreach ($all_settings as $set_id => $set) {
            if (!empty($set['sitemap_filename'])) {
                $filename = $set['sitemap_filename'];
                if (substr($filename, -4) !== '.xml') {
                    $filename .= '.xml';
                }
                add_rewrite_rule(
                    '^' . preg_quote($filename, '#') . '$',
                    'index.php?spg_sitemap_filename=' . $filename,
                    'top'
                );
            }
        }

        // Activation runs before `init`, so the rules above did not exist yet
        // when the activation hook fired. Flush once, here, where they do.
        if (get_option('spg_flush_rewrite_needed')) {
            delete_option('spg_flush_rewrite_needed');
            flush_rewrite_rules();
        }
    }

    public function add_sitemap_query_var($vars) {
        $vars[] = 'spg_sitemap_filename';
        return $vars;
    }

    public function detect_and_prepare_virtual_request(&$wp) {
        if (is_admin()) return;
        $requested_path = trim($wp->request, '/');
        if (empty($requested_path)) return;

        $all_settings = get_option('spg_settings', array());
        foreach ($all_settings as $set_id => $set) {
            if (empty($set['url_format'])) continue;
            // Replaces the old "must have a template_page" guard: code and
            // theme-file sets are valid without one.
            if (!$this->renderer()->has_usable_template($set)) continue;

            $slug_map = $this->get_slug_map_for_set($set, $set_id);
            if (empty($slug_map) || !isset($slug_map[$requested_path])) continue;

            $row = $slug_map[$requested_path];
            $template_post = $this->renderer()->resolve_template_post($set);
            if ($template_post) {
                $this->virtual_post_to_display = $this->create_virtual_post($template_post, $row, $set);
                $this->current_virtual_page_row = $row;
                $this->virtual_template_page_id = isset($set['template_page']) ? (int)$set['template_page'] : 0;
                $this->virtual_template_post = $template_post;
                $this->virtual_set = $set;
                $this->virtual_set_id = $set_id;
                $this->virtual_seo_data = $this->get_seo_meta_data($template_post, $set);
            }
            return;
        }
    }

    public function setup_virtual_page_query() {
        if ($this->virtual_post_to_display === null) {
            return;
        }

        global $wp_query;
        $GLOBALS['post'] = $this->virtual_post_to_display;

        $wp_query->is_404 = false;
        $wp_query->is_page = true;
        $wp_query->is_singular = true;
        $wp_query->is_home = false;
        $wp_query->is_archive = false;
        $wp_query->post_count = 1;
        $wp_query->found_posts = 1;
        $wp_query->posts = [$this->virtual_post_to_display];
        $wp_query->queried_object = $this->virtual_post_to_display;
        $wp_query->queried_object_id = $this->virtual_post_to_display->ID;

        $wp_query->spg_is_virtual_page = true;
        $wp_query->spg_virtual_page_data = $this->current_virtual_page_row;
        $wp_query->spg_template_page_id = $this->virtual_template_page_id;
        
        // The renderer decides whether the body comes from Elementor, the admin
        // code editor, or a theme fragment. An empty result keeps whatever
        // create_virtual_post() already put in post_content.
        //
        // The instanceof should never fail: detect_and_prepare_virtual_request()
        // writes this alongside $virtual_post_to_display in one block. It is here
        // so that a future edit breaking that invariant degrades to the template's
        // own content rather than throwing a TypeError on every front-end request.
        if ($this->virtual_template_post instanceof WP_Post) {
            $body = $this->renderer()->render_body(
                (array) $this->virtual_set,
                $this->virtual_template_post,
                (array) $this->current_virtual_page_row,
                $this->virtual_set_id
            );
            if ('' !== $body) {
                $this->virtual_post_to_display->post_content = $body;
            }
        }

        // wpautop is registered on the_content at priority 10 ahead of our own
        // filter, so it would inject <p>/<br> into hand-written markup. Drop it
        // here; filter_the_content() puts it back once our content is done, so
        // sidebar widgets calling the_content() on other posts keep theirs.
        //
        // Known limit: the restore only happens once our own content passes
        // through the_content. A theme that renders a *different* post's
        // the_content() before the main loop would see that one post lose its
        // paragraphs. Restoring any earlier would defeat the removal, and if
        // the_content is never called at all the removal is invisible anyway,
        // since wpautop has no other trigger.
        if (SPG_Template_Renderer::SOURCE_ELEMENTOR !== SPG_Template_Renderer::get_source((array) $this->virtual_set)) {
            $this->restore_wpautop = (bool) remove_filter('the_content', 'wpautop');
        }

        // Prime the object cache so core lookups such as
        // get_post( get_queried_object_id() ) resolve to this virtual post
        // instead of returning null for the fake ID. Without this, functions
        // like wp_get_shortlink() (and Yoast, the admin bar, etc.) throw
        // "Attempt to read property 'post_type' on null" on every virtual page.
        $this->prime_virtual_post_cache();

        status_header(200);

        if (defined('WPSEO_VERSION')) { 
            add_filter('wpseo_frontend_presentation', [$this, 'filter_yoast_presentation_data'], 10, 1); 
            add_filter('wpseo_metadesc', [$this, 'filter_seo_description'], 999); 
        } else { 
            add_filter('pre_get_document_title', [$this, 'filter_seo_title'], 999); 
            add_action('wp_head', [$this, 'add_fallback_seo_description_meta'], 1); 
        }
    }

    public function filter_the_content($content) {
        if ($this->virtual_post_to_display !== null && is_main_query() && in_the_loop()) {
            $rendered = $this->render_with_data($content, $this->current_virtual_page_row);

            // Put wpautop back now that our markup is past it, so any later
            // the_content() call in the page still gets paragraph handling.
            if ($this->restore_wpautop) {
                add_filter('the_content', 'wpautop');

                // add_filter appends to the end of the priority-10 bucket
                // rather than wpautop's original slot, which would leave
                // shortcode_unautop running *before* it. That function exists
                // purely to strip the <p> wrapping wpautop adds around
                // block-level shortcodes, so out of order it silently does
                // nothing. Re-append it to put the pair back in sequence.
                //
                // This repairs the pair but not the whole bucket: prepend_attachment
                // and wp_replace_insecure_home_url stay ahead of wpautop for the
                // rest of the request, where core had them after. Neither depends
                // on wpautop having run, so the trade is deliberate - rebuilding
                // core's exact chain would mean re-registering filters we do not own.
                if (remove_filter('the_content', 'shortcode_unautop')) {
                    add_filter('the_content', 'shortcode_unautop');
                }

                $this->restore_wpautop = false;
            }

            return $rendered;
        }
        return $content;
    }

    /**
     * Register the virtual post in the object cache so get_post() can resolve
     * its fake ID during this request. The fake ID is shared by every virtual
     * page, so it is removed at shutdown to avoid polluting a persistent object
     * cache across requests.
     */
    private function prime_virtual_post_cache() {
        if (!$this->virtual_post_to_display instanceof WP_Post) {
            return;
        }
        $post_id = $this->virtual_post_to_display->ID;
        wp_cache_set($post_id, $this->virtual_post_to_display, 'posts');
        add_action('shutdown', function () use ($post_id) {
            wp_cache_delete($post_id, 'posts');
        });
    }

    public function hide_template_page_action() {
        if ($this->virtual_post_to_display !== null) return;
        if (is_singular()) {
            global $wp_query;
            $current_post_id = get_the_ID();
            $all_settings = get_option('spg_settings', array());
            foreach ($all_settings as $set) {
                $template_page_id = isset($set['template_page']) ? (int)$set['template_page'] : 0;
                if ($current_post_id === $template_page_id) {
                    // Only "Hide Template Page" may 404 the template. "Include in
                    // search" governs whether generated pages appear in site
                    // search and must not take the template offline.
                    if (!empty($set['hide_template_page'])) {
                        $wp_query->set_404();
                        status_header(404);
                        nocache_headers();
                        return;
                    }
                }
            }
        }
    }

    public function filter_virtual_post_link($permalink, $post) {
        if (is_object($post) && $post->post_type === 'spg_virtual_page' && !empty($post->post_name)) {
            return home_url(user_trailingslashit($post->post_name));
        }
        return $permalink;
    }

    public function include_virtual_pages_in_search_results($posts, $query) {
        if (!$query->is_main_query() || !$query->is_search() || is_admin()) return $posts;
        $all_settings = get_option('spg_settings', array());
        $pages_to_exclude = [];
        foreach ($all_settings as $set) {
            if (!empty($set['hide_template_page']) && !empty($set['template_page'])) {
                $pages_to_exclude[] = (int)$set['template_page'];
            }
        }
        $excluded_count = 0;
        if (!empty($pages_to_exclude)) {
            $original_post_count = count($posts);
            $posts = array_filter($posts, function($post) use ($pages_to_exclude) {
                return !in_array($post->ID, $pages_to_exclude);
            });
            $excluded_count = $original_post_count - count($posts);
        }
        $search_term = $query->get('s');
        if (empty(trim((string) $search_term))) {
            if ($excluded_count > 0) {
                $query->post_count = count($posts);
                $query->found_posts -= $excluded_count;
            }
            return array_values($posts);
        }
        $virtual_posts_to_add = [];
        $data_handler = new Simplify_Pages_Generator_Data_Handler();

        /**
         * Cap how many virtual pages a single search may add. Without a bound a
         * search over a large data source would build a WP_Post per row.
         *
         * @param int $max Maximum virtual results across all sets.
         */
        $max_results = (int) apply_filters('spg_max_search_results', 50);

        foreach ($all_settings as $set_id => $set) {
            if (count($virtual_posts_to_add) >= $max_results) break;
            if (empty($set['include_in_search']) || empty($set['url_format'])) continue;
            if (!$this->renderer()->has_usable_template($set)) continue;
            $template_post = $this->renderer()->resolve_template_post($set);
            if (!$template_post) continue;
            $data = $data_handler->get_source_data_for_set($set, $set_id);
            if (empty($data)) continue;

            // Match against what this set actually renders, which is no longer
            // always the template post's content. Whichever body applies, it is
            // the same for every row of the set, so test it once.
            $searchable = $this->searchable_body_for_set($set, $template_post);
            $content_matches = '' !== $searchable && stripos($searchable, $search_term) !== false;

            foreach ($data as $row) {
                if (count($virtual_posts_to_add) >= $max_results) break;
                // Render only the title to test the match; building the full
                // virtual post is deferred until we know the row qualifies.
                $title = $this->render_with_data((string) $template_post->post_title, $row);
                if ($content_matches || stripos($title, $search_term) !== false) {
                    $virtual_posts_to_add[] = $this->create_virtual_post($template_post, $row, $set);
                }
            }
        }
        if (!empty($virtual_posts_to_add)) {
            $posts = array_merge($posts, $virtual_posts_to_add);
        }
        $query->post_count = count($posts);
        $query->found_posts = ($query->found_posts - $excluded_count) + count($virtual_posts_to_add);
        return array_values($posts);
    }

    /**
     * The text a set's generated pages can honestly be matched against.
     *
     * Before the new sources this was always the template post's content. It no
     * longer is:
     *
     * - A code set stores its body in the settings. A code set that still has a
     *   leftover template_page would otherwise be matched against that unrelated
     *   Elementor page, injecting results that do not contain the term.
     * - A theme fragment's body is only known by executing PHP once per row,
     *   which a search query must not do, so those sets match on title alone.
     * - A synthetic template post has no content at all.
     *
     * @param array         $set
     * @param \WP_Post|null $template_post
     * @return string Empty when the body cannot be known without rendering.
     */
    private function searchable_body_for_set(array $set, $template_post) {
        switch (SPG_Template_Renderer::get_source($set)) {
            case SPG_Template_Renderer::SOURCE_CODE:
                return (string) (isset($set['code_template']) ? $set['code_template'] : '');

            case SPG_Template_Renderer::SOURCE_THEME_FILE:
                return '';

            case SPG_Template_Renderer::SOURCE_ELEMENTOR:
            default:
                return $template_post ? (string) $template_post->post_content : '';
        }
    }

    public function register_virtual_post_type() {
        register_post_type('spg_virtual_page', ['public' => false, 'publicly_queryable' => true, 'show_ui' => false, 'show_in_menu' => false, 'query_var' => false, 'rewrite' => false, 'capability_type' => 'page', 'has_archive' => false, 'hierarchical' => false, 'supports' => ['title', 'editor', 'author', 'excerpt'], 'show_in_nav_menus' => false, 'show_in_admin_bar' => false, 'exclude_from_search' => true, 'label' => 'Virtual Page']);
    }

    private function create_virtual_post($template_post, $row, $set) {
        $generated_slug = $this->build_url_from_format($set['url_format'], $row, $set);
        $virtual_post = new WP_Post((object) ['ID' => self::VIRTUAL_POST_ID, 'post_author' => $template_post->post_author, 'post_date' => $template_post->post_date, 'post_date_gmt' => $template_post->post_date_gmt, 'post_content' => (string) $template_post->post_content, 'post_title' => (string) $template_post->post_title, 'post_excerpt' => (string) $template_post->post_excerpt, 'post_status' => 'publish', 'comment_status' => $template_post->comment_status, 'ping_status' => $template_post->ping_status, 'post_name' => $generated_slug, 'post_modified' => $template_post->post_modified, 'post_modified_gmt' => $template_post->post_modified_gmt, 'post_parent' => 0, 'guid' => home_url('/' . $generated_slug), 'menu_order' => 0, 'post_type' => 'spg_virtual_page', 'post_mime_type' => '', 'comment_count' => 0, 'filter' => 'raw']);
        $virtual_post->post_title = $this->render_with_data((string) $virtual_post->post_title, $row);
        $virtual_post->post_excerpt = $this->render_with_data((string) $virtual_post->post_excerpt, $row);
        return $virtual_post;
    }
    
    public function add_noindex_to_template_page() {
        if ($this->virtual_post_to_display === null && is_singular()) {
            $current_post_id = get_the_ID();
            $all_settings = get_option('spg_settings', array());
            foreach ($all_settings as $set) {
                // Guard the key like hide_template_page_action() does: a code or
                // theme-file set need never have been saved with a template_page,
                // and an unguarded cast prints a warning straight into wp_head.
                $template_page_id = isset($set['template_page']) ? (int)$set['template_page'] : 0;
                if (!empty($set['hide_template_page']) && $template_page_id === $current_post_id) {
                    echo '<meta name="robots" content="noindex, nofollow">' . "\n";
                    break;
                }
            }
        }
    }

    public function filter_yoast_presentation_data($presentation) {
        if ($this->virtual_post_to_display === null) { return $presentation; }
        $processed_title = $this->filter_seo_title('');
        $processed_description = $this->filter_seo_description('');
        $virtual_url = home_url($this->virtual_post_to_display->post_name);
        $presentation->title = $processed_title;
        $presentation->metadesc = $processed_description;
        $presentation->canonical = $virtual_url;
        $presentation->open_graph_url = $virtual_url;
        $presentation->open_graph_title = $processed_title;
        $presentation->open_graph_description = $processed_description;
        $presentation->open_graph_type = 'article';
        // Twitter card tags fall back to the raw template meta otherwise, leaking
        // unreplaced {{spg_...}} placeholders into twitter:title / :description.
        $presentation->twitter_title = $processed_title;
        $presentation->twitter_description = $processed_description;
        return $presentation;
    }

    public function add_fallback_seo_description_meta() {
        if ($this->virtual_post_to_display !== null) {
            $description = $this->filter_seo_description('');
            if (!empty($description)) {
                echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
            }
        }
    }

    public function filter_seo_title($title = '') {
        if ($this->virtual_post_to_display) {
            if (!empty($this->virtual_seo_data['title'])) {
                return $this->replace_seo_variables($this->virtual_seo_data['title'], $this->current_virtual_page_row);
            }
            return $this->virtual_post_to_display->post_title;
        }
        return $title;
    }

    public function filter_seo_description($description = '') {
        if ($this->virtual_post_to_display && !empty($this->virtual_seo_data['description'])) {
            return $this->replace_seo_variables($this->virtual_seo_data['description'], $this->current_virtual_page_row);
        }
        if ($this->virtual_post_to_display && !empty($this->virtual_post_to_display->post_excerpt)) {
            return $this->virtual_post_to_display->post_excerpt;
        }
        return $description;
    }

    /**
     * @param \WP_Post|null $template_post Resolved template post, real or synthetic.
     * @param array         $set           The set being served.
     * @return array{title:string,description:string}
     */
    private function get_seo_meta_data($template_post, array $set) {
        $seo_data = ['title' => '', 'description' => ''];
        if (!$template_post) { return $seo_data; }

        // A synthetic post has no row in wp_posts, so every get_post_meta()
        // below would miss and the page would ship with empty SEO tags. Its
        // metadata lives on the set instead.
        if (SPG_Template_Renderer::uses_synthetic_post($set)) {
            $seo_data['title']       = (string) $template_post->post_title;
            $seo_data['description'] = (string) $template_post->post_excerpt;
            return $seo_data;
        }

        $template_id = $template_post->ID;
        // Every branch casts to string: replace_seo_variables() runs str_replace()
        // on the title, which silently returns an array instead of a string if
        // the stored meta ever is one, and that array then flows into
        // pre_get_document_title and Yoast's presentation object.
        if (defined('WPSEO_VERSION')) { $seo_data['title'] = (string)get_post_meta($template_id, '_yoast_wpseo_title', true); $seo_data['description'] = (string)get_post_meta($template_id, '_yoast_wpseo_metadesc', true); }
        elseif (defined('RANK_MATH_VERSION')) { $seo_data['title'] = (string)get_post_meta($template_id, 'rank_math_title', true); $seo_data['description'] = (string)get_post_meta($template_id, 'rank_math_description', true); }
        elseif (defined('AIOSEO_VERSION')) { $aioseo_post_data = get_post_meta($template_id, '_aioseo_meta', true); $aioseo_meta = $aioseo_post_data ? json_decode($aioseo_post_data, true) : []; $seo_data['title'] = !empty($aioseo_meta['title']) ? (string)$aioseo_meta['title'] : (string)get_the_title($template_id); $seo_data['description'] = isset($aioseo_meta['description']) ? (string)$aioseo_meta['description'] : ''; }
        else { $seo_data['title'] = $template_post->post_title; $seo_data['description'] = $template_post->post_excerpt; }

        return $seo_data;
    }

    private function replace_seo_variables($template_string, $row_data) {
        if (empty($template_string)) { return ''; }
        $processed_title = $this->virtual_post_to_display->post_title;
        $template_string = str_replace('%%title%%', $processed_title, $template_string);
        $template_string = str_replace('%title%', $processed_title, $template_string);
        if (strpos($template_string, '{{') !== false || strpos($template_string, '{%') !== false) {
            $template_string = $this->render_with_data($template_string, $row_data);
        }
        return $template_string;
    }

    /**
     * Pick the theme template that renders a virtual page.
     *
     * spg-virtual-page.php comes first so a theme can give generated pages a
     * wrapper of their own. Without it we fall back to the theme's ordinary
     * singular templates, which are written for real posts: they typically
     * print the_title() in a heading and wrap everything in an <article> with a
     * datePublished stamp. On a landing page that produces a second H1 and a
     * duplicated title above the design's own hero.
     *
     * The fallback chain is unchanged, so a theme that does not opt in behaves
     * exactly as before.
     *
     * @param string $template
     * @return string
     */
    public function force_page_template($template) {
        global $wp_query;
        if (isset($wp_query->spg_is_virtual_page) && $wp_query->spg_is_virtual_page) {
            $candidates = ['spg-virtual-page.php', 'page.php', 'single.php', 'singular.php', 'index.php'];

            /**
             * Filters the theme templates considered for a virtual page, in order.
             *
             * @param string[] $candidates Template file names.
             * @param array    $set        The set serving this request.
             */
            $candidates = apply_filters('spg_virtual_page_templates', $candidates, (array) $this->virtual_set);

            $new_template = locate_template($candidates);
            if (!empty($new_template)) {
                return $new_template;
            }
        }
        return $template;
    }

    public function intercept_sitemap_request(&$wp) {
        // Primary: our own rewrite rule set the query var.
        $sitemap_filename = isset($wp->query_vars['spg_sitemap_filename']) ? $wp->query_vars['spg_sitemap_filename'] : '';

        // Fallback: match the raw request path directly. This keeps our sitemap
        // working even when another plugin (e.g. Yoast SEO) claims a colliding
        // "*-sitemap.xml" rewrite rule. We only ever act on an .xml path that
        // exactly matches a configured filename, so other plugins' sitemaps are
        // never hijacked.
        if ($sitemap_filename === '' && !is_admin() && !empty($wp->request)) {
            $req = trim($wp->request, '/');
            if (substr($req, -4) === '.xml') {
                $sitemap_filename = $req;
            }
        }

        if ($sitemap_filename === '') {
            return;
        }

        $all_settings = get_option('spg_settings', array());
        $sitemap_set_id = null;

        foreach ($all_settings as $set_id => $set) {
            if (!empty($set['sitemap_filename'])) {
                $current_filename = $set['sitemap_filename'];
                if (substr($current_filename, -4) !== '.xml') {
                    $current_filename .= '.xml';
                }
                if ($current_filename === $sitemap_filename) {
                    $sitemap_set_id = $set_id;
                    break;
                }
            }
        }

        if ($sitemap_set_id !== null) {
            $this->generate_sitemap($sitemap_set_id);
            exit;
        }
    }
    
    private function get_source_data_for_set($set, $set_id) {
        $data_handler = new Simplify_Pages_Generator_Data_Handler();
        return $data_handler->get_source_data_for_set($set, $set_id);
    }
    
    private function build_url_from_format($format, $row, $set) {
        $url = ltrim($format, '/');
        preg_match_all('~\{\{spg_([^}]+)\}\}~', $url, $matches);
        if (!empty($matches[1])) {
            foreach ($matches[1] as $placeholder) {
                if (isset($row[$placeholder])) {
                    $replacement_value = sanitize_title(trim((string) $row[$placeholder]));
                    $url = str_replace('{{spg_' . $placeholder . '}}', $replacement_value, $url);
                }
            }
        }
        return trim($url, '/');
    }

    /**
     * Render a template string against a data row using Twig, without ever
     * letting a Twig syntax error take down the whole page.
     *
     * Virtual page content comes from Elementor and can legitimately contain
     * stray "{{" / "{%" (inline JSON, JSON-LD, other JS frameworks, code
     * widgets). A raw Twig render on that would throw and white-screen the
     * page, so on any error we fall back to a plain, HTML-escaped placeholder
     * replacement and keep the page usable.
     *
     * @param string     $template_string
     * @param array|null $row Raw data row (column-name keys, no spg_ prefix).
     * @return string
     */
    /**
     * What a template is allowed to do.
     *
     * Twig is not a placeholder substituter, it is a language, and this plugin
     * feeds it strings that are not fully trusted:
     *
     * - A theme fragment ECHOES row values, and its output is then Twig-rendered.
     *   So a spreadsheet cell becomes template source. Whoever can edit the
     *   Google Sheet need not be a WordPress user at all.
     * - replace_seo_variables() splices the row-derived post title into a meta
     *   string via %%title%% and renders the result.
     * - code_template is admin-authored, but on multisite an administrator has
     *   neither unfiltered_html nor file editing, so arbitrary code there is a
     *   privilege escalation.
     *
     * Unsandboxed, "{{ [spg_c]|map(spg_f)|join }}" with columns c=id and f=system
     * executes system('id') on the server: Twig accepts a plain string where a
     * callable is expected. Verified against the vendored Twig 3.6.0.
     *
     * The allowlist below covers what a page template legitimately needs.
     * Anything else raises a SecurityError, which render_with_data() already
     * catches and degrades to plain placeholder replacement, so a blocked
     * expression costs an expression rather than the page.
     *
     * @return SecurityPolicy
     */
    private static function build_security_policy() {
        return new SecurityPolicy(
            // Tags
            array('if', 'for', 'set', 'verbatim', 'apply'),
            // Filters
            array(
                'escape', 'e', 'raw', 'upper', 'lower', 'title', 'capitalize',
                'trim', 'striptags', 'nl2br', 'length', 'join', 'split',
                'default', 'number_format', 'date', 'abs', 'round', 'replace',
                'slice', 'first', 'last', 'keys', 'sort', 'reverse', 'url_encode',
            ),
            // Methods on objects: none. Rows are scalars.
            array(),
            // Properties on objects: none.
            array(),
            // Functions
            array('range', 'max', 'min', 'random', 'date')
        );
    }

    private function render_with_data($template_string, $row) {
        $template_string = (string) $template_string;
        if ($template_string === '' || (strpos($template_string, '{{') === false && strpos($template_string, '{%') === false)) {
            return $template_string;
        }

        $twig_data = [];
        if (!empty($row) && is_array($row)) {
            foreach ($row as $key => $value) {
                $twig_data['spg_' . $key] = $value;
            }
        }

        try {
            // One shared Environment/loader for the whole request. ArrayLoader
            // keys its cache on the template source, so identical strings (the
            // same template title rendered against thousands of rows) compile
            // once instead of once per row.
            if (self::$twig_loader === null) {
                self::$twig_loader = new ArrayLoader();
                self::$twig_env = new Environment(self::$twig_loader);
                self::$twig_env->addExtension(new SandboxExtension(self::build_security_policy(), true));
            }
            self::$twig_loader->setTemplate('spg_tpl', $template_string);
            return self::$twig_env->render('spg_tpl', $twig_data);
        } catch (\Throwable $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('SPG: Twig render failed, using fallback replacement. ' . $e->getMessage());
            }
            $search = [];
            $replace = [];
            foreach ($twig_data as $key => $value) {
                $val = esc_html((string) $value);
                $search[] = '{{' . $key . '}}';
                $replace[] = $val;
                $search[] = '{{ ' . $key . ' }}';
                $replace[] = $val;
            }
            return str_replace($search, $replace, $template_string);
        }
    }

    /**
     * Build (and cache) a slug => data-row map for a set so a front-end request
     * resolves a virtual page with an O(1) lookup instead of rebuilding a slug
     * for every data row on every request.
     *
     * Invalidated together with the data cache when the set is saved, re-fetched
     * or deleted (see the Admin class).
     *
     * @param array $set
     * @param int   $set_id
     * @return array slug => row
     */
    private function get_slug_map_for_set($set, $set_id) {
        $cache_key = 'spg_slugmap_' . $set_id;
        $map = get_transient($cache_key);
        if (is_array($map)) {
            return $map;
        }

        $data = $this->get_source_data_for_set($set, $set_id);
        $map = [];
        if (!empty($data)) {
            foreach ($data as $row) {
                $slug = $this->build_url_from_format($set['url_format'], $row, $set);
                // First-wins on slug collisions (matches previous behaviour).
                if ($slug !== '' && !isset($map[$slug])) {
                    $map[$slug] = $row;
                }
            }
        }

        $sync_frequency = isset($set['sync_frequency']) ? $set['sync_frequency'] : 'live';
        $expiration = ($sync_frequency === 'live') ? HOUR_IN_SECONDS : 10 * MINUTE_IN_SECONDS;
        set_transient($cache_key, $map, $expiration);

        return $map;
    }

    private function generate_sitemap($sitemap_id) {
        header('Content-Type: text/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        $all_settings = get_option('spg_settings', array());
        $set = isset($all_settings[$sitemap_id]) ? $all_settings[$sitemap_id] : null;
        if (!$set || empty($set['url_format'])) { echo '<!-- Sitemap set not found or URL format is empty -->'; echo '</urlset>'; return; }
        $data = $this->get_source_data_for_set($set, $sitemap_id);
        if (empty($data)) { echo '<!-- No data found for this sitemap -->'; echo '</urlset>'; return; }

        // Derive lastmod from the template page rather than the current time:
        // a clock-based value changes on every request and tells crawlers
        // nothing about whether the page actually changed.
        // Resolve through the renderer rather than get_post(), so this shares one
        // definition of "the template post for a set" with the request path. A
        // set with no page yields a synthetic post whose post_modified_gmt the
        // renderer has already converted from the set's site-local last_updated.
        $template_post  = $this->renderer()->resolve_template_post($set);
        $lastmod_source = ($template_post && !empty($template_post->post_modified_gmt) && $template_post->post_modified_gmt !== '0000-00-00 00:00:00')
            ? strtotime($template_post->post_modified_gmt . ' UTC')
            : time();
        $lastmod = gmdate('c', $lastmod_source ?: time());

        foreach ($data as $row) {
            $url = $this->build_url_from_format($set['url_format'], $row, $set);
            $full_url = home_url('/' . $url);
            echo "\t" . '<url>' . "\n";
            echo "\t\t" . '<loc>' . esc_url($full_url) . '</loc>' . "\n";
            echo "\t\t" . '<lastmod>' . esc_html($lastmod) . '</lastmod>' . "\n";
            echo "\t\t" . '<changefreq>' . esc_html(isset($set['sitemap_frequency']) ? $set['sitemap_frequency'] : 'daily') . '</changefreq>' . "\n";
            echo "\t\t" . '<priority>' . esc_html(isset($set['sitemap_priority']) ? floatval($set['sitemap_priority']) : '0.5') . '</priority>' . "\n";
            echo "\t" . '</url>' . "\n";
        }
        echo '</urlset>';
    }
}