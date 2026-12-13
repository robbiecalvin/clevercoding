<?php
/**
 * Plugin Name: Clever Coding
 * Description: Admin-controlled HTML/CSS/JS injection with global and per-page targeting.
 * Version: 1.0.0
 * Author: Robbie Calvin
 * Author URI: https://robbiecalvin.com
 * License: GPL-2.0-or-later
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain: clever-coding
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define('RCLCC_VERSION', '1.0.0');
define('RCLCC_FILE', __FILE__);
define('RCLCC_DIR', plugin_dir_path(__FILE__));
define('RCLCC_URL', plugin_dir_url(__FILE__));

require_once RCLCC_DIR . 'includes/helpers.php';
require_once RCLCC_DIR . 'includes/class-rclcc-activator.php';
require_once RCLCC_DIR . 'includes/class-rclcc-history.php';
require_once RCLCC_DIR . 'includes/class-rclcc-conditions.php';
require_once RCLCC_DIR . 'includes/class-rclcc-import-export.php';
require_once RCLCC_DIR . 'includes/class-rclcc-settings.php';
require_once RCLCC_DIR . 'includes/class-rclcc-admin.php';
require_once RCLCC_DIR . 'includes/class-rclcc-integrations.php';
require_once RCLCC_DIR . 'includes/class-rclcc-metabox.php';
require_once RCLCC_DIR . 'includes/class-rclcc-injector.php';

register_activation_hook(RCLCC_FILE, array('RCLCC_Activator', 'activate'));

add_action('plugins_loaded', function () {
    // Avoid rendering or modifying the shared records twice during an upgrade.
    if (defined('QUICK_CODE_FILE')) {
        return;
    }
    RCLCC_Settings::init();
    RCLCC_Import_Export::init();
    RCLCC_Integrations::init();
    RCLCC_Admin::init();
    RCLCC_Metabox::init();
    RCLCC_Injector::init();
});
