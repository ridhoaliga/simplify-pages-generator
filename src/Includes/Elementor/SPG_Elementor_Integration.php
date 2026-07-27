<?php
namespace SimplifyPagesGenerator\Includes\Elementor;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use Elementor\Controls_Manager;
use Elementor\Element_Base;
use Elementor\Plugin;
use Elementor\Repeater;

class SPG_Elementor_Integration {

    public function __construct() {
        // --- Editor & Frontend Hooks ---
        add_action('elementor/element/common/_section_style/after_section_end', [$this, 'add_visibility_controls'], 10, 2);
        add_action('elementor/element/column/section_advanced/after_section_end', [$this, 'add_visibility_controls'], 10, 2);
        add_action('elementor/element/section/section_advanced/after_section_end', [$this, 'add_visibility_controls'], 10, 2);
        add_filter('template_include', [$this, 'force_elementor_template_wrapper'], 99);

        // --- Editor-Only Hooks ---
        add_action('elementor/editor/before_enqueue_scripts', [$this, 'enqueue_editor_scripts_and_data']);
        add_filter('elementor/frontend/widget/should_render', [$this, 'should_render_element_in_editor'], 10, 2);
        add_filter('elementor/frontend/column/should_render', [$this, 'should_render_element_in_editor'], 10, 2);
        add_filter('elementor/frontend/section/should_render', [$this, 'should_render_element_in_editor'], 10, 2);

        // --- Frontend-Only Hooks ---
        add_filter('elementor/frontend/widget/render_content', [$this, 'wrap_frontend_content_with_shortcode'], 10, 2);
        add_filter('elementor/frontend/column/render_content', [$this, 'wrap_frontend_content_with_shortcode'], 10, 2);
        add_filter('elementor/frontend/section/render_content', [$this, 'wrap_frontend_content_with_shortcode'], 10, 2);
    }

    public function add_visibility_controls(Element_Base $element, $args) {
        if (!Plugin::$instance->editor->is_edit_mode()) return;
        
        $current_post_id = Plugin::$instance->editor->get_post_id();
        if (!$this->is_spg_template_page($current_post_id)) {
            return;
        }

        $element->start_controls_section('spg_visibility_section', ['label' => __('SPG Visibility', 'simplify-pages-generator'), 'tab' => Controls_Manager::TAB_ADVANCED]);
        $element->add_control('spg_visibility_enable', ['label' => __('Enable Conditions', 'simplify-pages-generator'), 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'no']);
        $element->add_control('spg_visibility_show_if', ['label' => __('Show If', 'simplify-pages-generator'), 'type' => Controls_Manager::SELECT, 'options' => ['all' => __('All conditions match', 'simplify-pages-generator'), 'any' => __('Any condition matches', 'simplify-pages-generator')], 'default' => 'all', 'condition' => ['spg_visibility_enable' => 'yes']]);
        
        $repeater = new Repeater();
        $repeater->add_control('spg_column_name', ['label' => __('Column Name', 'simplify-pages-generator'), 'type' => Controls_Manager::TEXT, 'label_block' => true, 'placeholder' => __('Enter column name or {{spg_...}}', 'simplify-pages-generator'), 'dynamic' => ['active' => true]]);
        $repeater->add_control('spg_condition', ['label' => __('Condition', 'simplify-pages-generator'), 'type' => Controls_Manager::SELECT, 'default' => 'equals', 'options' => ['has_any_value' => __('Has Any Value', 'simplify-pages-generator'), 'is_empty' => __('Is Empty', 'simplify-pages-generator'), 'equals' => __('Equals', 'simplify-pages-generator'), 'not_equals' => __('Not Equals', 'simplify-pages-generator'), 'contains' => __('Contains', 'simplify-pages-generator'), 'not_contains' => __('Not Contains', 'simplify-pages-generator'), 'greater_than' => __('Greater Than (numeric)', 'simplify-pages-generator'), 'greater_than_or_equals' => __('Greater Than or Equals (numeric)', 'simplify-pages-generator'), 'less_than' => __('Less Than (numeric)', 'simplify-pages-generator'), 'less_than_or_equals' => __('Less Than or Equals (numeric)', 'simplify-pages-generator'), 'matches_regex' => __('Matches Regular Expression', 'simplify-pages-generator')]]);
        $repeater->add_control('spg_value', ['label' => __('Value', 'simplify-pages-generator'), 'type' => Controls_Manager::TEXT, 'placeholder' => __('Enter value or {{spg_...}}', 'simplify-pages-generator'), 'dynamic' => ['active' => true]]);
        
        $element->add_control('spg_conditions', ['label' => __('Conditions', 'simplify-pages-generator'), 'type' => Controls_Manager::REPEATER, 'fields' => $repeater->get_controls(), 'title_field' => '{{{ spg_column_name }}} {{{ spg_condition }}} {{{ spg_value }}}', 'condition' => ['spg_visibility_enable' => 'yes']]);
        $element->end_controls_section();
    }

