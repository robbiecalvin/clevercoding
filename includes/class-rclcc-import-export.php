<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin uses dedicated snippet, mapping and history tables.

if (!defined('ABSPATH')) {
    exit;
}

class RCLCC_Import_Export
{
    public static function init()
    {
        add_action('admin_post_qc_export_snippets', array(__CLASS__, 'export'));
        add_action('admin_post_qc_import_snippets', array(__CLASS__, 'import'));
    }

    public static function export()
    {
        if (!rclcc_can_manage()) {
            wp_die(esc_html__('Permission denied.', 'clever-coding'));
        }

        check_admin_referer('rclcc_export_snippets');

        global $wpdb;

        $snippets = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id ASC', rclcc_table_snippets()), ARRAY_A);
        $maps = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id ASC', rclcc_table_map()), ARRAY_A);

        $payload = array(
            'plugin' => 'clever-coding',
            'version' => RCLCC_VERSION,
            'exported_at' => gmdate('c'),
            'snippets' => $snippets,
            'mappings' => $maps,
        );

        $filename = 'clever-coding-export-' . gmdate('Ymd-His') . '.json';

        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename=' . $filename);

        echo wp_json_encode($payload, JSON_PRETTY_PRINT);
        exit;
    }

    public static function import()
    {
        if (!rclcc_can_manage()) {
            wp_die(esc_html__('Permission denied.', 'clever-coding'));
        }

        check_admin_referer('rclcc_import_snippets');

        if (empty($_FILES['rclcc_import_file']['tmp_name'])) {
            self::redirect_with_notice('import_error');
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PHP supplies the temporary path, verified as an uploaded file below.
        $tmp_name = $_FILES['rclcc_import_file']['tmp_name'];
        if (!is_string($tmp_name) || !is_uploaded_file($tmp_name)
            || filesize($tmp_name) > min(wp_max_upload_size(), 5 * MB_IN_BYTES)) {
            self::redirect_with_notice('import_error');
        }
        $content = file_get_contents($tmp_name); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

        if ($content === false || $content === '') {
            self::redirect_with_notice('import_error');
        }

        $json = json_decode($content, true);

        if (!self::validate_payload($json)) {
            self::redirect_with_notice('import_invalid');
        }

        if (!self::insert_payload($json)) {
            self::redirect_with_notice('import_error');
        }
        rclcc_invalidate_cache();

        self::redirect_with_notice('import_success');
    }

    private static function validate_payload($payload)
    {
        if (!is_array($payload)) {
            return false;
        }

        if (!isset($payload['snippets']) || !is_array($payload['snippets'])) {
            return false;
        }

        if (!isset($payload['mappings']) || !is_array($payload['mappings'])) {
            return false;
        }

        foreach ($payload['snippets'] as $snippet) {
            if (!is_array($snippet)) {
                return false;
            }

            $required = array('scope', 'title', 'snippet_type', 'location', 'code', 'status', 'priority');
            foreach ($required as $field) {
                if (!isset($snippet[$field]) || !is_scalar($snippet[$field])) {
                    return false;
                }
            }

            if (!in_array($snippet['scope'], array('global', 'per_page'), true)) {
                return false;
            }

            if (!in_array($snippet['snippet_type'], array('html', 'css', 'js'), true)) {
                return false;
            }

            if (!in_array($snippet['location'], array('head', 'body_open', 'body_close'), true)) {
                return false;
            }
        }

        return true;
    }

    private static function insert_payload($payload)
    {
        global $wpdb;

        $table_snippets = rclcc_table_snippets();
        $table_map = rclcc_table_map();

        $id_map = array();
        if (false === $wpdb->query('START TRANSACTION')) {
            return false;
        }

        foreach ($payload['snippets'] as $snippet) {
            $conditions = isset($snippet['conditions_json']) ? $snippet['conditions_json'] : '';
            $conditions = rclcc_normalize_conditions($conditions);

            $insert_data = array(
                'scope' => sanitize_key($snippet['scope']),
                'title' => sanitize_text_field($snippet['title']),
                'snippet_type' => sanitize_key($snippet['snippet_type']),
                'location' => sanitize_key($snippet['location']),
                'code' => (string) $snippet['code'],
                'conditions_json' => wp_json_encode($conditions),
                'status' => 'disabled',
                'priority' => isset($snippet['priority']) ? (int) $snippet['priority'] : 10,
                'created_by' => get_current_user_id(),
                'created_at' => rclcc_now_mysql(),
                'updated_at' => rclcc_now_mysql(),
            );

            $saved = $wpdb->insert(
                $table_snippets,
                $insert_data,
                array('%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s')
            );

            if (false === $saved) {
                $wpdb->query('ROLLBACK');
                return false;
            }
            $new_id = (int) $wpdb->insert_id;

            if (!empty($snippet['id'])) {
                $id_map[(int) $snippet['id']] = $new_id;
            }

            RCLCC_History::log($new_id, array(), $insert_data);
        }

        foreach ($payload['mappings'] as $mapping) {
            if (!is_array($mapping) || empty($mapping['snippet_id']) || empty($mapping['object_id'])) {
                continue;
            }

            $old_snippet_id = (int) $mapping['snippet_id'];
            if (empty($id_map[$old_snippet_id]) || !get_post(absint($mapping['object_id'])) || !current_user_can('edit_post', absint($mapping['object_id']))) {
                continue;
            }

            $saved = $wpdb->insert(
                $table_map,
                array(
                    'snippet_id' => $id_map[$old_snippet_id],
                    'object_type' => !empty($mapping['object_type']) ? sanitize_key($mapping['object_type']) : 'post',
                    'object_id' => absint($mapping['object_id']),
                ),
                array('%d', '%s', '%d')
            );
            if (false === $saved) {
                $wpdb->query('ROLLBACK');
                return false;
            }
        }

        if (false === $wpdb->query('COMMIT')) {
            $wpdb->query('ROLLBACK');
            return false;
        }
        return true;
    }

    private static function redirect_with_notice($notice)
    {
        wp_safe_redirect(add_query_arg('rclcc_notice', $notice, admin_url('admin.php?page=rclcc-settings')));
        exit;
    }
}
