<?php
use SimplifyPagesGenerator\Includes\Simplify_Pages_Generator_Data_Handler;
?>
<div class="wrap">
    <h1 class="wp-heading-inline"><?php echo esc_html(get_admin_page_title()); ?></h1>
    <a href="<?php echo admin_url('admin.php?page=spg-add-new'); ?>" class="page-title-action"><?php _e('Add New', 'simplify-pages-generator'); ?></a>

    <?php if (isset($_GET['deleted']) && $_GET['deleted']) : ?>
        <div id="message" class="updated notice is-dismissible">
            <p><strong><?php _e('Set deleted successfully.', 'simplify-pages-generator'); ?></strong></p>
        </div>
    <?php endif; ?>

    <hr class="wp-header-end">

    <?php
    // Helper function to build URL, mirroring the logic from the public class
    if (!function_exists('spg_admin_build_url_from_format')) {
        function spg_admin_build_url_from_format($format, $row, $set) {
            $url = ltrim($format, '/');
            preg_match_all('~\{\{spg_([^}]+)\}\}~', $url, $matches);
            if (!empty($matches[1])) {
                foreach ($matches[1] as $placeholder) {
                    if (isset($row[$placeholder])) {
                        $replacement_value = sanitize_title(trim($row[$placeholder]));
                        $url = str_replace('{{spg_' . $placeholder . '}}', $replacement_value, $url);
                    }
                }
            }
            $trailing_slash_setting = isset($set['trailing_slash_setting']) ? $set['trailing_slash_setting'] : 'default';
            switch ($trailing_slash_setting) {
                case 'without':
                    $url = untrailingslashit($url);
                    break;
                case 'default':
                default:
                    $url = user_trailingslashit($url);
                    break;
            }
            return trim($url, '/');
        }
    }
    ?>

    <table class="wp-list-table widefat fixed striped">
        <thead>
            <tr>
                <th scope="col"><?php _e('Project Name', 'simplify-pages-generator'); ?></th>
                <th scope="col"><?php _e('Total Pages', 'simplify-pages-generator'); ?></th>
                <th scope="col"><?php _e('Source Type', 'simplify-pages-generator'); ?></th>
                <th scope="col"><?php _e('Date', 'simplify-pages-generator'); ?></th>
                <th scope="col"><?php _e('URL Format', 'simplify-pages-generator'); ?></th>
                <th scope="col"><?php _e('Example Permalink', 'simplify-pages-generator'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php
            $settings = get_option('spg_settings', array());
            if (!empty($settings)) :
                $data_handler = new Simplify_Pages_Generator_Data_Handler();
                foreach ($settings as $id => $set) :
                    $edit_url = admin_url('admin.php?page=spg-add-new&action=edit&id=' . $id);
                    $delete_url = admin_url('admin-post.php?action=spg_delete_set&id=' . $id . '&_wpnonce=' . wp_create_nonce('spg_delete_set_' . $id));
                    
                    // Fetch first row of data to generate an example permalink
                    $example_permalink = '';
                    $data = $data_handler->get_source_data_for_set($set, $id);
                    if (!empty($data)) {
                        $first_row = $data[0];
                        $slug = spg_admin_build_url_from_format($set['url_format'], $first_row, $set);
                        $example_permalink = home_url('/' . $slug);
                    }
            ?>
                    <tr>
                        <td class="title column-title has-row-actions column-primary">
                            <strong><a class="row-title" href="<?php echo esc_url($edit_url); ?>"><?php echo esc_html($set['set_name']); ?></a></strong>
                            <div class="row-actions">
                                <span class="edit"><a href="<?php echo esc_url($edit_url); ?>"><?php _e('Edit', 'simplify-pages-generator'); ?></a> | </span>
                                <span class="trash"><a href="<?php echo esc_url($delete_url); ?>" onclick="return confirm('Are you sure you want to delete this set?');" class="submitdelete"><?php _e('Delete', 'simplify-pages-generator'); ?></a></span>
                            </div>
                        </td>
                        <td><?php echo isset($set['total_rows']) ? esc_html($set['total_rows']) : 'N/A'; ?></td>
                        <td><?php echo isset($set['source_type']) ? esc_html(ucfirst($set['source_type'])) : 'N/A'; ?></td>
                        <td><?php echo isset($set['last_updated']) ? esc_html(date_i18n(get_option('date_format'), strtotime($set['last_updated']))) : 'N/A'; ?></td>
                        <td><code><?php echo esc_html($set['url_format']); ?></code></td>
                        <td>
                            <?php if ($example_permalink) : ?>
                                <a href="<?php echo esc_url($example_permalink); ?>" target="_blank">
                                    <?php echo esc_html(urldecode($example_permalink)); ?>
                                </a>
                            <?php else: ?>
                                <em><?php _e('N/A', 'simplify-pages-generator'); ?></em>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else : ?>
                <tr>
                    <td colspan="6"><?php _e('No virtual page sets found. Get started by adding a new one!', 'simplify-pages-generator'); ?></td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>
