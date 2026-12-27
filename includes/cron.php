<?php

if (!defined('ABSPATH')) {
    exit;
}

function vital_web_programar_cron() {
    if (!wp_next_scheduled('vitalweb_cron_diario')) {
        wp_schedule_event(time() + 300, 'daily', 'vitalweb_cron_diario');
    }
}

function vital_web_ejecutar_comprobaciones() {
    if (function_exists('vital_web_registrar_comprobaciones_en_bitacora')) {
        vital_web_registrar_comprobaciones_en_bitacora();
        return;
    }

    $counts = vital_web_get_update_counts();
    $ejecutado_en = current_time('mysql');

    $elementos = array(
        'core'    => __('N�cleo de WordPress', 'vital-web'),
        'plugins' => __('Plugins', 'vital-web'),
        'themes'  => __('Temas', 'vital-web'),
    );

    foreach ($elementos as $clave => $etiqueta) {
        $pendientes = isset($counts[$clave]) ? (int) $counts[$clave] : 0;

        if ($pendientes > 0) {
            $estado = 'aviso';
            $mensaje = sprintf(
                /* translators: 1: element name, 2: number of pending updates */
                _n('%1$s: %2$d actualizaci�n pendiente.', '%1$s: %2$d actualizaciones pendientes.', $pendientes, 'vital-web'),
                $etiqueta,
                $pendientes
            );
        } else {
            $estado = 'ok';
            $mensaje = sprintf(
                /* translators: %s: element name */
                __('%s: sin actualizaciones pendientes.', 'vital-web'),
                $etiqueta
            );
        }

        vital_web_bitacora_insertar($clave, $estado, $mensaje, $ejecutado_en);
    }
}

add_action('vitalweb_cron_diario', 'vital_web_ejecutar_comprobaciones');
