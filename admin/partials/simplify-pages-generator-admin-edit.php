<?php
$set_id = isset($_GET['id']) ? intval($_GET['id']) : -1;
$settings = get_option('spg_settings', array());
$current_set = ($set_id !== -1 && isset($settings[$set_id])) ? $settings[$set_id] : null;

$page_title = ($set_id !== -1) ? __('Edit Virtual Page Set', 'simplify-pages-generator') : __('Add New Virtual Page Set', 'simplify-pages-generator');
?>
<style>
/* Toggle Switch CSS */
.spg-switch { position: relative; display: inline-block; width: 60px; height: 34px; }
.spg-switch input { opacity: 0; width: 0; height: 0; }
.spg-slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: #ccc; transition: .4s; }
.spg-slider:before { position: absolute; content: ""; height: 26px; width: 26px; left: 4px; bottom: 4px; background-color: white; transition: .4s; }
input:checked + .spg-slider { background-color: #2196F3; }
input:focus + .spg-slider { box-shadow: 0 0 1px #2196F3; }
input:checked + .spg-slider:before { transform: translateX(26px); }
.spg-slider.round { border-radius: 34px; }
.spg-slider.round:before { border-radius: 50%; }
</style>
<div class="wrap">
    <h1><?php echo esc_html($page_title); ?></h1>

    <?php if (isset($_GET['settings-updated']) && $_GET['settings-updated']) : ?>
        <div id="message" class="updated notice is-dismissible">
            <p><strong><?php _e('Settings saved.', 'simplify-pages-generator'); ?></strong></p>
        </div>
    <?php endif; ?>

    <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" enctype="multipart/form-data">
        <input type="hidden" name="action" value="spg_save_settings">
        <input type="hidden" id="set_id" name="set_id" value="<?php echo $set_id; ?>">
        <?php wp_nonce_field('spg_save_action', 'spg_nonce'); ?>

        <div id="poststuff">
            <div id="post-body" class="metabox-holder columns-1">
                <div id="post-body-content">
                    
                    <div id="titlediv">
                        <div id="titlewrap">
                            <label class="screen-reader-text" id="title-prompt-text" for="title"><?php _e('Enter title here', 'simplify-pages-generator'); ?></label>
                            <input type="text" name="set_name" size="30" value="<?php echo isset($current_set['set_name']) ? esc_attr($current_set['set_name']) : ''; ?>" id="title" spellcheck="true" autocomplete="off" placeholder="<?php _e('Enter Set Name Here', 'simplify-pages-generator'); ?>" />
                        </div>
                    </div>

                    <h2 id="spg-main-tabs" class="nav-tab-wrapper">
                        <a href="#main" class="nav-tab nav-tab-active"><?php _e('Main', 'simplify-pages-generator'); ?></a>
                        <a href="#sitemap" class="nav-tab"><?php _e('Sitemap', 'simplify-pages-generator'); ?></a>
                    </h2>

                    <div id="main" class="tab-content">
                        <div class="postbox">
                            <h2 class="hndle"><span><?php _e('Source Settings', 'simplify-pages-generator'); ?></span></h2>
                            <div class="inside">
                                <table class="form-table">
                                    <tr>
                                        <th scope="row"><?php _e('Source Type', 'simplify-pages-generator'); ?></th>
                                        <td>
                                            <select id="spg_source_type" name="source_type">
                                                <option value="csv" <?php selected(isset($current_set['source_type']) ? $current_set['source_type'] : '', 'csv'); ?>><?php _e('CSV File', 'simplify-pages-generator'); ?></option>
                                                <option value="gsheet" <?php selected(isset($current_set['source_type']) ? $current_set['source_type'] : '', 'gsheet'); ?>><?php _e('Google Sheet', 'simplify-pages-generator'); ?></option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr id="spg_csv_upload_row" style="display:none;">
                                        <th scope="row"><?php _e('Upload CSV', 'simplify-pages-generator'); ?></th>
                                        <td>
                                            <input type="text" id="spg_csv_filename" class="regular-text" value="<?php echo isset($current_set['csv_attachment_id']) ? esc_attr(basename(wp_get_attachment_url($current_set['csv_attachment_id']))) : ''; ?>" readonly />
                                            <input type="hidden" id="spg_csv_attachment_id" name="csv_attachment_id" value="<?php echo isset($current_set['csv_attachment_id']) ? esc_attr($current_set['csv_attachment_id']) : ''; ?>" />
                                            <button type="button" class="button" id="spg_upload_csv_button"><?php _e('Select CSV File', 'simplify-pages-generator'); ?></button>
                                            <p class="description"><?php _e('Upload your CSV file via the Media Library.', 'simplify-pages-generator'); ?></p>
                                        </td>
                                    </tr>
                                    <tr id="spg_gsheet_url_row" style="display:none;">
                                        <th scope="row"><?php _e('Google Sheet URL', 'simplify-pages-generator'); ?></th>
                                        <td><input type="text" name="gsheet_url" value="<?php echo isset($current_set['gsheet_url']) ? esc_attr($current_set['gsheet_url']) : ''; ?>" class="regular-text"/></td>
                                    </tr>
                                </table>
                                <table class="form-table spg-sync-options">
                                    <tr>
                                        <th scope="row"><?php _e('Sync Frequency', 'simplify-pages-generator'); ?></th>
                                        <td>
                                            <select id="spg_sync_frequency" name="sync_frequency">
                                                <option value="live" <?php selected(isset($current_set['sync_frequency']) ? $current_set['sync_frequency'] : 'live', 'live'); ?>><?php _e('Live', 'simplify-pages-generator'); ?></option>
                                                <option value="manual" <?php selected(isset($current_set['sync_frequency']) ? $current_set['sync_frequency'] : '', 'manual'); ?>><?php _e('Manual', 'simplify-pages-generator'); ?></option>
                                            </select>
                                            <p class="description"><?php _e('Live: Fetches new data every hour. Manual: Fetches data only when settings are saved or "Fetch Now" is clicked.', 'simplify-pages-generator'); ?></p>
                                        </td>
                                    </tr>
                                    <tr id="spg_fetch_now_row" style="display: none;">
                                        <th scope="row"></th>
                                        <td>
                                            <button type="button" id="spg_fetch_now_button" class="button button-secondary"><?php _e('Fetch Now', 'simplify-pages-generator'); ?></button>
                                            <span id="spg_fetch_status" style="margin-left: 10px;"></span>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        <div class="postbox">
                            <h2 class="hndle"><span><?php _e('Project Settings', 'simplify-pages-generator'); ?></span></h2>
                            <div class="inside">
                                <div class="nav-tab-wrapper" style="padding-bottom: 0; border-bottom: none; margin-bottom: 10px;">
                                    <a href="#project-general" class="nav-tab nav-tab-active project-settings-tab"><?php _e('General', 'simplify-pages-generator'); ?></a>
                                    <a href="#project-advanced" class="nav-tab project-settings-tab"><?php _e('Advanced Settings', 'simplify-pages-generator'); ?></a>
                                </div>

                                <div id="project-general" class="project-tab-content">
                                    <table class="form-table">
                                        <tr>
                                            <th scope="row"><?php _e('Entity Type', 'simplify-pages-generator'); ?></th>
                                            <td>
                                                <?php
                                                $post_types = get_post_types(array('public' => true), 'objects');
                                                unset($post_types['attachment']); // Exclude Media
                                                $selected_entity_type = isset($current_set['entity_type']) ? $current_set['entity_type'] : 'page';
                                                ?>
                                                <select name="entity_type">
                                                    <?php foreach ($post_types as $post_type) : ?>
                                                        <option value="<?php echo esc_attr($post_type->name); ?>" <?php selected($selected_entity_type, $post_type->name); ?>>
                                                            <?php echo esc_html($post_type->labels->singular_name); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <p class="description"><?php _e('Select the type of content to generate.', 'simplify-pages-generator'); ?></p>
                                            </td>
                                        </tr>
                                    </table>
                                </div>
                                <div id="project-advanced" class="project-tab-content" style="display: none;">
                                    <table class="form-table">
                                        <tr>
                                            <th scope="row"><?php _e('Hide Template Page', 'simplify-pages-generator'); ?></th>
                                            <td>
                                                <label class="spg-switch">
                                                    <input type="checkbox" name="hide_template_page" value="1" <?php checked(isset($current_set['hide_template_page']) ? $current_set['hide_template_page'] : 0, 1); ?>>
                                                    <span class="spg-slider round"></span>
                                                </label>
                                                <p class="description"><?php _e('If checked, the original template page will return a 404 error if accessed directly and will be excluded from site search results. It will also be hidden from search engines (noindex).', 'simplify-pages-generator'); ?></p>
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row"><?php _e('Include generated pages in your site search results?', 'simplify-pages-generator'); ?></th>
                                            <td>
                                                <label class="spg-switch">
                                                    <input type="checkbox" name="include_in_search" value="1" <?php checked(isset($current_set['include_in_search']) ? $current_set['include_in_search'] : 0, 1); ?>>
                                                    <span class="spg-slider round"></span>
                                                </label>
                                                <p class="description"><?php _e('If checked, generated pages (virtual pages created from your data source) will be included in your WordPress site search results.', 'simplify-pages-generator'); ?></p>
                                            </td>
                                        </tr>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <div class="postbox">
                            <h2 class="hndle"><span><?php _e('Template', 'simplify-pages-generator'); ?></span></h2>
                            <div class="inside">
                                <table class="form-table">
                                    <tr>
                                        <th scope="row"><label for="spg_template_source"><?php _e('Template Source', 'simplify-pages-generator'); ?></label></th>
                                        <td>
                                            <?php $template_source = isset($current_set['template_source']) ? $current_set['template_source'] : 'elementor'; ?>
                                            <select id="spg_template_source" name="template_source">
                                                <option value="elementor" <?php selected($template_source, 'elementor'); ?>><?php _e('Elementor Page', 'simplify-pages-generator'); ?></option>
                                                <option value="code" <?php selected($template_source, 'code'); ?>><?php _e('Code Editor', 'simplify-pages-generator'); ?></option>
                                                <option value="theme_file" <?php selected($template_source, 'theme_file'); ?>><?php _e('Theme File', 'simplify-pages-generator'); ?></option>
                                            </select>
                                            <p class="description"><?php _e('Where the markup for each generated page comes from.', 'simplify-pages-generator'); ?></p>
                                        </td>
                                    </tr>
                                    <tr id="spg_template_page_row">
                                        <th scope="row"><?php _e('Template Page', 'simplify-pages-generator'); ?></th>
                                        <td>
                                            <select id="spg_template_page_select" name="template_page" style="width: 75%;">
                                                <?php
                                                $selected_page_id = isset($current_set['template_page']) ? $current_set['template_page'] : 0;
                                                if ($selected_page_id) {
                                                    $page = get_post($selected_page_id);
                                                    if ($page) {
                                                        echo '<option value="' . esc_attr($page->ID) . '" selected="selected">' . esc_html($page->post_title) . '</option>';
                                                    }
                                                }
                                                ?>
                                            </select>
                                            <a href="<?php echo esc_url(get_edit_post_link($selected_page_id)); ?>" id="spg_edit_template_link" target="_blank" class="button button-secondary" style="margin-left: 10px; <?php echo $selected_page_id ? '' : 'display:none;'; ?>"><?php _e('Edit Page', 'simplify-pages-generator'); ?></a>
                                            <p class="description spg-template-page-optional" style="display:none;"><?php _e('Optional. Leave empty to run without a WordPress page and supply the title below instead.', 'simplify-pages-generator'); ?></p>
                                        </td>
                                    </tr>
                                    <tr id="spg_code_template_row" style="display:none;">
                                        <th scope="row"><label for="spg_code_template"><?php _e('Template Code', 'simplify-pages-generator'); ?></label></th>
                                        <td>
                                            <textarea id="spg_code_template" name="code_template" rows="18" class="large-text code"><?php echo esc_textarea(isset($current_set['code_template']) ? $current_set['code_template'] : ''); ?></textarea>
                                            <p class="description"><?php _e('HTML with Twig placeholders such as <code>{{spg_name}}</code>. Shortcodes work. PHP is not executed and its tags are stripped on save.', 'simplify-pages-generator'); ?></p>
                                        </td>
                                    </tr>
                                    <tr id="spg_theme_file_row" style="display:none;">
                                        <th scope="row"><label for="spg_theme_template_file"><?php _e('Theme File', 'simplify-pages-generator'); ?></label></th>
                                        <td>
                                            <?php
                                            $scanner = new \SimplifyPagesGenerator\Includes\Template\SPG_Theme_Template_Scanner();
                                            $theme_templates = $scanner->get_templates();
                                            $selected_theme_file = isset($current_set['theme_template_file']) ? $current_set['theme_template_file'] : '';
                                            ?>
                                            <select id="spg_theme_template_file" name="theme_template_file">
                                                <option value=""><?php _e('— Select a file —', 'simplify-pages-generator'); ?></option>
                                                <?php foreach ($theme_templates as $relative => $label) : ?>
                                                    <option value="<?php echo esc_attr($relative); ?>" <?php selected($selected_theme_file, $relative); ?>><?php echo esc_html($label . ' (' . $relative . ')'); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <?php if (empty($theme_templates)) : ?>
                                                <p class="description"><?php _e('No theme files declare an SPG template. Add a header comment <code>/* SPG Template: My Layout */</code> to a PHP file in your theme.', 'simplify-pages-generator'); ?></p>
                                            <?php endif; ?>
                                            <?php
                                            if ($selected_theme_file) {
                                                $resolved = $scanner->resolve($selected_theme_file);
                                                if ($resolved) {
                                                    echo '<p class="description" style="color:#1e7e34;">' . esc_html__('Resolved:', 'simplify-pages-generator') . ' <code>' . esc_html($resolved) . '</code></p>';
                                                } else {
                                                    echo '<p class="description" style="color:#b32d2e;"><strong>' . esc_html__('Not found:', 'simplify-pages-generator') . '</strong> <code>' . esc_html($selected_theme_file) . '</code></p>';
                                                }
                                            }
                                            ?>
                                        </td>
                                    </tr>
                                    <tr class="spg-virtual-meta-row" style="display:none;">
                                        <th scope="row"><label for="spg_virtual_title"><?php _e('Page Title', 'simplify-pages-generator'); ?></label></th>
                                        <td>
                                            <input type="text" id="spg_virtual_title" name="virtual_title" class="large-text" value="<?php echo esc_attr(isset($current_set['virtual_title']) ? $current_set['virtual_title'] : ''); ?>" />
                                            <p class="description"><?php _e('Required when no Template Page is selected. Accepts <code>{{spg_column}}</code>.', 'simplify-pages-generator'); ?></p>
                                        </td>
                                    </tr>
                                    <tr class="spg-virtual-meta-row" style="display:none;">
                                        <th scope="row"><label for="spg_virtual_excerpt"><?php _e('Meta Description', 'simplify-pages-generator'); ?></label></th>
                                        <td>
                                            <textarea id="spg_virtual_excerpt" name="virtual_excerpt" rows="3" class="large-text"><?php echo esc_textarea(isset($current_set['virtual_excerpt']) ? $current_set['virtual_excerpt'] : ''); ?></textarea>
                                            <p class="description"><?php _e('Accepts <code>{{spg_column}}</code>.', 'simplify-pages-generator'); ?></p>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        <?php if ($set_id !== -1) : ?>
                        <div class="postbox">
                            <h2 class="hndle"><span><?php _e('Generate URLs', 'simplify-pages-generator'); ?></span></h2>
                            <div class="inside">
                                <table class="form-table">
                                    <tr>
                                        <th scope="row"><label for="spg_url_format"><?php _e('URL Format', 'simplify-pages-generator'); ?></label></th>
                                        <td>
                                            <div style="display: flex; align-items: center; gap: 10px;">
                                                <input type="text" id="spg_url_format" name="url_format" value="<?php echo isset($current_set['url_format']) ? esc_attr($current_set['url_format']) : '{{spg_slug}}'; ?>" class="large-text" style="flex-grow: 1;"/>
                                                <select id="spg_insert_placeholder">
                                                    <option value=""><?php _e('Insert Placeholder', 'simplify-pages-generator'); ?></option>
                                                </select>
                                            </div>
                                            <p class="description"><?php _e('Example: <code>/products/{{spg_category}}/{{spg_slug}}</code>', 'simplify-pages-generator'); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><?php _e('Trailing Slash', 'simplify-pages-generator'); ?></th>
                                        <td>
                                            <?php $trailing_slash_setting = isset($current_set['trailing_slash_setting']) ? $current_set['trailing_slash_setting'] : 'default'; ?>
                                            <label>
                                                <input type="radio" name="trailing_slash_setting" value="default" <?php checked($trailing_slash_setting, 'default'); ?> />
                                                <?php _e('Default (WordPress setting)', 'simplify-pages-generator'); ?>
                                            </label><br>
                                            <label>
                                                <input type="radio" name="trailing_slash_setting" value="without" <?php checked($trailing_slash_setting, 'without'); ?> />
                                                <?php _e('Always without trailing slash', 'simplify-pages-generator'); ?>
                                            </label>
                                            <p class="description"><?php _e('Control the trailing slash behavior for generated URLs.', 'simplify-pages-generator'); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><?php _e('URL Preview', 'simplify-pages-generator'); ?></th>
                                        <td>
                                            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px;">
                                                <div style="flex: 1 1 400px;">
                                                    <strong><?php _e('Preview URL:', 'simplify-pages-generator'); ?></strong>
                                                    <p><a id="spg_url_preview" href="#" target="_blank"></a></p>
                                                </div>
                                            </div>
                                            <button type="button" id="spg-view-generated-urls" class="button button-secondary" style="margin-top: 15px;"><?php _e('View All Generated URLs', 'simplify-pages-generator'); ?></button>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        <div class="postbox">
                            <h2 class="hndle"><span><?php _e('Data Preview', 'simplify-pages-generator'); ?></span></h2>
                            <div class="inside">
                                <div id="spg-data-preview-preload" style="text-align:center;"><p>Loading data...</p></div>
                                <div id="spg-data-preview-table-wrapper" style="display:none;">
                                    <table class="wp-list-table widefat fixed striped">
                                        <thead id="spg-data-preview-head"></thead>
                                        <tbody id="spg-data-preview-body"></tbody>
                                    </table>
                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 10px;">
                                        <button type="button" id="spg-view-all-btn" class="button"><?php _e('View All', 'simplify-pages-generator'); ?></button>
                                        <span id="spg-data-stats" style="font-style: italic; color: #666;"></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div id="sitemap" class="tab-content" style="display: none;">
                        <div class="postbox">
                            <h2 class="hndle"><span><?php _e('Sitemap Configuration', 'simplify-pages-generator'); ?></span></h2>
                            <div class="inside">
                                <table class="form-table">
                                    <tr>
                                        <th scope="row"><?php _e('Sitemap Filename', 'simplify-pages-generator'); ?></th>
                                        <td>
                                            <input type="text" name="sitemap_filename" value="<?php echo isset($current_set['sitemap_filename']) ? esc_attr($current_set['sitemap_filename']) : 'sitemap-' . $set_id; ?>" />.xml
                                            <?php 
                                                $sitemap_url = home_url('/' . (isset($current_set['sitemap_filename']) ? esc_attr($current_set['sitemap_filename']) : 'sitemap-' . $set_id) . '.xml');
                                            ?>
                                            <p class="description"><?php _e('Enter the filename for this sitemap (e.g., my-products). The full URL will be: ', 'simplify-pages-generator'); ?><a href="<?php echo esc_url($sitemap_url); ?>" target="_blank"><?php echo esc_url($sitemap_url); ?></a></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><?php _e('Frequency', 'simplify-pages-generator'); ?></th>
                                        <td>
                                            <select name="sitemap_frequency">
                                                <option value="always" <?php selected(isset($current_set['sitemap_frequency']) ? $current_set['sitemap_frequency'] : '', 'always'); ?>>Always</option>
                                                <option value="hourly" <?php selected(isset($current_set['sitemap_frequency']) ? $current_set['sitemap_frequency'] : '', 'hourly'); ?>>Hourly</option>
                                                <option value="daily" <?php selected(isset($current_set['sitemap_frequency']) ? $current_set['sitemap_frequency'] : '', 'daily'); ?>>Daily</option>
                                                <option value="weekly" <?php selected(isset($current_set['sitemap_frequency']) ? $current_set['sitemap_frequency'] : '', 'weekly'); ?>>Weekly</option>
                                                <option value="monthly" <?php selected(isset($current_set['sitemap_frequency']) ? $current_set['sitemap_frequency'] : '', 'monthly'); ?>>Monthly</option>
                                                <option value="yearly" <?php selected(isset($current_set['sitemap_frequency']) ? $current_set['sitemap_frequency'] : '', 'yearly'); ?>>Yearly</option>
                                                <option value="never" <?php selected(isset($current_set['sitemap_frequency']) ? $current_set['sitemap_frequency'] : '', 'never'); ?>>Never</option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row"><?php _e('Priority', 'simplify-pages-generator'); ?></th>
                                        <td>
                                            <input type="number" step="0.1" min="0.0" max="1.0" name="sitemap_priority" value="<?php echo isset($current_set['sitemap_priority']) ? esc_attr($current_set['sitemap_priority']) : '0.5'; ?>" />
                                            <p class="description"><?php _e('Priority of this URL relative to other URLs on your site. Valid values range from 0.0 to 1.0.', 'simplify-pages-generator'); ?></p>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
        <?php submit_button(__('Save Settings', 'simplify-pages-generator')); ?>
    </form>

    <!-- Modal for full data view -->
    <div id="spg-modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.7); z-index:9999;">
        <div style="background:white; width:80%; max-width:1200px; margin:5% auto; padding:20px; overflow-y:auto; max-height:90%; box-sizing: border-box;">
            <button type="button" id="spg-modal-close" class="button" style="float:right;">X</button>
            <h2><?php _e('Full Data View', 'simplify-pages-generator'); ?></h2>
            <div class="tablenav top">
                <div class="alignleft actions">
                    <label for="spg-per-page">Filter page:</label>
                    <select id="spg-per-page">
                        <option value="10">10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                        <option value="75">75</option>
                        <option value="100">100</option>
                    </select>
                </div>
                <div id="spg-pagination" class="tablenav-pages"></div>
            </div>
            <div style="overflow-x: auto;">
                <table class="wp-list-table widefat striped">
                    <thead id="spg-modal-table-head"></thead>
                    <tbody id="spg-modal-table-body"></tbody>
                </table>
            </div>
        </div>
    </div>

    <div id="spg-generated-urls-modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.7); z-index:10000;">
        <div style="background:white; width:80%; max-width:800px; margin:5% auto; padding:20px; overflow-y:auto; max-height:90%; box-sizing: border-box;">
            <button type="button" id="spg-generated-urls-modal-close" class="button" style="float:right;">X</button>
            <h2><?php _e('All Generated URLs', 'simplify-pages-generator'); ?></h2>
            <div class="tablenav top">
                <div class="alignleft actions">
                    <label for="spg-urls-per-page" class="screen-reader-text"><?php _e('URLs per page', 'simplify-pages-generator'); ?></label>
                    <select id="spg-urls-per-page">
                        <option value="10">10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                    </select>
                    <button type="button" class="button" id="spg-urls-filter-btn"><?php _e('Filter', 'simplify-pages-generator'); ?></button>
                </div>
                <div id="spg-urls-pagination" class="tablenav-pages"></div>
            </div>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('Generated URL', 'simplify-pages-generator'); ?></th>
                    </tr>
                </thead>
                <tbody id="spg-generated-urls-table-body">
                </tbody>
            </table>
        </div>
    </div>

    <script type="text/javascript">
    jQuery(document).ready(function($) {
        // Source data is untrusted: a CSV or Google Sheet can carry markup in a
        // header or cell. Everything from the source is escaped before it is
        // interpolated into HTML below.
        function spgEsc(value) {
            return String(value === null || value === undefined ? '' : value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        // Mirrors sanitize_title() + sanitize_title_with_dashes() in the 'save'
        // context, so the previewed URL matches the slug the front end resolves.
        // The order matters: '/' becomes a dash, remaining non-ASCII is
        // percent-encoded (utf8_uri_encode), disallowed characters are DROPPED
        // rather than turned into dashes, and only then is whitespace collapsed.
        // Letters remove_accents() folds but Unicode NFD cannot decompose.
        const spgAccentMap = {
            '\u00df': 's', '\u00f8': 'o', '\u00e6': 'ae', '\u0153': 'oe', '\u00f0': 'd',
            '\u00fe': 'th', '\u0142': 'l', '\u0111': 'd', '\u0131': 'i', '\u0127': 'h'
        };
        // Percent-encoded octets the 'save' context rewrites, copied from core.
        const spgOctetsToDash = ['%c2%a0', '%e2%80%91', '%e2%80%93', '%e2%80%94',
            '%e2%80%80', '%e2%80%81', '%e2%80%82', '%e2%80%83', '%e2%80%84', '%e2%80%85',
            '%e2%80%86', '%e2%80%87', '%e2%80%88', '%e2%80%89', '%e2%80%8a', '%e2%80%a8',
            '%e2%80%a9', '%e2%80%af'];
        const spgOctetsToStrip = ['%c2%ad', '%c2%a1', '%c2%bf', '%c2%ab', '%c2%bb',
            '%e2%80%b9', '%e2%80%ba', '%e2%80%98', '%e2%80%99', '%e2%80%9c', '%e2%80%9d',
            '%e2%80%9a', '%e2%80%9b', '%e2%80%9e', '%e2%80%9f', '%e2%80%a2', '%c2%a9',
            '%c2%ae', '%c2%b0', '%e2%80%a6', '%e2%84%a2', '%c2%b4', '%cb%8a', '%cc%81',
            '%cd%81', '%cc%80', '%cc%84', '%cc%8c', '%e2%80%8b', '%e2%80%8c', '%e2%80%8d',
            '%e2%80%8e', '%e2%80%8f', '%e2%80%aa', '%e2%80%ab', '%e2%80%ac', '%e2%80%ad',
            '%e2%80%ae', '%ef%bb%bf', '%ef%bf%bc'];

        function spgSlugify(value) {
            // remove_accents() only folds Latin characters, so strip combining
            // marks solely from ASCII Latin bases and recompose the rest \u2014
            // otherwise Greek/Cyrillic accents (\u03ac -> \u03b1) would be lost too.
            let s = String(value === null || value === undefined ? '' : value)
                .normalize('NFD')
                .replace(/([A-Za-z])[\u0300-\u036f]+/g, '$1')
                .normalize('NFC')
                .replace(/[\u00df\u00f8\u00e6\u0153\u00f0\u00fe\u0142\u0111\u0131\u0127]/gi, ch => spgAccentMap[ch.toLowerCase()]);

            // Drop stray '%' that is not already a valid escaped octet.
            s = s.replace(/%([a-fA-F0-9]{2})/g, '---$1---')
                 .replace(/%/g, '')
                 .replace(/---([a-fA-F0-9]{2})---/g, '%$1');

            s = s.toLowerCase()
                 // utf8_uri_encode(): remaining non-ASCII becomes lowercase octets.
                 .replace(/[^\x00-\x7F]/g, ch => encodeURIComponent(ch).toLowerCase());

            spgOctetsToDash.forEach(o => { s = s.split(o).join('-'); });
            spgOctetsToStrip.forEach(o => { s = s.split(o).join(''); });
            s = s.split('%c3%97').join('x').split('/').join('-');

            return s
                .replace(/&.+?;/g, '')
                .replace(/\./g, '-')
                .replace(/[^%a-z0-9 _-]/g, '')
                .replace(/\s+/g, '-')
                .replace(/-+/g, '-')
                .replace(/^-+|-+$/g, '');
        }

        // Initialize Select2
        const $templateSelect = $('#spg_template_page_select');
        if ($.fn.select2) {
            $templateSelect.select2({
                placeholder: '<?php echo esc_js(__('Select a template', 'simplify-pages-generator')); ?>',
                allowClear: true
            });
        }

        // Function to update the template selector
        function updateTemplateSelector(postType, selectedId) {
            $templateSelect.val(null).trigger('change').empty();
            $templateSelect.append(new Option('<?php _e('Loading...', 'simplify-pages-generator'); ?>', '')).prop('disabled', true);

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'spg_get_posts_for_entity_type',
                    post_type: postType,
                    nonce: '<?php echo wp_create_nonce('spg_get_posts_nonce'); ?>'
                },
                success: function(response) {
                    $templateSelect.empty().prop('disabled', false);
                    if (response.success) {
                        $templateSelect.append(new Option('<?php _e('Select a template', 'simplify-pages-generator'); ?>', ''));
                        response.data.forEach(function(post) {
                            $templateSelect.append(new Option(post.text, post.id));
                        });
                        if (selectedId) {
                            $templateSelect.val(selectedId).trigger('change');
                        }
                    } else {
                        $templateSelect.append(new Option('<?php _e('Error loading posts', 'simplify-pages-generator'); ?>', ''));
                    }
                }
            });
        }

        // Initial load
        const initialEntityType = $('select[name="entity_type"]').val();
        const initialTemplateId = <?php echo isset($current_set['template_page']) ? intval($current_set['template_page']) : 'null'; ?>;
        updateTemplateSelector(initialEntityType, initialTemplateId);

        // Handle change event for Entity Type
        $('select[name="entity_type"]').on('change', function() {
            updateTemplateSelector($(this).val(), null);
        });

        // Update "Edit Page" link
        $templateSelect.on('change', function() {
            const selectedId = $(this).val();
            const $editLink = $('#spg_edit_template_link');
            if (selectedId) {
                const editUrl = '<?php echo admin_url('post.php?action=edit&post='); ?>' + selectedId;
                $editLink.attr('href', editUrl).show();
            } else {
                $editLink.hide();
            }
        });

        // Main Tab handling
        $('#spg-main-tabs a').on('click', function(e) {
            e.preventDefault();
            
            // Update active tab class
            $('#spg-main-tabs a').removeClass('nav-tab-active');
            $(this).addClass('nav-tab-active');
            
            // Show/hide tab content
            $('.tab-content').hide();
            const target = $(this).attr('href');
            $(target).show();
        });

        // Project Settings Tab handling
        $('.project-settings-tab').on('click', function(e) {
            e.preventDefault();
            $('.project-settings-tab').removeClass('nav-tab-active');
            $(this).addClass('nav-tab-active');
            $('.project-tab-content').hide();
            const target = $(this).attr('href');
            $(target).show();
        });

        // Function to restore active tab on page load
        function restoreActiveTab() {
            const activeTab = window.location.hash || '#main';
            $('.nav-tab-wrapper a[href="' + activeTab + '"]').trigger('click');
        }

        restoreActiveTab();

        function toggleFetchNowButton() {
            if ($('#spg_sync_frequency').val() === 'manual') {
                $('#spg_fetch_now_row').show();
            } else {
                $('#spg_fetch_now_row').hide();
            }
        }

        toggleFetchNowButton();
        $('#spg_sync_frequency').on('change', toggleFetchNowButton);

        $('#spg_fetch_now_button').on('click', function() {
            const $button = $(this);
            const $status = $('#spg_fetch_status');
            const nonce = "<?php echo wp_create_nonce('spg_fetch_now_nonce'); ?>";

            $button.prop('disabled', true);
            $status.text('Fetching...').css('color', '');

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'spg_fetch_now',
                    set_id: set_id,
                    nonce: nonce
                },
                success: function(response) {
                    if (response.success) {
                        $status.text(response.data).css('color', 'green');
                        // Optionally, refresh the data preview
                        fetchData(); 
                    } else {
                        $status.text('Error: ' + response.data).css('color', 'red');
                    }
                },
                error: function() {
                    $status.text('AJAX error.').css('color', 'red');
                },
                complete: function() {
                    $button.prop('disabled', false);
                }
            });
        });

        function toggleSourceFields() {
            const sourceType = $('#spg_source_type').val();
            if (sourceType === 'csv') {
                $('#spg_csv_upload_row').show();
                $('#spg_gsheet_url_row').hide();
                $('.spg-sync-options').hide();
            } else {
                $('#spg_csv_upload_row').hide();
                $('#spg_gsheet_url_row').show();
                $('.spg-sync-options').show();
            }
        }

        toggleSourceFields();
        $('#spg_source_type').on('change', toggleSourceFields);

        // Template source switching. Mirrors toggleSourceFields() above so the
        // page has one consistent show/hide idiom.
        function toggleTemplateSourceFields() {
            const source = $('#spg_template_source').val();
            const isElementor = source === 'elementor';

            $('#spg_code_template_row').toggle(source === 'code');
            $('#spg_theme_file_row').toggle(source === 'theme_file');
            $('.spg-template-page-optional').toggle(!isElementor);

            // Metadata fields only matter when there is no page to take it from.
            const hasPage = !!$('#spg_template_page_select').val();
            $('.spg-virtual-meta-row').toggle(!isElementor && !hasPage);
        }

        toggleTemplateSourceFields();
        $('#spg_template_source').on('change', toggleTemplateSourceFields);
        $('#spg_template_page_select').on('change', toggleTemplateSourceFields);

        // Initialise CodeMirror when core provided settings and the editor is
        // actually on screen; initialising a hidden textarea mis-measures it.
        let spgEditorInstance = null;
        function initCodeEditor() {
            if (spgEditorInstance || !window.spgCodeEditorSettings || !wp.codeEditor) {
                return;
            }
            if (!$('#spg_code_template_row').is(':visible')) {
                return;
            }
            spgEditorInstance = wp.codeEditor.initialize($('#spg_code_template'), window.spgCodeEditorSettings);
        }

        initCodeEditor();
        $('#spg_template_source').on('change', initCodeEditor);

        const set_id = $('#set_id').val();
        let firstRowData = null;

        let headerForPlaceholder = [];

        function updateUrlPreview() {
            if (!firstRowData) return;
            let format = $('#spg_url_format').val();
            if (!format) return;
            let previewUrl = format;
            for (const key in firstRowData) {
                // split/join rather than RegExp: column names are not regex-safe
                // and raw values would let $& / $1 act as replacement patterns.
                // Slugify to match the sanitize_title() the front end applies,
                // otherwise the previewed link can 404.
                previewUrl = previewUrl.split('{{spg_' + key + '}}').join(spgSlugify(firstRowData[key]));
            }

            const trailingSlashSetting = $('input[name="trailing_slash_setting"]:checked').val();

            // Apply trailing slash logic
            if (trailingSlashSetting === 'without') {
                previewUrl = previewUrl.replace(/\/$/, ''); // Ensure it does not end with a slash
            } else {
                // Default WordPress behavior (usually adds slash for pages)
                // For simplicity in JS preview, we'll just trim and let WP handle it on actual page load
                // Or, we can simulate WP's default if we know the permalink structure
                // For now, let's just ensure it's clean for concatenation
                previewUrl = previewUrl.replace(/\/$/, ''); // Remove trailing slash for clean concatenation
            }

            const homeUrl = "<?php echo home_url('/'); ?>";
            let finalUrl = homeUrl + previewUrl.replace(/\/\/+/g, '/').replace(/^\/|\/$/g, '');

            // Re-add trailing slash if WordPress default is with slash and setting is default
            const permalinkStructure = "<?php
                $permalink_structure = get_option('permalink_structure');
                echo is_string($permalink_structure) ? esc_js($permalink_structure) : '';
            ?>";
            const wpHasTrailingSlash = permalinkStructure && permalinkStructure.slice(-1) === '/' ? 'with' : 'without';

            if (trailingSlashSetting === 'default' && wpHasTrailingSlash === 'with') {
                finalUrl = finalUrl.replace(/\/?$/, '/');
            } else if (trailingSlashSetting === 'default' && wpHasTrailingSlash === 'without') {
                finalUrl = finalUrl.replace(/\/$/, '');
            }

            $('#spg_url_preview').attr('href', finalUrl).text(finalUrl);
        }

        function populatePlaceholderDropdown(header) {
            const dropdown = $('#spg_insert_placeholder');
            dropdown.empty();
            dropdown.append('<option value=""><?php _e('Insert Placeholder', 'simplify-pages-generator'); ?></option>');
            header.forEach(h => {
                dropdown.append(new Option('{{spg_' + h + '}}', '{{spg_' + h + '}}'));
            });
        }

        $('#spg_insert_placeholder').on('change', function() {
            const placeholder = $(this).val();
            if (placeholder) {
                const input = $('#spg_url_format');
                const currentVal = input.val();
                input.val(currentVal + placeholder).trigger('change'); // Trigger change to update preview
                $(this).val('');
            }
        });

        function fetchData(page = 1, per_page = 5, is_modal = false) {
            const nonce = "<?php echo wp_create_nonce('spg_preview_nonce'); ?>";
            const preloader = is_modal ? null : $('#spg-data-preview-preload');

            if(preloader) {
                preloader.html('<p>Loading data...</p>').show();
                $('#spg-data-preview-table-wrapper').hide();
            }

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'spg_get_preview_data',
                    set_id: set_id,
                    nonce: nonce,
                    page: page,
                    per_page: per_page
                },
                success: function(response) {
                    if (response.success) {
                        if (!firstRowData) {
                            firstRowData = response.data.first_row;
                            updateUrlPreview();
                        }

                        if (headerForPlaceholder.length === 0) {
                            headerForPlaceholder = response.data.header;
                            populatePlaceholderDropdown(headerForPlaceholder);
                        }

                        const header = response.data.header; // Always use the full header
                        let headHtml = '<tr>';
                        header.forEach(h => headHtml += `<th>${spgEsc(h)}</th>`);
                        headHtml += '</tr>';

                        let bodyHtml = '';
                        response.data.data.forEach(row => {
                            bodyHtml += '<tr>';
                            header.forEach(h => bodyHtml += `<td>${spgEsc(row[h])}</td>`);
                            bodyHtml += '</tr>';
                        });

                        if (is_modal) {
                            $('#spg-modal-table-head').html(headHtml);
                            $('#spg-modal-table-body').html(bodyHtml);
                            renderPagination(response.data.total_pages, response.data.current_page);
                        } else {
                            // For the inline preview, we might still want to limit columns
                            const previewHeader = response.data.header.slice(0, 6);
                            let previewHeadHtml = '<tr>';
                            previewHeader.forEach(h => previewHeadHtml += `<th>${spgEsc(h)}</th>`);
                            previewHeadHtml += '</tr>';

                            let previewBodyHtml = '';
                            response.data.data.forEach(row => {
                                previewBodyHtml += '<tr>';
                                previewHeader.forEach(h => previewBodyHtml += `<td>${spgEsc(row[h])}</td>`);
                                previewBodyHtml += '</tr>';
                            });

                            $('#spg-data-preview-head').html(previewHeadHtml);
                            $('#spg-data-preview-body').html(previewBodyHtml);
                            if(preloader) preloader.hide();
                            $('#spg-data-preview-table-wrapper').show();

                            // Update data stats
                            const totalRows = response.data.total_items;
                            const totalCols = response.data.header.length;
                            $('#spg-data-stats').text(`Total Rows: ${totalRows}, Total Columns: ${totalCols}`);
                        }
                    } else {
                        const errorMessage = response.data || 'An unknown error occurred.';
                        if(preloader) preloader.html(`<p style="color:red;">Error: ${spgEsc(errorMessage)}</p>`);
                        $('#spg-data-stats').text(''); // Clear stats on error
                    }
                },
                error: function(jqXHR, textStatus, errorThrown) {
                    if(preloader) preloader.html(`<p style="color:red;">AJAX Error: ${spgEsc(textStatus)} - ${spgEsc(errorThrown)}</p>`);
                    $('#spg-data-stats').text(''); // Clear stats on error
                }
            });
        }

        function renderPagination(totalPages, currentPage) {
            let paginationHtml = `<span class="displaying-num">${totalPages} pages</span>`;
            if (totalPages > 1) {
                paginationHtml += '<span class="pagination-links">';
                paginationHtml += currentPage > 1 ? `<a class="prev-page button" data-page="${currentPage - 1}" href="#" style="margin-right: 5px;">‹</a>` : '<span class="tablenav-pages-navspan" aria-hidden="true">‹</span>';

                const pageRange = 2;
                let startPage = Math.max(1, currentPage - pageRange);
                let endPage = Math.min(totalPages, currentPage + pageRange);

                if (startPage > 1) {
                    paginationHtml += `<a class="page-numbers button" data-page="1" href="#" style="margin-right: 5px;">1</a>`;
                    if (startPage > 2) {
                        paginationHtml += `<span class="tablenav-pages-navspan" aria-hidden="true" style="margin-right: 5px;">...</span>`;
                    }
                }

                for (let i = startPage; i <= endPage; i++) {
                    if (i == currentPage) {
                        paginationHtml += `<span class="paging-input"><span class="current-page button disabled" style="margin-right: 5px;">${i}</span></span>`;
                    } else {
                        paginationHtml += `<a class="page-numbers button" data-page="${i}" href="#" style="margin-right: 5px;">${i}</a>`;
                    }
                }

                if (endPage < totalPages) {
                    if (endPage < totalPages - 1) {
                        paginationHtml += `<span class="tablenav-pages-navspan" aria-hidden="true" style="margin-right: 5px;">...</span>`;
                    }
                    paginationHtml += `<a class="page-numbers button" data-page="${totalPages}" href="#" style="margin-right: 5px;">${totalPages}</a>`;
                }

                paginationHtml += currentPage < totalPages ? `<a class="next-page button" data-page="${currentPage + 1}" href="#" style="margin-left: 5px;">›</a>` : '<span class="tablenav-pages-navspan" aria-hidden="true">›</span>';
                paginationHtml += '</span>';
            }
            $('#spg-pagination').html(paginationHtml);
        }

        if (set_id !== '-1') {
            fetchData();
        }

        $('#spg_url_format').on('keyup change', updateUrlPreview);
        $('input[name="trailing_slash_setting"]').on('change', updateUrlPreview);
        
        $('#spg-view-generated-urls').on('click', function() {
            $('#spg-generated-urls-modal').show();
            fetchGeneratedUrls(1, $('#spg-urls-per-page').val());
        });

        $('#spg-generated-urls-modal-close').on('click', function() {
            $('#spg-generated-urls-modal').hide();
        });

        $('#spg-urls-filter-btn').on('click', function() {
            fetchGeneratedUrls(1, $('#spg-urls-per-page').val());
        });

        $(document).on('click', '#spg-urls-pagination a', function(e) {
            e.preventDefault();
            const page = $(this).data('page');
            fetchGeneratedUrls(page, $('#spg-urls-per-page').val());
        });

        function fetchGeneratedUrls(page = 1, per_page = 10) {
            const nonce = "<?php echo wp_create_nonce('spg_preview_nonce'); ?>";
            const tableBody = $('#spg-generated-urls-table-body');
            tableBody.html('<tr><td>Loading...</td></tr>');

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'spg_get_all_generated_urls',
                    set_id: set_id,
                    nonce: nonce,
                    page: page,
                    per_page: per_page
                },
                success: function(response) {
                    if (response.success) {
                        let html = '';
                        response.data.urls.forEach(url => {
                            html += `<tr><td><a href="${spgEsc(url)}" target="_blank" rel="noopener">${spgEsc(url)}</a></td></tr>`;
                        });
                        tableBody.html(html);
                        renderUrlsPagination(response.data.total_pages, response.data.current_page, response.data.total_items);
                    } else {
                        tableBody.html(`<tr><td>Error: ${spgEsc(response.data)}</td></tr>`);
                    }
                },
                error: function() {
                    tableBody.html('<tr><td>An AJAX error occurred.</td></tr>');
                }
            });
        }

        function renderUrlsPagination(totalPages, currentPage, totalItems) {
            let paginationHtml = `<span class="displaying-num">${totalItems} items</span>`;
            if (totalPages > 1) {
                paginationHtml += '<span class="pagination-links">';
                paginationHtml += currentPage > 1 ? `<a class="prev-page button" data-page="${currentPage - 1}" href="#">‹</a>` : '<span class="tablenav-pages-navspan" aria-hidden="true">‹</span>';

                const pageRange = 2;
                let startPage = Math.max(1, currentPage - pageRange);
                let endPage = Math.min(totalPages, currentPage + pageRange);

                if (startPage > 1) {
                    paginationHtml += `<a class="page-numbers button" data-page="1" href="#">1</a>`;
                    if (startPage > 2) {
                        paginationHtml += `<span class="tablenav-pages-navspan">...</span>`;
                    }
                }

                for (let i = startPage; i <= endPage; i++) {
                    if (i == currentPage) {
                        paginationHtml += `<span class="paging-input"><span class="current-page button disabled">${i}</span></span>`;
                    } else {
                        paginationHtml += `<a class="page-numbers button" data-page="${i}" href="#">${i}</a>`;
                    }
                }

                if (endPage < totalPages) {
                    if (endPage < totalPages - 1) {
                        paginationHtml += `<span class="tablenav-pages-navspan">...</span>`;
                    }
                    paginationHtml += `<a class="page-numbers button" data-page="${totalPages}" href="#">${totalPages}</a>`;
                }

                paginationHtml += currentPage < totalPages ? `<a class="next-page button" data-page="${currentPage + 1}" href="#">›</a>` : '<span class="tablenav-pages-navspan" aria-hidden="true">›</span>';
                paginationHtml += '</span>';
            }
            $('#spg-urls-pagination').html(paginationHtml);
        }

        $('#spg-view-all-btn').on('click', function() {
            $('#spg-modal').show();
            fetchData(1, $('#spg-per-page').val(), true);
        });

        $('#spg-modal-close').on('click', function() { $('#spg-modal').hide(); });
        $('#spg-per-page').on('change', function() { fetchData(1, $(this).val(), true); });

        $(document).on('click', '#spg-pagination a', function(e) {
            e.preventDefault();
            const page = $(this).data('page');
            fetchData(page, $('#spg-per-page').val(), true);
        });

        // Media Library Uploader for CSV
        let spgMediaUploader;
        $('#spg_upload_csv_button').on('click', function(e) {
            e.preventDefault();

            // If the uploader already exists, reopen it
            if (spgMediaUploader) {
                spgMediaUploader.open();
                return;
            }

            // Extend the wp.media object
            spgMediaUploader = wp.media({
                title: '<?php _e('Select CSV File', 'simplify-pages-generator'); ?>',
                button: {
                    text: '<?php _e('Use this file', 'simplify-pages-generator'); ?>'
                },
                multiple: false, // Set to true to allow multiple files to be selected
                library: {
                    type: 'text/csv' // Filter to only show CSV files
                }
            });

            // When a file is selected, grab the URL and set it as the text field's value
            spgMediaUploader.on('select', function() {
                const attachment = spgMediaUploader.state().get('selection').first().toJSON();
                $('#spg_csv_attachment_id').val(attachment.id);
                $('#spg_csv_filename').val(attachment.filename); // Display filename
            });

            // Open the uploader dialog
            spgMediaUploader.open();
        });
    });
    </script>
</div>