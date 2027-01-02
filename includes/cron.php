<?php

if (!defined('ABSPATH')) {
    exit;
}

function rutinawp_programar_cron() {
    if (!rutinawp_abandonados_optin_activo()) {
        wp_clear_scheduled_hook('rutinawp_cron_diario');
        return;
    }
    if (!wp_next_scheduled('rutinawp_cron_diario')) {
        wp_schedule_event(time() + 300, 'daily', 'rutinawp_cron_diario');
    }
}

function rutinawp_ejecutar_comprobaciones() {
    if (function_exists('rutinawp_registrar_comprobaciones_en_bitacora')) {
        rutinawp_registrar_comprobaciones_en_bitacora();
        return;
    }

    $counts = rutinawp_get_update_counts();
    $ejecutado_en = current_time('mysql');

    $elementos = array(
        'core'    => __('WordPress core', 'rutinawp'),
        'plugins' => __('Plugins', 'rutinawp'),
        'themes'  => __('Themes', 'rutinawp'),
    );

    foreach ($elementos as $clave => $etiqueta) {
        $pendientes = isset($counts[$clave]) ? (int) $counts[$clave] : 0;

        if ($pendientes > 0) {
            $estado = 'aviso';
            $mensaje = sprintf(
                /* translators: 1: element name, 2: number of pending updates */
                _n('%1$s: %2$d pending update.', '%1$s: %2$d pending updates.', $pendientes, 'rutinawp'),
                $etiqueta,
                $pendientes
            );
        } else {
            $estado = 'ok';
            $mensaje = sprintf(
                /* translators: %s: element name */
                __('%s: no pending updates.', 'rutinawp'),
                $etiqueta
            );
        }

        rutinawp_bitacora_insertar($clave, $estado, $mensaje, $ejecutado_en);
    }
}

add_action('rutinawp_cron_diario', 'rutinawp_ejecutar_comprobaciones');
