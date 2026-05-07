<?php
/**
 * Plugin Name: Elegant Event RSVP
 * Description: Gestión profesional de confirmaciones para eventos con compatibilidad para Divi, múltiples eventos, enlaces generales o únicos, PDF protegidos, fecha límite, reCAPTCHA v3 y panel administrativo claro.
 * Version: 1.8.3
 * Author: Custom Development
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: elegant-event-rsvp
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 7.4
 */

if (! defined('ABSPATH')) {
    exit;
}

define('EER_PLUGIN_FILE', __FILE__);
define('EER_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('EER_PLUGIN_URL', plugin_dir_url(__FILE__));
define('EER_PLUGIN_VERSION', '1.8.3');
define('EER_DB_VERSION', '1.8.2');

require_once EER_PLUGIN_PATH . 'includes/class-eer-db.php';
require_once EER_PLUGIN_PATH . 'includes/class-eer-utils.php';
require_once EER_PLUGIN_PATH . 'includes/class-eer-mailer.php';
require_once EER_PLUGIN_PATH . 'includes/class-eer-admin.php';
require_once EER_PLUGIN_PATH . 'includes/class-eer-frontend.php';
require_once EER_PLUGIN_PATH . 'includes/class-eer-privacy.php';
require_once EER_PLUGIN_PATH . 'includes/class-eer-plugin.php';

register_activation_hook(__FILE__, ['EER_DB', 'activate']);
register_deactivation_hook(__FILE__, ['EER_DB', 'deactivate']);

function eer_boot_plugin()
{
    EER_DB::maybe_upgrade();
    EER_Plugin::instance();
}
add_action('plugins_loaded', 'eer_boot_plugin');