    public function enqueue_editor_scripts_and_data() {
        $current_post_id = get_the_ID();
        if (!$current_post_id || !$this->is_spg_template_page($current_post_id)) {
            return;
        }

        $sample_data = $this->get_sample_data_for_template($current_post_id);
        if (empty($sample_data)) {
            return;
        }

        $script_path = 'assets/js/spg-editor-preview.js';
        $script_url = SPG_PLUGIN_URL . $script_path;
        $script_version = @filemtime(SPG_PLUGIN_PATH . $script_path) ?: time();

        wp_enqueue_script('spg-editor-preview', $script_url, ['elementor-frontend'], $script_version, true);

        $placeholders = [];
        foreach ($sample_data as $key => $value) {
            $placeholders['{{spg_' . $key . '}}'] = (string) $value;
        }
        wp_localize_script('spg-editor-preview', 'spgEditorData', ['placeholders' => $placeholders]);
    }

    public function should_render_element_in_editor($should_render, $element) {
        if (!Plugin::$instance->editor->is_edit_mode()) {
            return $should_render;
        }

        $settings = $element->get_settings_for_display();
        if (empty($settings['spg_visibility_enable']) || 'yes' !== $settings['spg_visibility_enable']) {
            return true;
        }

        $conditions = $settings['spg_conditions'] ?? [];
        if (empty($conditions)) {
            return true;
        }

        $sample_data_row = $this->get_sample_data_for_template(Plugin::$instance->editor->get_post_id());
        if (empty($sample_data_row)) {
            return true; // Can't evaluate, so show by default in editor.
        }

        $search = [];
        $replace = [];
        foreach ($sample_data_row as $key => $value) {
            $search[] = '{{spg_' . $key . '}}';
            $replace[] = (string) $value;
        }

        $rendered_conditions = [];
        foreach ($conditions as $condition) {
            if (empty($condition['spg_column_name'])) continue;
            $rendered_conditions[] = [
                'spg_column_name' => str_replace($search, $replace, $condition['spg_column_name']),
                'spg_condition'   => $condition['spg_condition'],
                'spg_value'       => str_replace($search, $replace, $condition['spg_value']),
            ];
        }

        $evaluator = new SPG_Condition_Evaluator();
        return $evaluator->evaluate($rendered_conditions, $settings['spg_visibility_show_if'] ?? 'all', $sample_data_row);
    }

    public function wrap_frontend_content_with_shortcode($content, $element) {
        if (Plugin::$instance->editor->is_edit_mode()) {
            return $content; // This function is now frontend-only.
        }

        $settings = $element->get_settings_for_display();
        if (empty($settings['spg_visibility_enable']) || 'yes' !== $settings['spg_visibility_enable']) {
            return $content;
        }

        global $wp_query;
        if (!isset($wp_query->spg_is_virtual_page) || !$wp_query->spg_is_virtual_page) {
            return '';
        }

        $conditions = $settings['spg_conditions'] ?? [];
        if (empty($conditions)) {
            return $content;
        }

        $logic = $settings['spg_visibility_show_if'] ?? 'all';
        $shortcode_atts = ' logic="' . esc_attr($logic) . '"';
        $index = 0;
        foreach ($conditions as $condition) {
            if (empty($condition['spg_column_name'])) continue;
            $shortcode_atts .= sprintf(' if%d_column="%s" if%d_condition="%s" if%d_value="%s"', $index, esc_attr($condition['spg_column_name']), $index, esc_attr($condition['spg_condition']), $index, esc_attr($condition['spg_value']));
            $index++;
        }

        return $index > 0 ? '[spg' . $shortcode_atts . ']' . $content . '[/spg]' : $content;
    }

    public function force_elementor_template_wrapper($template) {
        $post_id = get_the_ID();

        if ($post_id && $this->is_spg_template_page($post_id) && class_exists('\\Elementor\\Plugin') && Plugin::$instance->editor->is_edit_mode()) {
            $wrapper_path = SPG_PLUGIN_PATH . 'includes/elementor/template-wrapper.php';
            if (file_exists($wrapper_path)) {
                return $wrapper_path;
            }
        }

        return $template;
    }

    private function is_spg_template_page($post_id) {
        if (!$post_id) return false;
        $all_settings = get_option('spg_settings', []);
        foreach ($all_settings as $set) {
            if (isset($set['template_page']) && (int)$set['template_page'] === $post_id) {
                return true;
            }
        }
        return false;
    }

    private function get_sample_data_for_template($template_id) {
        static $sample_data_cache = [];
        if (isset($sample_data_cache[$template_id])) {
            return $sample_data_cache[$template_id];
        }

        if (!$this->is_spg_template_page($template_id)) {
            return [];
        }

        $all_settings = get_option('spg_settings', []);
        $target_set = null;
        $target_set_id = null;
        foreach ($all_settings as $set_id => $set) {
            if (isset($set['template_page']) && (int)$set['template_page'] === $template_id) {
                $target_set = $set;
                $target_set_id = $set_id;
                break;
            }
        }

        if (!$target_set) {
            return [];
        }

        if (!class_exists('\\SimplifyPagesGenerator\\Includes\\Simplify_Pages_Generator_Data_Handler')) {
            require_once SPG_PLUGIN_PATH . 'src/Includes/Simplify_Pages_Generator_Data_Handler.php';
        }
        
        $data_handler = new \SimplifyPagesGenerator\Includes\Simplify_Pages_Generator_Data_Handler();
        $full_data = $data_handler->get_source_data_for_set($target_set, $target_set_id);

        $sample_data_cache[$template_id] = !empty($full_data) ? $full_data[0] : [];
        return $sample_data_cache[$template_id];
    }
}
