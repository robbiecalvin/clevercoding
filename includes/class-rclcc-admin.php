<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin uses dedicated snippet, mapping and history tables.

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Missing -- handle_actions checks capability and action nonces before calling private mutation handlers.
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- GET selectors that display forms, notices or previews have no side effects.
class RCLCC_Admin
{
    public static function init()
    {
        add_action('admin_menu', array(__CLASS__, 'register_menu'));
        add_action('admin_init', array(__CLASS__, 'handle_actions'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
    }

    public static function register_menu()
    {
        if (!rclcc_can_manage()) {
            return;
        }
        add_menu_page(
            __('Clever Coding', 'clever-coding'),
            __('Clever Coding', 'clever-coding'),
            'manage_options',
            'rclcc-global-snippets',
            array(__CLASS__, 'render_global_page'),
            'dashicons-editor-code',
            58
        );

        add_submenu_page(
            'rclcc-global-snippets',
            __('Global Snippets', 'clever-coding'),
            __('Global Snippets', 'clever-coding'),
            'manage_options',
            'rclcc-global-snippets',
            array(__CLASS__, 'render_global_page')
        );

        add_submenu_page(
            'rclcc-global-snippets',
            __('Per-Page Snippets', 'clever-coding'),
            __('Per-Page Snippets', 'clever-coding'),
            'manage_options',
            'rclcc-per-page-snippets',
            array(__CLASS__, 'render_per_page')
        );

        add_submenu_page(
            'rclcc-global-snippets',
            __('Settings', 'clever-coding'),
            __('Settings', 'clever-coding'),
            'manage_options',
            'rclcc-settings',
            array('RCLCC_Settings', 'render_page')
        );

        add_submenu_page(
            'rclcc-global-snippets',
            __('Integrations', 'clever-coding'),
            __('Integrations', 'clever-coding'),
            'manage_options',
            'rclcc-integrations',
            array('RCLCC_Integrations', 'render_page')
        );

        add_submenu_page(
            'rclcc-global-snippets',
            __('History', 'clever-coding'),
            __('History', 'clever-coding'),
            'manage_options',
            'rclcc-history',
            array(__CLASS__, 'render_history_page')
        );
    }

    public static function enqueue_assets($hook_suffix)
    {
        if (!rclcc_can_manage()) {
            return;
        }
        if (strpos($hook_suffix, 'rclcc-') === false && strpos($hook_suffix, 'post.php') === false && strpos($hook_suffix, 'post-new.php') === false) {
            return;
        }

        wp_enqueue_style('rclcc-admin', RCLCC_URL . 'assets/css/admin.css', array(), RCLCC_VERSION);
        wp_enqueue_script('rclcc-admin', RCLCC_URL . 'assets/js/admin.js', array(), RCLCC_VERSION, true);
    }

    public static function handle_actions()
    {
        if (!is_admin() || !rclcc_can_manage()) {
            return;
        }

        if (!empty($_GET['rclcc_action']) && $_GET['rclcc_action'] === 'toggle_test_mode') {
            check_admin_referer('rclcc_toggle_test_mode');
            $enabled = !rclcc_is_test_mode_enabled_for_user(get_current_user_id());
            rclcc_set_test_mode_for_user(get_current_user_id(), $enabled);
            $notice = $enabled ? 'test_mode_on' : 'test_mode_off';
            wp_safe_redirect(add_query_arg('rclcc_notice', $notice, wp_get_referer() ?: admin_url('admin.php?page=rclcc-global-snippets')));
            exit;
        }

        if (!empty($_POST['rclcc_action']) && $_POST['rclcc_action'] === 'save_snippet') {
            check_admin_referer('rclcc_save_snippet');
            self::save_snippet();
        }

        if (!empty($_GET['rclcc_action']) && in_array($_GET['rclcc_action'], array('delete_snippet', 'toggle_status'), true)) {
            check_admin_referer('rclcc_row_action');

            $id = isset($_GET['id']) ? absint($_GET['id']) : 0;
            if (!$id) {
                return;
            }

            $snippet = self::get_snippet($id);
            if (!$snippet) {
                return;
            }

            if ($_GET['rclcc_action'] === 'delete_snippet') {
                self::delete_snippet($snippet);
            } else {
                self::toggle_snippet_status($snippet);
            }
        }
    }

    public static function render_global_page()
    {
        self::render_snippets_page('global');
    }

    public static function render_per_page()
    {
        self::render_snippets_page('per_page');
    }

    public static function render_history_page()
    {
        if (!rclcc_can_manage()) {
            wp_die(esc_html__('Permission denied.', 'clever-coding'));
        }

        $rows = RCLCC_History::get_rows(200);
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Clever Coding History', 'clever-coding'); ?></h1>
            <?php self::render_notice(); ?>
            <table class="widefat striped">
                <thead>
                <tr>
                    <th><?php esc_html_e('Changed At', 'clever-coding'); ?></th>
                    <th><?php esc_html_e('Snippet', 'clever-coding'); ?></th>
                    <th><?php esc_html_e('Changed By', 'clever-coding'); ?></th>
                    <th><?php esc_html_e('Old Values', 'clever-coding'); ?></th>
                    <th><?php esc_html_e('New Values', 'clever-coding'); ?></th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($rows)) : ?>
                    <tr><td colspan="5"><?php esc_html_e('No history found.', 'clever-coding'); ?></td></tr>
                <?php else : ?>
                    <?php foreach ($rows as $row) : ?>
                        <?php $user = get_user_by('id', (int) $row['changed_by']); ?>
                        <tr>
                            <td><?php echo esc_html($row['changed_at']); ?></td>
                            <td><?php echo esc_html(!empty($row['snippet_title']) ? $row['snippet_title'] : ('#' . (int) $row['snippet_id'])); ?></td>
                            <td><?php echo esc_html($user ? $user->user_login : '#0'); ?></td>
                            <td><pre class="rclcc-history-json"><?php echo esc_html($row['old_values_json']); ?></pre></td>
                            <td><pre class="rclcc-history-json"><?php echo esc_html($row['new_values_json']); ?></pre></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    private static function render_snippets_page($scope)
    {
        if (!rclcc_can_manage()) {
            wp_die(esc_html__('Permission denied.', 'clever-coding'));
        }

        $scope = $scope === 'per_page' ? 'per_page' : 'global';
        $is_edit = !empty($_GET['rclcc_form']) && in_array($_GET['rclcc_form'], array('new', 'edit'), true);

        echo '<div class="wrap">';
        echo '<h1>' . esc_html($scope === 'global' ? __('Global Snippets', 'clever-coding') : __('Per-Page Snippets', 'clever-coding')) . '</h1>';
        self::render_notice();
        self::render_test_mode_bar();

        if ($is_edit) {
            $snippet = array();
            if ($_GET['rclcc_form'] === 'edit' && !empty($_GET['id'])) {
                $snippet = self::get_snippet(absint($_GET['id']));
                if (!$snippet) {
                    echo '<p>' . esc_html__('Snippet not found.', 'clever-coding') . '</p>';
                    echo '</div>';
                    return;
                }
            }
            self::render_form($scope, $snippet);
            echo '</div>';
            return;
        }

        $new_url = add_query_arg(
            array(
                'page' => $scope === 'global' ? 'rclcc-global-snippets' : 'rclcc-per-page-snippets',
                'rclcc_form' => 'new',
            ),
            admin_url('admin.php')
        );

        echo '<a href="' . esc_url($new_url) . '" class="page-title-action">' . esc_html__('Add New', 'clever-coding') . '</a>';

        $rows = self::get_snippets($scope);

        echo '<table class="widefat striped rclcc-snippets-table">';
        echo '<thead><tr>';
        echo '<th>' . esc_html__('ID', 'clever-coding') . '</th>';
        echo '<th>' . esc_html__('Title', 'clever-coding') . '</th>';
        echo '<th>' . esc_html__('Type', 'clever-coding') . '</th>';
        echo '<th>' . esc_html__('Location', 'clever-coding') . '</th>';
        echo '<th>' . esc_html__('Status', 'clever-coding') . '</th>';
        echo '<th>' . esc_html__('Priority', 'clever-coding') . '</th>';
        echo '<th>' . esc_html__('Updated', 'clever-coding') . '</th>';
        echo '<th>' . esc_html__('Actions', 'clever-coding') . '</th>';
        echo '</tr></thead><tbody>';

        if (empty($rows)) {
            echo '<tr><td colspan="8">' . esc_html__('No snippets found.', 'clever-coding') . '</td></tr>';
        } else {
            foreach ($rows as $row) {
                $edit_url = add_query_arg(
                    array(
                        'page' => $scope === 'global' ? 'rclcc-global-snippets' : 'rclcc-per-page-snippets',
                        'rclcc_form' => 'edit',
                        'id' => (int) $row['id'],
                    ),
                    admin_url('admin.php')
                );

                $toggle_url = wp_nonce_url(
                    add_query_arg(
                        array(
                            'page' => $scope === 'global' ? 'rclcc-global-snippets' : 'rclcc-per-page-snippets',
                            'rclcc_action' => 'toggle_status',
                            'id' => (int) $row['id'],
                        ),
                        admin_url('admin.php')
                    ),
                    'rclcc_row_action'
                );

                $delete_url = wp_nonce_url(
                    add_query_arg(
                        array(
                            'page' => $scope === 'global' ? 'rclcc-global-snippets' : 'rclcc-per-page-snippets',
                            'rclcc_action' => 'delete_snippet',
                            'id' => (int) $row['id'],
                        ),
                        admin_url('admin.php')
                    ),
                    'rclcc_row_action'
                );

                echo '<tr>';
                echo '<td>' . (int) $row['id'] . '</td>';
                echo '<td>' . esc_html($row['title']) . '</td>';
                echo '<td><code>' . esc_html($row['snippet_type']) . '</code></td>';
                echo '<td><code>' . esc_html($row['location']) . '</code></td>';
                echo '<td>' . esc_html($row['status']) . '</td>';
                echo '<td>' . (int) $row['priority'] . '</td>';
                echo '<td>' . esc_html($row['updated_at']) . '</td>';
                echo '<td>';
                echo '<a href="' . esc_url($edit_url) . '">' . esc_html__('Edit', 'clever-coding') . '</a> | ';
                echo '<a href="' . esc_url($toggle_url) . '">' . esc_html($row['status'] === 'enabled' ? __('Disable', 'clever-coding') : __('Enable', 'clever-coding')) . '</a> | ';
                echo '<a href="' . esc_url($delete_url) . '" onclick="return confirm(\'' . esc_js(__('Delete this snippet?', 'clever-coding')) . '\');">' . esc_html__('Delete', 'clever-coding') . '</a>';
                echo '</td>';
                echo '</tr>';
            }
        }

        echo '</tbody></table>';
        echo '</div>';
    }

    private static function render_form($scope, $snippet)
    {
        $settings = rclcc_get_settings();
        $snippet = wp_parse_args($snippet, array(
            'id' => 0,
            'title' => '',
            'snippet_type' => 'html',
            'location' => 'head',
            'code' => '',
            'conditions_json' => '',
            'status' => 'enabled',
            'priority' => 10,
        ));

        if (!$snippet['location']) {
            if ($snippet['snippet_type'] === 'css') {
                $snippet['location'] = $settings['default_css_location'];
            } elseif ($snippet['snippet_type'] === 'js') {
                $snippet['location'] = $settings['default_js_location'];
            }
        }

        $conditions = rclcc_normalize_conditions($snippet['conditions_json']);
        $post_types = get_post_types(array('public' => true), 'objects');
        $roles = wp_roles()->roles;

        $mapped_ids = array();
        if (!empty($snippet['id'])) {
            $mapped_ids = self::get_mapped_object_ids($snippet['id']);
        }

        $back_url = add_query_arg('page', $scope === 'global' ? 'rclcc-global-snippets' : 'rclcc-per-page-snippets', admin_url('admin.php'));
        ?>
        <form method="post" action="" class="rclcc-form">
            <?php wp_nonce_field('rclcc_save_snippet'); ?>
            <input type="hidden" name="rclcc_action" value="save_snippet" />
            <input type="hidden" name="id" value="<?php echo (int) $snippet['id']; ?>" />
            <input type="hidden" name="scope" value="<?php echo esc_attr($scope); ?>" />

            <table class="form-table" role="presentation">
                <tr>
                    <th><label for="rclcc-title"><?php esc_html_e('Title', 'clever-coding'); ?></label></th>
                    <td><input id="rclcc-title" class="regular-text" type="text" name="title" value="<?php echo esc_attr($snippet['title']); ?>" required /></td>
                </tr>
                <tr>
                    <th><label for="rclcc-snippet-type"><?php esc_html_e('Snippet Type', 'clever-coding'); ?></label></th>
                    <td>
                        <select id="rclcc-snippet-type" name="snippet_type" required>
                            <option value="html" <?php selected($snippet['snippet_type'], 'html'); ?>><?php esc_html_e('HTML', 'clever-coding'); ?></option>
                            <option value="css" <?php selected($snippet['snippet_type'], 'css'); ?>><?php esc_html_e('CSS', 'clever-coding'); ?></option>
                            <option value="js" <?php selected($snippet['snippet_type'], 'js'); ?>><?php esc_html_e('JS', 'clever-coding'); ?></option>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th><label for="rclcc-location"><?php esc_html_e('Location', 'clever-coding'); ?></label></th>
                    <td>
                        <select id="rclcc-location" name="location" required>
                            <option value="head" <?php selected($snippet['location'], 'head'); ?>><?php esc_html_e('Head', 'clever-coding'); ?></option>
                            <option value="body_open" <?php selected($snippet['location'], 'body_open'); ?>><?php esc_html_e('Body Open', 'clever-coding'); ?></option>
                            <option value="body_close" <?php selected($snippet['location'], 'body_close'); ?>><?php esc_html_e('Body Close', 'clever-coding'); ?></option>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th><label for="rclcc-status"><?php esc_html_e('Status', 'clever-coding'); ?></label></th>
                    <td>
                        <select id="rclcc-status" name="status">
                            <option value="enabled" <?php selected($snippet['status'], 'enabled'); ?>><?php esc_html_e('Enabled', 'clever-coding'); ?></option>
                            <option value="disabled" <?php selected($snippet['status'], 'disabled'); ?>><?php esc_html_e('Disabled', 'clever-coding'); ?></option>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th><label for="rclcc-priority"><?php esc_html_e('Priority', 'clever-coding'); ?></label></th>
                    <td><input id="rclcc-priority" type="number" name="priority" value="<?php echo (int) $snippet['priority']; ?>" min="-100" max="9999" /></td>
                </tr>
                <tr>
                    <th><label for="rclcc-code"><?php esc_html_e('Code', 'clever-coding'); ?></label></th>
                    <td>
                        <textarea id="rclcc-code" class="large-text code rclcc-code-editor" name="code" rows="14" required><?php echo esc_textarea($snippet['code']); ?></textarea>
                        <p><strong><?php esc_html_e('Character count:', 'clever-coding'); ?></strong> <span id="rclcc-char-count">0</span></p>
                        <p id="rclcc-large-warning" class="rclcc-warning" style="display:none;"><?php esc_html_e('Warning: this snippet is very large and may impact performance.', 'clever-coding'); ?></p>
                    </td>
                </tr>
            </table>

            <h2><?php esc_html_e('Targeting Conditions', 'clever-coding'); ?></h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th><?php esc_html_e('Include Post Types', 'clever-coding'); ?></th>
                    <td>
                        <?php foreach ($post_types as $pt) : ?>
                            <label class="rclcc-inline"><input type="checkbox" name="include_post_types[]" value="<?php echo esc_attr($pt->name); ?>" <?php checked(in_array($pt->name, $conditions['include_post_types'], true)); ?> /> <?php echo esc_html($pt->label); ?></label>
                        <?php endforeach; ?>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e('Exclude Post Types', 'clever-coding'); ?></th>
                    <td>
                        <?php foreach ($post_types as $pt) : ?>
                            <label class="rclcc-inline"><input type="checkbox" name="exclude_post_types[]" value="<?php echo esc_attr($pt->name); ?>" <?php checked(in_array($pt->name, $conditions['exclude_post_types'], true)); ?> /> <?php echo esc_html($pt->label); ?></label>
                        <?php endforeach; ?>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e('Include IDs', 'clever-coding'); ?></th>
                    <td><input class="regular-text" type="text" name="include_ids" value="<?php echo esc_attr(implode(',', $conditions['include_ids'])); ?>" /><p class="description"><?php esc_html_e('Comma-separated post IDs.', 'clever-coding'); ?></p></td>
                </tr>
                <tr>
                    <th><?php esc_html_e('Exclude IDs', 'clever-coding'); ?></th>
                    <td><input class="regular-text" type="text" name="exclude_ids" value="<?php echo esc_attr(implode(',', $conditions['exclude_ids'])); ?>" /><p class="description"><?php esc_html_e('Comma-separated post IDs.', 'clever-coding'); ?></p></td>
                </tr>
                <tr>
                    <th><?php esc_html_e('Path Exact', 'clever-coding'); ?></th>
                    <td><textarea name="path_exact" rows="3" class="large-text"><?php echo esc_textarea(implode("\n", $conditions['path_exact'])); ?></textarea><p class="description"><?php esc_html_e('One path per line, e.g. /pricing', 'clever-coding'); ?></p></td>
                </tr>
                <tr>
                    <th><?php esc_html_e('Path Contains', 'clever-coding'); ?></th>
                    <td><textarea name="path_contains" rows="3" class="large-text"><?php echo esc_textarea(implode("\n", $conditions['path_contains'])); ?></textarea><p class="description"><?php esc_html_e('One substring per line, e.g. /blog/', 'clever-coding'); ?></p></td>
                </tr>
                <tr>
                    <th><?php esc_html_e('Login State', 'clever-coding'); ?></th>
                    <td>
                        <label class="rclcc-inline"><input type="checkbox" name="logged_in_only" value="1" <?php checked(1, $conditions['logged_in_only']); ?> /> <?php esc_html_e('Logged-in only', 'clever-coding'); ?></label>
                        <label class="rclcc-inline"><input type="checkbox" name="logged_out_only" value="1" <?php checked(1, $conditions['logged_out_only']); ?> /> <?php esc_html_e('Logged-out only', 'clever-coding'); ?></label>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e('Roles', 'clever-coding'); ?></th>
                    <td>
                        <?php foreach ($roles as $role_key => $role_data) : ?>
                            <label class="rclcc-inline"><input type="checkbox" name="roles[]" value="<?php echo esc_attr($role_key); ?>" <?php checked(in_array($role_key, $conditions['roles'], true)); ?> /> <?php echo esc_html($role_data['name']); ?></label>
                        <?php endforeach; ?>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e('Devices', 'clever-coding'); ?></th>
                    <td>
                        <label class="rclcc-inline"><input type="checkbox" name="devices[]" value="desktop" <?php checked(in_array('desktop', $conditions['devices'], true)); ?> /> <?php esc_html_e('Desktop', 'clever-coding'); ?></label>
                        <label class="rclcc-inline"><input type="checkbox" name="devices[]" value="mobile" <?php checked(in_array('mobile', $conditions['devices'], true)); ?> /> <?php esc_html_e('Mobile', 'clever-coding'); ?></label>
                        <label class="rclcc-inline"><input type="checkbox" name="devices[]" value="tablet" <?php checked(in_array('tablet', $conditions['devices'], true)); ?> /> <?php esc_html_e('Tablet', 'clever-coding'); ?></label>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e('Schedule Start', 'clever-coding'); ?></th>
                    <td><input type="datetime-local" name="schedule_start" value="<?php echo esc_attr(self::for_datetime_local($conditions['schedule_start'])); ?>" /></td>
                </tr>
                <tr>
                    <th><?php esc_html_e('Schedule End', 'clever-coding'); ?></th>
                    <td><input type="datetime-local" name="schedule_end" value="<?php echo esc_attr(self::for_datetime_local($conditions['schedule_end'])); ?>" /></td>
                </tr>
                <tr>
                    <th><?php esc_html_e('Special Flags', 'clever-coding'); ?></th>
                    <td>
                        <label class="rclcc-inline"><input type="checkbox" name="preview_admin_only" value="1" <?php checked(1, $conditions['preview_admin_only']); ?> /> <?php esc_html_e('Preview mode (admins only)', 'clever-coding'); ?></label>
                        <label class="rclcc-inline"><input type="checkbox" name="marketing_script" value="1" <?php checked(1, $conditions['marketing_script']); ?> /> <?php esc_html_e('Marketing script', 'clever-coding'); ?></label>
                        <label class="rclcc-inline"><input type="checkbox" name="test_mode" value="1" <?php checked(1, $conditions['test_mode']); ?> /> <?php esc_html_e('Test mode (current admin session)', 'clever-coding'); ?></label>
                    </td>
                </tr>
            </table>

            <?php if ($scope === 'per_page') : ?>
                <h2><?php esc_html_e('Per-Page Mapping', 'clever-coding'); ?></h2>
                <table class="form-table" role="presentation">
                    <tr>
                        <th><?php esc_html_e('Mapped Post IDs', 'clever-coding'); ?></th>
                        <td>
                            <input type="text" name="mapped_ids" class="regular-text" value="<?php echo esc_attr(implode(',', $mapped_ids)); ?>" />
                            <p class="description"><?php esc_html_e('Comma-separated post IDs to attach this snippet.', 'clever-coding'); ?></p>
                        </td>
                    </tr>
                </table>
            <?php endif; ?>

            <p class="submit">
                <button type="submit" class="button button-primary"><?php esc_html_e('Save Snippet', 'clever-coding'); ?></button>
                <a href="<?php echo esc_url($back_url); ?>" class="button"><?php esc_html_e('Cancel', 'clever-coding'); ?></a>
            </p>
        </form>
        <?php
    }

    private static function save_snippet()
    {
        global $wpdb;

        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $scope = isset($_POST['scope']) && $_POST['scope'] === 'per_page' ? 'per_page' : 'global';
        $settings = rclcc_get_settings();

        $snippet_type = isset($_POST['snippet_type']) ? sanitize_key(wp_unslash($_POST['snippet_type'])) : 'html';
        if (!in_array($snippet_type, array('html', 'css', 'js'), true)) {
            $snippet_type = 'html';
        }

        $location = isset($_POST['location']) ? sanitize_key(wp_unslash($_POST['location'])) : '';
        if (!in_array($location, array('head', 'body_open', 'body_close'), true)) {
            if ($snippet_type === 'css') {
                $location = $settings['default_css_location'];
            } elseif ($snippet_type === 'js') {
                $location = $settings['default_js_location'];
            } else {
                $location = 'head';
            }
        }

        $conditions = array(
            'include_post_types' => isset($_POST['include_post_types']) ? array_map('sanitize_key', (array) wp_unslash($_POST['include_post_types'])) : array(),
            'exclude_post_types' => isset($_POST['exclude_post_types']) ? array_map('sanitize_key', (array) wp_unslash($_POST['exclude_post_types'])) : array(),
            'include_ids' => self::csv_to_ints(isset($_POST['include_ids']) ? sanitize_textarea_field(wp_unslash($_POST['include_ids'])) : ''),
            'exclude_ids' => self::csv_to_ints(isset($_POST['exclude_ids']) ? sanitize_textarea_field(wp_unslash($_POST['exclude_ids'])) : ''),
            'path_exact' => self::lines_to_array(isset($_POST['path_exact']) ? sanitize_textarea_field(wp_unslash($_POST['path_exact'])) : ''),
            'path_contains' => self::lines_to_array(isset($_POST['path_contains']) ? sanitize_textarea_field(wp_unslash($_POST['path_contains'])) : ''),
            'logged_in_only' => empty($_POST['logged_in_only']) ? 0 : 1,
            'logged_out_only' => empty($_POST['logged_out_only']) ? 0 : 1,
            'roles' => isset($_POST['roles']) ? array_map('sanitize_key', (array) wp_unslash($_POST['roles'])) : array(),
            'devices' => isset($_POST['devices']) ? array_map('sanitize_key', (array) wp_unslash($_POST['devices'])) : array(),
            'schedule_start' => isset($_POST['schedule_start']) ? sanitize_text_field(wp_unslash($_POST['schedule_start'])) : '',
            'schedule_end' => isset($_POST['schedule_end']) ? sanitize_text_field(wp_unslash($_POST['schedule_end'])) : '',
            'preview_admin_only' => empty($_POST['preview_admin_only']) ? 0 : 1,
            'marketing_script' => empty($_POST['marketing_script']) ? 0 : 1,
            'test_mode' => empty($_POST['test_mode']) ? 0 : 1,
        );

        $conditions = rclcc_normalize_conditions($conditions);

        $data = array(
            'scope' => $scope,
            'title' => isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '',
            'snippet_type' => $snippet_type,
            'location' => $location,
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The capability and nonce guard authorizes saving literal snippet source.
            'code' => isset($_POST['code']) && is_string($_POST['code']) ? wp_unslash($_POST['code']) : '',
            'conditions_json' => wp_json_encode($conditions),
            'status' => isset($_POST['status']) && sanitize_key(wp_unslash($_POST['status'])) === 'disabled' ? 'disabled' : 'enabled',
            'priority' => isset($_POST['priority']) ? (int) $_POST['priority'] : 10,
            'updated_at' => rclcc_now_mysql(),
        );

        $table = rclcc_table_snippets();
        $old = array();

        if ($id) {
            $old = self::get_snippet($id);
            if (!$old) {
                wp_die(esc_html__('Snippet not found.', 'clever-coding'));
            }

            $saved = $wpdb->update(
                $table,
                $data,
                array('id' => $id),
                array('%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s'),
                array('%d')
            );

            if (false === $saved) {
                wp_die(esc_html__('Could not save the snippet.', 'clever-coding'));
            }
            RCLCC_History::log($id, $old, $data);
        } else {
            $data['created_by'] = get_current_user_id();
            $data['created_at'] = rclcc_now_mysql();

            $saved = $wpdb->insert(
                $table,
                $data,
                array('%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s')
            );

            if (false === $saved) {
                wp_die(esc_html__('Could not create the snippet.', 'clever-coding'));
            }
            $id = (int) $wpdb->insert_id;
            RCLCC_History::log($id, array(), $data);
        }

        if ($scope === 'per_page') {
            self::save_mappings($id, isset($_POST['mapped_ids']) ? sanitize_textarea_field(wp_unslash($_POST['mapped_ids'])) : '');
        }

        rclcc_invalidate_cache();
        if (class_exists('RCLCC_Integrations')) {
            RCLCC_Integrations::emit_snippet_saved($id, $scope, $data['snippet_type'], $data['status']);
        }

        $page = $scope === 'per_page' ? 'rclcc-per-page-snippets' : 'rclcc-global-snippets';
        wp_safe_redirect(add_query_arg('rclcc_notice', 'snippet_saved', admin_url('admin.php?page=' . $page)));
        exit;
    }

    private static function save_mappings($snippet_id, $mapped_ids_csv)
    {
        global $wpdb;

        $snippet_id = absint($snippet_id);
        if (!$snippet_id) {
            return;
        }

        $ids = self::csv_to_ints($mapped_ids_csv);
        $wpdb->delete(rclcc_table_map(), array('snippet_id' => $snippet_id), array('%d'));

        foreach ($ids as $object_id) {
            if (!current_user_can('edit_post', $object_id)) {
                continue;
            }
            $wpdb->insert(
                rclcc_table_map(),
                array(
                    'snippet_id' => $snippet_id,
                    'object_type' => 'post',
                    'object_id' => $object_id,
                ),
                array('%d', '%s', '%d')
            );
        }
    }

    private static function toggle_snippet_status($snippet)
    {
        global $wpdb;

        $new_status = $snippet['status'] === 'enabled' ? 'disabled' : 'enabled';
        $wpdb->update(
            rclcc_table_snippets(),
            array(
                'status' => $new_status,
                'updated_at' => rclcc_now_mysql(),
            ),
            array('id' => (int) $snippet['id']),
            array('%s', '%s'),
            array('%d')
        );

        RCLCC_History::log($snippet['id'], $snippet, array('status' => $new_status));
        rclcc_invalidate_cache();

        $page = $snippet['scope'] === 'per_page' ? 'rclcc-per-page-snippets' : 'rclcc-global-snippets';
        wp_safe_redirect(add_query_arg('rclcc_notice', 'snippet_toggled', admin_url('admin.php?page=' . $page)));
        exit;
    }

    private static function delete_snippet($snippet)
    {
        global $wpdb;

        $snippet_id = (int) $snippet['id'];
        $wpdb->delete(rclcc_table_map(), array('snippet_id' => $snippet_id), array('%d'));
        $wpdb->delete(rclcc_table_snippets(), array('id' => $snippet_id), array('%d'));

        RCLCC_History::log($snippet_id, $snippet, array('deleted' => 1));
        rclcc_invalidate_cache();

        $page = $snippet['scope'] === 'per_page' ? 'rclcc-per-page-snippets' : 'rclcc-global-snippets';
        wp_safe_redirect(add_query_arg('rclcc_notice', 'snippet_deleted', admin_url('admin.php?page=' . $page)));
        exit;
    }

    private static function get_snippets($scope)
    {
        global $wpdb;

        $scope = $scope === 'per_page' ? 'per_page' : 'global';

        return $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE scope = %s ORDER BY priority ASC, id DESC', rclcc_table_snippets(),
                $scope
            ),
            ARRAY_A
        );
    }

