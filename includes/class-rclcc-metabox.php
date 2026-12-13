<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin uses dedicated snippet, mapping and history tables.

if (!defined('ABSPATH')) {
    exit;
}

class RCLCC_Metabox
{
    public static function init()
    {
        add_action('add_meta_boxes', array(__CLASS__, 'register_metabox'));
        add_action('save_post', array(__CLASS__, 'save_metabox'), 10, 2);
    }

    public static function register_metabox()
    {
        if (!rclcc_can_manage()) {
            return;
        }

        $post_types = get_post_types(array('public' => true), 'names');
        foreach ($post_types as $post_type) {
            add_meta_box(
                'rclcc-metabox',
                __('Clever Coding', 'clever-coding'),
                array(__CLASS__, 'render_metabox'),
                $post_type,
                'side',
                'default'
            );
        }
    }

    public static function render_metabox($post)
    {
        wp_nonce_field('rclcc_metabox_save', 'rclcc_metabox_nonce');
        $snippets = self::get_all_per_page_snippets();
        $attached = self::get_attached_ids($post->ID);
        $page_test_mode_enabled = rclcc_is_page_test_mode_enabled_for_user($post->ID, get_current_user_id());
        ?>
        <p><strong><?php esc_html_e('Attach Existing Per-Page Snippets', 'clever-coding'); ?></strong></p>
        <div class="rclcc-metabox-list">
            <?php if (empty($snippets)) : ?>
                <p><?php esc_html_e('No per-page snippets found.', 'clever-coding'); ?></p>
            <?php else : ?>
                <?php foreach ($snippets as $snippet) : ?>
                    <label class="rclcc-metabox-item">
                        <input type="checkbox" name="rclcc_attached_snippets[]" value="<?php echo (int) $snippet['id']; ?>" <?php checked(in_array((int) $snippet['id'], $attached, true)); ?> />
                        <?php echo esc_html($snippet['title']); ?>
                    </label>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <hr />
        <p><strong><?php esc_html_e('Quick Create Snippet', 'clever-coding'); ?></strong></p>
        <p><input type="text" class="widefat" name="rclcc_quick_title" placeholder="<?php esc_attr_e('Snippet title', 'clever-coding'); ?>" /></p>
        <p>
            <select name="rclcc_quick_type" class="widefat">
                <option value="html"><?php esc_html_e('HTML', 'clever-coding'); ?></option>
                <option value="css"><?php esc_html_e('CSS', 'clever-coding'); ?></option>
                <option value="js"><?php esc_html_e('JS', 'clever-coding'); ?></option>
            </select>
        </p>
        <p>
            <select name="rclcc_quick_location" class="widefat">
                <option value="head"><?php esc_html_e('Head', 'clever-coding'); ?></option>
                <option value="body_open"><?php esc_html_e('Body Open', 'clever-coding'); ?></option>
                <option value="body_close"><?php esc_html_e('Body Close', 'clever-coding'); ?></option>
            </select>
        </p>
        <p><textarea class="widefat" rows="6" name="rclcc_quick_code" placeholder="<?php esc_attr_e('Code snippet', 'clever-coding'); ?>"></textarea></p>
        <p>
            <label>
                <input type="checkbox" name="rclcc_page_test_mode" value="1" <?php checked($page_test_mode_enabled); ?> />
                <?php esc_html_e('Enable test mode for this page (current admin session)', 'clever-coding'); ?>
            </label>
        </p>
        <?php
    }

    public static function save_metabox($post_id, $post)
    {
        if (!rclcc_can_manage() || !current_user_can('edit_post', $post_id) || wp_is_post_revision($post_id)) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (!isset($_POST['rclcc_metabox_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rclcc_metabox_nonce'])), 'rclcc_metabox_save')) {
            return;
        }

        if (!in_array($post->post_status, array('publish', 'draft', 'pending', 'future', 'private'), true)) {
            return;
        }

        RCLCC_Admin::remove_post_mappings($post_id);

        $attached_ids = array();
        if (!empty($_POST['rclcc_attached_snippets']) && is_array($_POST['rclcc_attached_snippets'])) {
            $attached_ids = array_map('absint', wp_unslash($_POST['rclcc_attached_snippets']));
            $attached_ids = array_values(array_unique(array_filter($attached_ids)));
        }

        foreach ($attached_ids as $snippet_id) {
            RCLCC_Admin::attach_snippet_to_post($snippet_id, $post_id);
        }

        $quick_title = isset($_POST['rclcc_quick_title']) ? sanitize_text_field(wp_unslash($_POST['rclcc_quick_title'])) : '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Capability and nonce checks authorize saving literal snippet source.
        $quick_code = isset($_POST['rclcc_quick_code']) && is_string($_POST['rclcc_quick_code']) ? wp_unslash($_POST['rclcc_quick_code']) : '';

        if ($quick_title !== '' && trim($quick_code) !== '') {
            $new_id = self::create_quick_snippet(
                $quick_title,
                isset($_POST['rclcc_quick_type']) ? sanitize_key(wp_unslash($_POST['rclcc_quick_type'])) : 'html',
                isset($_POST['rclcc_quick_location']) ? sanitize_key(wp_unslash($_POST['rclcc_quick_location'])) : 'head',
                $quick_code
            );

            if ($new_id) {
                RCLCC_Admin::attach_snippet_to_post($new_id, $post_id);
            }
        }

        $user_id = get_current_user_id();
        if (!empty($_POST['rclcc_page_test_mode'])) {
            rclcc_set_page_test_mode_for_user($post_id, $user_id, true);
        } else {
            rclcc_set_page_test_mode_for_user($post_id, $user_id, false);
        }
    }

    private static function get_all_per_page_snippets()
    {
        global $wpdb;

        return $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, title FROM %i WHERE scope = %s ORDER BY priority ASC, title ASC', rclcc_table_snippets(),
                'per_page'
            ),
            ARRAY_A
        );
    }

    private static function get_attached_ids($post_id)
    {
        global $wpdb;

        return array_map('absint', $wpdb->get_col(
            $wpdb->prepare(
                'SELECT snippet_id FROM %i WHERE object_type = %s AND object_id = %d', rclcc_table_map(),
                'post',
                absint($post_id)
            )
        ));
    }

    private static function create_quick_snippet($title, $type, $location, $code)
    {
        global $wpdb;

        if (!in_array($type, array('html', 'css', 'js'), true)) {
            $type = 'html';
        }

        if (!in_array($location, array('head', 'body_open', 'body_close'), true)) {
            $location = 'head';
        }

        $data = array(
            'scope' => 'per_page',
            'title' => $title,
            'snippet_type' => $type,
            'location' => $location,
            'code' => $code,
            'conditions_json' => wp_json_encode(rclcc_normalize_conditions(array())),
            'status' => 'enabled',
            'priority' => 10,
            'created_by' => get_current_user_id(),
            'created_at' => rclcc_now_mysql(),
            'updated_at' => rclcc_now_mysql(),
        );

        $wpdb->insert(
            rclcc_table_snippets(),
            $data,
            array('%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s')
        );

        $new_id = (int) $wpdb->insert_id;

        if ($new_id) {
            RCLCC_History::log($new_id, array(), $data);
            rclcc_invalidate_cache();
        }

        return $new_id;
    }
}
