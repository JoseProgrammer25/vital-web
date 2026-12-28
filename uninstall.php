<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Uninstall script file scope; variable holds the plugin table name.
$vital_web_tabla = $wpdb->prefix . 'vital_web_bitacora';
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Dropping internal plugin table on uninstall; table name comes from $wpdb->prefix.
$wpdb->query("DROP TABLE IF EXISTS {$vital_web_tabla}");

delete_option('vital_web_db_version');
delete_option('vital_web_backup');
delete_option('vital_web_vistas_actualizaciones');
delete_option('vital_web_log_size');
delete_option('vital_web_abandonados_cache');
delete_option('vital_web_ssl_caducidad');

wp_clear_scheduled_hook('vitalweb_cron_diario');
wp_clear_scheduled_hook('vitalweb_cron_backup');
