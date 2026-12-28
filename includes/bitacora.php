<?php

if (!defined('ABSPATH')) {
    exit;
}

function vital_web_bitacora_insertar($comprobacion, $estado, $mensaje, $ejecutado_en = null, $tipo = '') {
    global $wpdb;

    $tabla = vital_web_tabla_bitacora();

    if (empty($ejecutado_en)) {
        $ejecutado_en = current_time('mysql');
    }

    $comprobacion = sanitize_key((string) $comprobacion);
    $tipo = sanitize_key((string) $tipo);
    if ('' === $tipo) {
        $tipo = in_array($comprobacion, array('copia_seguridad', 'restauracion'), true) ? 'evento' : 'comprobacion';
    }
    if (!in_array($tipo, array('comprobacion', 'evento'), true)) {
        $tipo = 'comprobacion';
    }

    $data = array(
        'ejecutado_en' => $ejecutado_en,
        'comprobacion' => $comprobacion,
        'estado'       => sanitize_key((string) $estado),
        'mensaje'      => sanitize_textarea_field((string) $mensaje),
        'tipo'         => $tipo,
    );
    $format = array('%s', '%s', '%s', '%s', '%s');

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Writing to internal plugin log table; no cache needed for append-only log.
    $insertado = $wpdb->insert($tabla, $data, $format);

    if (false === $insertado) {
        // Compatibilidad si la columna tipo aun no existe.
        unset($data['tipo']);
        $format = array('%s', '%s', '%s', '%s');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Writing to internal plugin log table; no cache needed for append-only log.
    $insertado = $wpdb->insert($tabla, $data, $format);
        if (false === $insertado) {
            return false;
        }
    }

    return (int) $wpdb->insert_id;
}

function vital_web_bitacora_leer($args = array()) {
    global $wpdb;

    $tabla = vital_web_tabla_bitacora();
    $args = wp_parse_args(
        $args,
        array(
            'limit'        => 20,
            'offset'       => 0,
            'comprobacion' => '',
            'estado'       => '',
        )
    );

    $limit = max(1, absint($args['limit']));
    $offset = max(0, absint($args['offset']));
    $where = array();
    $params = array();

    if ('' !== $args['comprobacion']) {
        $where[] = 'comprobacion = %s';
        $params[] = sanitize_key((string) $args['comprobacion']);
    }

    if ('' !== $args['estado']) {
        $where[] = 'estado = %s';
        $params[] = sanitize_key((string) $args['estado']);
    }

    $sql = "SELECT id, ejecutado_en, comprobacion, estado, mensaje FROM {$tabla}";
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY ejecutado_en DESC, id DESC LIMIT %d OFFSET %d';
    $params[] = $limit;
    $params[] = $offset;

    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is built from an internal table name and fixed WHERE clauses; data values use placeholders in $wpdb->prepare(); recent admin-only diagnostics, no cache needed.
    return $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
}
