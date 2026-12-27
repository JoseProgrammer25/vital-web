<?php

if (!defined('ABSPATH')) {
    exit;
}

function vital_web_tabla_bitacora() {
    global $wpdb;

    return $wpdb->prefix . 'vital_web_bitacora';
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
        PRIMARY KEY  (id),
        KEY ejecutado_en (ejecutado_en),
        KEY comprobacion (comprobacion)
    ) {$charset_collate};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);

    add_option('vital_web_db_version', '1.0');
    if (false === get_option('vital_web_backup', false)) {
        add_option('vital_web_backup', vitalweb_backup_opciones_defecto(), '', false);
    }

    vital_web_programar_cron();
    if (function_exists('vitalweb_backup_programar_cron')) {
        vitalweb_backup_programar_cron();
    }
}

function vital_web_desactivar() {
    wp_clear_scheduled_hook('vitalweb_cron_diario');
    wp_clear_scheduled_hook('vitalweb_cron_backup');
}