    private static function get_snippet($id)
    {
        global $wpdb;

        return $wpdb->get_row(
            $wpdb->prepare('SELECT * FROM %i WHERE id = %d LIMIT 1', rclcc_table_snippets(), absint($id)),
            ARRAY_A
        );
    }

    public static function get_mapped_object_ids($snippet_id)
    {
        global $wpdb;

        return array_map('absint', $wpdb->get_col(
            $wpdb->prepare('SELECT object_id FROM %i WHERE snippet_id = %d AND object_type = %s', rclcc_table_map(), absint($snippet_id), 'post')
        ));
    }

    public static function get_per_page_snippets_for_post($post_id)
    {
        global $wpdb;

        $post_id = absint($post_id);
        if (!$post_id) {
            return array();
        }

        return $wpdb->get_results(
            $wpdb->prepare(
                'SELECT s.* FROM %i s
                INNER JOIN %i m ON m.snippet_id = s.id
                WHERE m.object_type = %s AND m.object_id = %d AND s.scope = %s
                ORDER BY s.priority ASC, s.id ASC', rclcc_table_snippets(), rclcc_table_map(),
                'post',
                $post_id,
                'per_page'
            ),
            ARRAY_A
        );
    }

    public static function attach_snippet_to_post($snippet_id, $post_id)
    {
        global $wpdb;

        $snippet_id = absint($snippet_id);
        $post_id = absint($post_id);

        $snippet = self::get_snippet($snippet_id);
        if (!$snippet || 'per_page' !== $snippet['scope'] || !$post_id || !current_user_can('edit_post', $post_id)) {
            return;
        }

        $wpdb->query(
            $wpdb->prepare(
                'INSERT IGNORE INTO %i (snippet_id, object_type, object_id) VALUES (%d, %s, %d)', rclcc_table_map(),
                $snippet_id,
                'post',
                $post_id
            )
        );

        rclcc_invalidate_cache();
    }

