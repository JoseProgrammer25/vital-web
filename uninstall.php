<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

$tabla = $wpdb->prefix . 'vital_web_bitacora';
$wpdb->query("DROP TABLE IF EXISTS {$tabla}");

delete_option('vital_web_db_version');
