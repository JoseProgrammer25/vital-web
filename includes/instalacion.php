<?php

if (!defined('ABSPATH')) {
    exit;
}

function vital_web_tabla_bitacora() {
    global $wpdb;

    return $wpdb->prefix . 'vital_web_bitacora';
}

function vital_web_migrar_tipo_bitacora() {
    global $wpdb;
    $tabla = vital_web_tabla_bitacora();
    // Table name comes from trusted $wpdb->prefix helper, not user input.
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- DDL on internal plugin table; table name is not user-controlled.
    $columna = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `{$tabla}` LIKE %s", 'tipo'));
    if (empty($columna)) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Schema migration on internal plugin table.
        $wpdb->query("ALTER TABLE `{$tabla}` ADD COLUMN tipo varchar(20) NOT NULL DEFAULT 'comprobacion' AFTER mensaje");
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Schema migration on internal plugin table.
        $wpdb->query("ALTER TABLE `{$tabla}` ADD INDEX tipo (tipo)");
    }
    // Clasificar filas existentes: eventos conocidos => 'evento', resto => 'comprobacion'.
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Data migration on internal plugin table.
    $wpdb->query($wpdb->prepare("UPDATE `{$tabla}` SET tipo = %s WHERE comprobacion IN (%s, %s) AND (tipo = '' OR tipo = 'comprobacion')", 'evento', 'copia_seguridad', 'restauracion'));
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Data migration on internal plugin table.
    $wpdb->query("UPDATE `{$tabla}` SET tipo = 'comprobacion' WHERE tipo = '' OR tipo IS NULL");
    update_option('vital_web_db_version', '1.1');
}

function vital_web_instalar() {
    global $wpdb;

    $tabla = vital_web_tabla_bitacora();
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE {$tabla} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        ejecutado_en datetime NOT NULL,
        comprobacion varchar(50) NOT NULL,
        estado varchar(20) NOT NULL,
        mensaje text NOT NULL,
        tipo varchar(20) NOT NULL DEFAULT 'comprobacion',
        PRIMARY KEY  (id),
        KEY ejecutado_en (ejecutado_en),
        KEY comprobacion (comprobacion),
        KEY tipo (tipo)
    ) {$charset_collate};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);

    if (false === get_option('vital_web_backup', false)) {
        add_option('vital_web_backup', vitalweb_backup_opciones_defecto(), '', false);
    }

    vital_web_migrar_tipo_bitacora();
    update_option('vital_web_db_version', '1.1');

    vital_web_programar_cron();
    if (function_exists('vitalweb_backup_programar_cron')) {
        vitalweb_backup_programar_cron();
    }
}

function vital_web_maybe_migrar_bitacora() {
    $version = get_option('vital_web_db_version', '1.0');
    if (version_compare((string) $version, '1.1', '<')) {
        if (function_exists('vital_web_migrar_tipo_bitacora')) {
            vital_web_migrar_tipo_bitacora();
        }
    }
}
add_action('plugins_loaded', 'vital_web_maybe_migrar_bitacora');

function vital_web_desactivar() {
    wp_clear_scheduled_hook('vitalweb_cron_diario');
    wp_clear_scheduled_hook('vitalweb_cron_backup');
}
