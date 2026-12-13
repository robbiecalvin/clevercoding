<?php

if (!defined('ABSPATH')) {
    exit;
}

class RCLCC_Integrations
{
    private const OPTION_KEY = 'qcod_integrations';

    public static function init()
    {
        add_action('admin_post_rclcc_save_integrations', array(__CLASS__, 'handle_save'));

        if (self::is_enabled('quick_audit')) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Existing local Quick Audit event.
            add_action('quickwoo_local/audit_completed', array(__CLASS__, 'handle_audit_completed'), 10, 2);
        }
    }

    public static function render_page()
    {
        if (!rclcc_can_manage()) {
            wp_die(esc_html__('Permission denied.', 'clever-coding'));
        }

        $settings = self::get_settings();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Clever Coding Integrations', 'clever-coding'); ?></h1>
            <p><?php esc_html_e('Optional integrations only. Clever Coding remains fully standalone.', 'clever-coding'); ?></p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="rclcc_save_integrations" />
                <?php wp_nonce_field('rclcc_save_integrations', 'rclcc_integrations_nonce'); ?>
                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row"><?php esc_html_e('Quick Audit', 'clever-coding'); ?></th>
                            <td><label><input type="checkbox" name="quick_audit" value="1" <?php checked(1, (int) $settings['quick_audit']); ?> /> <?php esc_html_e('Accept audit completion signals when Quick Audit is active.', 'clever-coding'); ?></label></td>
                        </tr>
                    </tbody>
                </table>
                <?php submit_button(__('Save Integrations', 'clever-coding')); ?>
            </form>
        </div>
        <?php
    }

    public static function handle_save()
    {
        if (!rclcc_can_manage()) {
            wp_die(esc_html__('Permission denied.', 'clever-coding'));
        }

        check_admin_referer('rclcc_save_integrations', 'rclcc_integrations_nonce');

        $settings = array(
            'quick_audit' => !empty($_POST['quick_audit']) ? 1 : 0,
        );

        update_option(self::OPTION_KEY, $settings, false);
        wp_safe_redirect(admin_url('admin.php?page=rclcc-integrations'));
        exit;
    }

    public static function emit_snippet_saved($snippet_id, $scope, $snippet_type, $status)
    {
        do_action(
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Keep the legacy local integration hook.
            'quickwoo_local/code_snippet_saved',
            array(
                'snippet_id' => absint($snippet_id),
                'scope' => sanitize_key((string) $scope),
                'snippet_type' => sanitize_key((string) $snippet_type),
                'status' => sanitize_key((string) $status),
            ),
            array(
                'source' => 'clever-coding',
                'occurred_at' => current_time('mysql'),
            )
        );
    }

    public static function handle_audit_completed($payload, $context)
    {
        if (!self::is_enabled('quick_audit')) {
            return;
        }

        update_option('qcod_last_audit_event', array(
            'payload' => is_array($payload) ? $payload : array(),
            'context' => is_array($context) ? $context : array(),
            'stored_at' => current_time('mysql'),
        ), false);
    }

    private static function get_settings()
    {
        $defaults = array(
            'quick_audit' => 0,
        );

        $saved = get_option(self::OPTION_KEY, array());
        if (!is_array($saved)) {
            $saved = array();
        }

        $settings = wp_parse_args($saved, $defaults);
        return array(
            'quick_audit' => !empty($settings['quick_audit']) ? 1 : 0,
        );
    }

    private static function is_enabled($key)
    {
        $settings = self::get_settings();
        return !empty($settings[$key]);
    }
}
