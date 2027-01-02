<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Uninstall script file scope; variable holds the plugin table name.
$rutinawp_tabla = $wpdb->prefix . 'rutinawp_bitacora';
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Dropping internal plugin table on uninstall; table name comes from $wpdb->prefix.
$wpdb->query("DROP TABLE IF EXISTS {$rutinawp_tabla}");

delete_option('rutinawp_db_version');
delete_option('rutinawp_backup');
delete_option('rutinawp_vistas_actualizaciones');
delete_option('rutinawp_log_size');
delete_option('rutinawp_abandonados_cache');
delete_option('rutinawp_ssl_caducidad');

wp_clear_scheduled_hook('rutinawp_cron_diario');
wp_clear_scheduled_hook('rutinawp_cron_backup');
