<?php
/*
Plugin Name: RutinaWP
Plugin URI: https://github.com/JoseProgrammer25/vital-web
Description: Daily maintenance log for WordPress: checks your site, records what needs attention, and creates backups.
Version: 1.0.0
Author: Jose Antonio Becerra Morilla
Author URI: https://joseantoniosportfolio.netlify.app/
License: GPL v2 or later
Text Domain: rutinawp
*/

if (!defined('ABSPATH')) {
    exit;
}

define('RUTINAWP_VERSION', '1.0.0');
define('RUTINAWP_PATH', plugin_dir_path(__FILE__));
define('RUTINAWP_URL', plugin_dir_url(__FILE__));

require_once RUTINAWP_PATH . 'includes/instalacion.php';
require_once RUTINAWP_PATH . 'includes/bitacora.php';
require_once RUTINAWP_PATH . 'includes/comprobaciones.php';
require_once RUTINAWP_PATH . 'includes/backup.php';
require_once RUTINAWP_PATH . 'includes/restore.php';
require_once RUTINAWP_PATH . 'includes/cron.php';
require_once RUTINAWP_PATH . 'admin/pantalla.php';
require_once RUTINAWP_PATH . 'admin/menu.php';

register_activation_hook(__FILE__, 'rutinawp_instalar');
register_deactivation_hook(__FILE__, 'rutinawp_desactivar');
