<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

$tabla = $wpdb->prefix . 'vital_web_bitacora';
$wpdb->query("DROP TABLE IF EXISTS {$tabla}");

delete_option('vital_web_db_version');
delete_option('vital_web_backup');
delete_option('vital_web_vistas_actualizaciones');
delete_option('vital_web_log_size');
delete_option('vital_web_abandonados_cache');
delete_option('vital_web_ssl_caducidad');

wp_clear_scheduled_hook('vitalweb_cron_diario');
wp_clear_scheduled_hook('vitalweb_cron_backup');
