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

$rutinawp_backup_dir = trailingslashit(WP_CONTENT_DIR) . 'rutinawp-backups';
if (is_dir($rutinawp_backup_dir) && !is_link($rutinawp_backup_dir)) {
    $rutinawp_real_dir = realpath($rutinawp_backup_dir);
    $rutinawp_real_wp_content = realpath(WP_CONTENT_DIR);
    if (
        false !== $rutinawp_real_dir
        && false !== $rutinawp_real_wp_content
        && basename($rutinawp_real_dir) === 'rutinawp-backups'
        && dirname($rutinawp_real_dir) === $rutinawp_real_wp_content
    ) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_scandir -- Listing only the plugin's own backup folder on uninstall; WP_Filesystem is not initialized here.
        $rutinawp_entradas = scandir($rutinawp_real_dir);
        if (is_array($rutinawp_entradas)) {
            foreach ($rutinawp_entradas as $rutinawp_entrada) {
                if ('.' === $rutinawp_entrada || '..' === $rutinawp_entrada) {
                    continue;
                }
                $rutinawp_ruta = trailingslashit($rutinawp_real_dir) . $rutinawp_entrada;
                if (is_link($rutinawp_ruta) || !is_file($rutinawp_ruta)) {
                    continue;
                }
                $rutinawp_es_propio = in_array($rutinawp_entrada, array('.htaccess', 'index.php', 'web.config'), true)
                    || (bool) preg_match('/^vw-backup-[A-Za-z0-9\-]+\.zip$/', $rutinawp_entrada)
                    || (bool) preg_match('/^db-[A-Za-z0-9]+\.sql$/', $rutinawp_entrada);
                if ($rutinawp_es_propio) {
                    wp_delete_file($rutinawp_ruta);
                }
            }
        }
        if (is_dir($rutinawp_real_dir)) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removing the plugin backup folder only if empty after removing plugin-owned files.
            @rmdir($rutinawp_real_dir);
        }
    }
}
