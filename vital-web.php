<?php
/*
Plugin Name: Vital Web
Plugin URI: 403studio/vitalweb.com
Description: Plugin que revisa tu web cada d�a y anota en una bit�cora qu� necesita atenci�n, sin cambiar nada del sitio.
Version: 0.8.0
Author: Jose Antonio Becerra Morilla
Author URI: https://joseantoniosportfolio.netlify.app/
License: GPL v2 or later
*/

if (!defined('ABSPATH')) {
    exit;
}

define('VITALWEB_VERSION', '0.1.0');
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

register_activation_hook(__FILE__, 'vital_web_instalar');
register_deactivation_hook(__FILE__, 'vital_web_desactivar');