    public static function remove_post_mappings($post_id)
    {
        global $wpdb;

        $post_id = absint($post_id);
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            return;
        }

        $wpdb->delete(rclcc_table_map(), array('object_type' => 'post', 'object_id' => $post_id), array('%s', '%d'));
        rclcc_invalidate_cache();
    }

    private static function csv_to_ints($raw)
    {
        if (!is_string($raw) || trim($raw) === '') {
            return array();
        }

        $parts = array_map('trim', explode(',', $raw));
        $ints = array();
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            $value = absint($part);
            if ($value) {
                $ints[] = $value;
            }
        }

        return array_values(array_unique($ints));
    }

    private static function lines_to_array($raw)
    {
        if (!is_string($raw) || trim($raw) === '') {
            return array();
        }

        $lines = preg_split('/\r\n|\r|\n/', $raw);
        $lines = array_map('trim', $lines);
        $lines = array_filter($lines, static function ($line) {
            return $line !== '';
        });

        return array_values($lines);
    }

    private static function render_notice()
    {
        if (empty($_GET['rclcc_notice'])) {
            return;
        }

        $key = sanitize_key(wp_unslash($_GET['rclcc_notice']));
        $messages = array(
            'snippet_saved' => __('Snippet saved.', 'clever-coding'),
            'snippet_deleted' => __('Snippet deleted.', 'clever-coding'),
            'snippet_toggled' => __('Snippet status updated.', 'clever-coding'),
            'settings_saved' => __('Settings saved.', 'clever-coding'),
            'import_success' => __('Import completed successfully.', 'clever-coding'),
            'import_error' => __('Import failed. Unable to read file.', 'clever-coding'),
            'import_invalid' => __('Import failed. Invalid JSON schema.', 'clever-coding'),
            'test_mode_on' => __('Test mode enabled for your current admin session.', 'clever-coding'),
            'test_mode_off' => __('Test mode disabled for your session.', 'clever-coding'),
        );

        if (!isset($messages[$key])) {
            return;
        }

        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($messages[$key]) . '</p></div>';
    }

    private static function render_test_mode_bar()
    {
        $enabled = rclcc_is_test_mode_enabled_for_user(get_current_user_id());
        $label = $enabled ? __('Disable Test Mode Session', 'clever-coding') : __('Enable Test Mode Session', 'clever-coding');
        $url = wp_nonce_url(
            add_query_arg(
                array(
                    'rclcc_action' => 'toggle_test_mode',
                )
            ),
            'rclcc_toggle_test_mode'
        );

        echo '<p><strong>' . esc_html__('Session Test Mode:', 'clever-coding') . '</strong> ' . esc_html($enabled ? __('Enabled', 'clever-coding') : __('Disabled', 'clever-coding')) . ' &nbsp; <a class="button button-secondary" href="' . esc_url($url) . '">' . esc_html($label) . '</a></p>';
    }

    private static function for_datetime_local($value)
    {
        if (empty($value)) {
            return '';
        }

        $ts = strtotime($value);
        if ($ts === false) {
            return '';
        }

        return gmdate('Y-m-d\TH:i', $ts);
    }
}
