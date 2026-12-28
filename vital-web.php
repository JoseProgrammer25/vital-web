<?php
/*
Plugin Name: Vital Web
Plugin URI: https://github.com/JoseProgrammer25/vital-web
Description: Daily maintenance log for WordPress: checks your site, records what needs attention, and creates backups.
Version: 1.0.0
Author: Jose Antonio Becerra Morilla
Author URI: https://joseantoniosportfolio.netlify.app/
License: GPL v2 or later
Text Domain: vital-web
Domain Path: /languages
*/

if (!defined('ABSPATH')) {
    exit;
}

define('VITALWEB_VERSION', '1.0.0');
define('VITALWEB_PATH', plugin_dir_path(__FILE__));
define('VITALWEB_URL', plugin_dir_url(__FILE__));

require_once VITALWEB_PATH . 'includes/instalacion.php';
require_once VITALWEB_PATH . 'includes/bitacora.php';
require_once VITALWEB_PATH . 'includes/comprobaciones.php';
require_once VITALWEB_PATH . 'includes/backup.php';
require_once VITALWEB_PATH . 'includes/restore.php';
require_once VITALWEB_PATH . 'includes/cron.php';
require_once VITALWEB_PATH . 'admin/pantalla.php';
require_once VITALWEB_PATH . 'admin/menu.php';

function vital_web_cargar_textdomain() {
    // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Kept for compatibility with WP installs that ship no translations via translate.wordpress.org.
    load_plugin_textdomain('vital-web', false, dirname(plugin_basename(__FILE__)) . '/languages');
}
add_action('init', 'vital_web_cargar_textdomain');

register_activation_hook(__FILE__, 'vital_web_instalar');
register_deactivation_hook(__FILE__, 'vital_web_desactivar');
