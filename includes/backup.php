<?php

if (!defined('ABSPATH')) {
    exit;
}

function rutinawp_backup_opciones_defecto() {
    return array(
        'externo_activo'   => 0,
        'externo_nombre'   => '',
        'frecuencia'       => 'desactivado',
        'retencion'        => 5,
        'abandonados_optin' => 0,
    );
}

function rutinawp_abandonados_optin_activo() {
    $opciones = rutinawp_backup_get_opciones();
    return !empty($opciones['abandonados_optin']);
}

function rutinawp_backup_get_opciones() {
    $guardadas = get_option('rutinawp_backup', array());
    if (!is_array($guardadas)) {
        $guardadas = array();
    }
    $opciones = wp_parse_args($guardadas, rutinawp_backup_opciones_defecto());
    $opciones['externo_activo'] = !empty($opciones['externo_activo']) ? 1 : 0;
    $opciones['externo_nombre'] = sanitize_text_field((string) $opciones['externo_nombre']);
    $permitidas = array('desactivado', 'daily', 'weekly', 'monthly', 'yearly');
    if (!in_array($opciones['frecuencia'], $permitidas, true)) {
        $opciones['frecuencia'] = 'desactivado';
    }
    $opciones['retencion'] = max(1, min(20, absint($opciones['retencion'])));
    $opciones['abandonados_optin'] = !empty($opciones['abandonados_optin']) ? 1 : 0;
    if ($opciones['externo_activo']) {
        $opciones['frecuencia'] = 'desactivado';
    }
    return $opciones;
}

function rutinawp_backup_actualizar_opciones($nuevas) {
    $actuales = rutinawp_backup_get_opciones();
    $mezcla = array_merge($actuales, is_array($nuevas) ? $nuevas : array());
    // normalizar via get defaults logic
    $mezcla['externo_activo'] = !empty($mezcla['externo_activo']) ? 1 : 0;
    $mezcla['externo_nombre'] = sanitize_text_field((string) $mezcla['externo_nombre']);
    $permitidas = array('desactivado', 'daily', 'weekly', 'monthly', 'yearly');
    if (!in_array($mezcla['frecuencia'], $permitidas, true)) {
        $mezcla['frecuencia'] = 'desactivado';
    }
    $mezcla['retencion'] = max(1, min(20, absint($mezcla['retencion'])));
    $mezcla['abandonados_optin'] = !empty($mezcla['abandonados_optin']) ? 1 : 0;
    if ($mezcla['externo_activo']) {
        $mezcla['frecuencia'] = 'desactivado';
    }
    update_option('rutinawp_backup', $mezcla, false);
    return $mezcla;
}

function rutinawp_backup_directorio() {
    $dir = trailingslashit(WP_CONTENT_DIR) . 'rutinawp-backups';

    if (!rutinawp_backup_asegurar_directorio($dir) || !rutinawp_backup_proteger_directorio($dir)) {
        return new WP_Error('vw_backup_dir', __('The backups folder could not be created or protected inside wp-content. Backup was not created.', 'rutinawp'));
    }

    return array(
        'path'      => $dir,
        'ubicacion' => 'wp-content',
    );
}

function rutinawp_backup_asegurar_directorio($dir) {
    if (!is_dir($dir) && !wp_mkdir_p($dir)) {
        return false;
    }
    return is_dir($dir) && wp_is_writable($dir);
}

function rutinawp_backup_proteger_directorio($dir) {
    $base = trailingslashit($dir);
    $archivos = array(
        '.htaccess'  => "# RutinaWP - proteger copias\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
        'index.php'  => '',
        'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
    );
    $ok = true;
    foreach ($archivos as $nombre => $contenido) {
        $ruta = $base . $nombre;
        if (file_exists($ruta)) {
            continue;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- small protection file; WP_Filesystem not reliably available in this context.
        if (false === @file_put_contents($ruta, $contenido)) {
            $ok = false;
        }
    }
    return $ok;
}

function rutinawp_backup_nombre_archivo() {
    $aleatorio = wp_generate_password(12, false, false);
    $fecha = gmdate('Ymd-His');
    return 'vw-backup-' . $fecha . '-' . strtolower($aleatorio) . '.zip';
}

function rutinawp_backup_borrar_archivo($ruta) {
    if (!is_string($ruta) || '' === $ruta || !file_exists($ruta)) {
        return;
    }
    if (function_exists('wp_delete_file')) {
        wp_delete_file($ruta);
    } else {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Fallback when wp_delete_file() is unavailable (e.g. cron context).
        @unlink($ruta);
    }
}

function rutinawp_backup_es_nombre_valido($nombre) {
    return is_string($nombre) && (bool) preg_match('/^vw-backup-[A-Za-z0-9\-]+\.zip$/', $nombre);
}

function rutinawp_backup_registrar_bitacora($estado, $mensaje) {
    if (function_exists('rutinawp_bitacora_insertar')) {
        rutinawp_bitacora_insertar('copia_seguridad', $estado, $mensaje, current_time('mysql'));
    }
}

function rutinawp_backup_tablas_permitidas() {
    global $wpdb;
    $like = $wpdb->esc_like($wpdb->prefix) . '%';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Full DB backup needs direct reads of current tables without cache.
    $tablas = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $like));
    if (!is_array($tablas)) {
        return array();
    }
    $permitidas = array();
    foreach ($tablas as $tabla) {
        $tabla = (string) $tabla;
        if ('' !== $tabla && strpos($tabla, $wpdb->prefix) === 0) {
            $permitidas[] = $tabla;
        }
    }
    return $permitidas;
}

function rutinawp_backup_tabla_permitida($tabla) {
    global $wpdb;
    $tabla = (string) $tabla;
    return '' !== $tabla && strpos($tabla, $wpdb->prefix) === 0;
}

function rutinawp_backup_dump_base_datos($ruta_sql) {
    global $wpdb;

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming write for potentially large SQL dumps; WP_Filesystem has no streaming API.
    $fh = @fopen($ruta_sql, 'wb');
    if (!$fh) {
        return new WP_Error('vw_dump_open', __('The SQL backup file could not be created.', 'rutinawp'));
    }

    $cabecera = "-- RutinaWP backup\n-- Fecha: " . gmdate('Y-m-d H:i:s') . " UTC\n-- Sitio: " . home_url('/') . "\n\n";
    $cabecera .= "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\nSET time_zone = \"+00:00\";\nSET foreign_key_checks = 0;\nSET NAMES utf8mb4;\n\n";
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming write for large SQL dump.
    fwrite($fh, $cabecera);

    $tablas = rutinawp_backup_tablas_permitidas();
    if (empty($tablas)) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with streaming fopen above.
        fclose($fh);
        rutinawp_backup_borrar_archivo($ruta_sql);
        return new WP_Error('vw_dump_tables', __('Database tables could not be read.', 'rutinawp'));
    }

    foreach ($tablas as $tabla) {
        $tabla = (string) $tabla;
        if ('' === $tabla || !rutinawp_backup_tabla_permitida($tabla)) {
            continue;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name validated against current site prefix; SHOW CREATE TABLE cannot be parameterized.
        $crear = $wpdb->get_row("SHOW CREATE TABLE `{$tabla}`", ARRAY_N);
        if (!is_array($crear) || !isset($crear[1])) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with streaming fopen above.
            fclose($fh);
            rutinawp_backup_borrar_archivo($ruta_sql);
            /* translators: %s: table name. */
            return new WP_Error('vw_dump_create', sprintf(__('Table structure could not be read: %s.', 'rutinawp'), $tabla));
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming write for large SQL dump.
        fwrite($fh, "\n-- --------------------------------------------------------\n");
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming write for large SQL dump.
        fwrite($fh, "DROP TABLE IF EXISTS `{$tabla}`;\n");
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming write for large SQL dump.
        fwrite($fh, $crear[1] . ";\n\n");

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name validated against current site prefix; cannot be parameterized.
        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$tabla}`");
        if ($total <= 0) {
            continue;
        }

        $lote = 200;
        $offset = 0;
        while ($offset < $total) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name validated against current site prefix; limit/offset parameterized.
            $filas = $wpdb->get_results($wpdb->prepare("SELECT * FROM `{$tabla}` LIMIT %d OFFSET %d", $lote, $offset), ARRAY_A);
            if (!is_array($filas) || empty($filas)) {
                break;
            }
            foreach ($filas as $fila) {
                $columnas = array();
                $valores = array();
                foreach ($fila as $columna => $valor) {
                    $columnas[] = '`' . str_replace('`', '``', (string) $columna) . '`';
                    if (is_null($valor)) {
                        $valores[] = 'NULL';
                    } elseif (is_int($valor) || is_float($valor)) {
                        $valores[] = (string) $valor;
                    } else {
                        // Always quote string values to preserve leading zeros and avoid numeric coercion.
                        $valores[] = "'" . esc_sql((string) $valor) . "'";
                    }
                }
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming write for large SQL dump.
                fwrite($fh, "INSERT INTO `{$tabla}` (" . implode(', ', $columnas) . ") VALUES (" . implode(', ', $valores) . ");\n");
            }
            $offset += $lote;
            if (function_exists('wp_cache_flush')) {
                // evitar crecimiento de memoria en tablas grandes
                $wpdb->flush();
            }
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming write for large SQL dump.
        fwrite($fh, "\n");
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming write for large SQL dump.
    fwrite($fh, "SET foreign_key_checks = 1;\n");
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with streaming fopen above.
    fclose($fh);
    return true;
}

function rutinawp_backup_nombre_excluido($item) {
    $excluidos = array('.git', '.gitignore', '.gitattributes');
    return in_array($item, $excluidos, true);
}

function rutinawp_backup_dir_tamano($dir, $limite_bytes = 0) {
    $total = 0;
    $dir = rtrim($dir, '/\\');
    // phpcs:ignore WordPress.WP.AlternativeFunctions.directory_functions_scandir -- Size calculation requires recursive directory scan.
    $items = @scandir($dir);
    if (!is_array($items)) {
        return 0;
    }
    foreach ($items as $item) {
        if ('.' === $item || '..' === $item || rutinawp_backup_nombre_excluido($item)) {
            continue;
        }
        $ruta = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_link($ruta)) {
            continue;
        }
        if (is_dir($ruta)) {
            $total += rutinawp_backup_dir_tamano($ruta, $limite_bytes);
        } elseif (is_file($ruta)) {
            $total += (int) @filesize($ruta);
        }
        if ($limite_bytes > 0 && $total > $limite_bytes) {
            return $total;
        }
    }
    return $total;
}

function rutinawp_backup_zip_agregar_directorio($zip, $ruta_real, $prefijo, $excluir) {
    $ruta_real = rtrim($ruta_real, '/\\');
    // phpcs:ignore WordPress.WP.AlternativeFunctions.directory_functions_scandir -- Recursive ZIP build requires directory scan.
    $items = @scandir($ruta_real);
    if (!is_array($items)) {
        return true;
    }
    foreach ($items as $item) {
        if ('.' === $item || '..' === $item) {
            continue;
        }
        if (rutinawp_backup_nombre_excluido($item)) {
            continue;
        }
        $ruta = $ruta_real . DIRECTORY_SEPARATOR . $item;
        $ruta_normalizada = str_replace('\\', '/', $ruta);
        $excluida = false;
        foreach ($excluir as $ex) {
            if ($ex !== '' && ($ruta_normalizada === $ex || strpos($ruta_normalizada, $ex . '/') === 0)) {
                $excluida = true;
                break;
            }
        }
        if ($excluida) {
            continue;
        }
        $local = $prefijo . '/' . $item;
        if (is_dir($ruta)) {
            $zip->addEmptyDir($local);
            $ok = rutinawp_backup_zip_agregar_directorio($zip, $ruta, $local, $excluir);
            if (is_wp_error($ok)) {
                return $ok;
            }
        } elseif (is_file($ruta) && is_readable($ruta)) {
            $zip->addFile($ruta, $local);
        }
    }
    return true;
}

function rutinawp_backup_crear_zip($ruta_zip, $ruta_sql) {
    if (!class_exists('ZipArchive')) {
        return new WP_Error('vw_zip_missing', __('The ZipArchive extension is not available on this server.', 'rutinawp'));
    }

    $zip = new ZipArchive();
    $abierto = $zip->open($ruta_zip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    if (true !== $abierto) {
        return new WP_Error('vw_zip_open', __('The backup ZIP file could not be created.', 'rutinawp'));
    }

    $nombre_sql = basename($ruta_sql);
    $zip->addFile($ruta_sql, 'database/' . $nombre_sql);

    $excluir = array();
    $dir_backup = rutinawp_backup_directorio();
    if (!is_wp_error($dir_backup)) {
        $excluir[] = rtrim(str_replace('\\', '/', $dir_backup['path']), '/');
    }
    // cache conocida
    $excluir[] = rtrim(str_replace('\\', '/', WP_CONTENT_DIR), '/') . '/cache';

    $res = rutinawp_backup_zip_agregar_directorio($zip, WP_CONTENT_DIR, 'wp-content', $excluir);
    if (is_wp_error($res)) {
        $zip->close();
        rutinawp_backup_borrar_archivo($ruta_zip);
        return $res;
    }

    $zip->close();
    if (!file_exists($ruta_zip)) {
        return new WP_Error('vw_zip_missing_file', __('The ZIP file was not generated correctly.', 'rutinawp'));
    }
    return true;
}

function rutinawp_backup_purgar_antiguas($retencion, $excluir_archivos = array()) {
    $dir_info = rutinawp_backup_directorio();
    if (is_wp_error($dir_info)) {
        return;
    }
    $retencion = max(1, absint($retencion));
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_glob -- Listing plugin backup files in a known directory.
    $archivos = glob(trailingslashit($dir_info['path']) . 'vw-backup-*.zip');
    if (!is_array($archivos)) {
        return;
    }
    usort($archivos, function ($a, $b) {
        return @filemtime($b) - @filemtime($a);
    });

    $excluidos = array();
    if (is_array($excluir_archivos)) {
        foreach ($excluir_archivos as $ex) {
            if (!is_string($ex) || '' === $ex) {
                continue;
            }
            $excluidos[basename($ex)] = true;
            $real = realpath($ex);
            if ($real) {
                $excluidos[basename($real)] = true;
            }
        }
    }

    $sobran = array_slice($archivos, $retencion);
    foreach ($sobran as $archivo) {
        $base = basename($archivo);
        if (isset($excluidos[$base])) {
            continue;
        }
        if (is_file($archivo) && rutinawp_backup_es_nombre_valido($base)) {
            rutinawp_backup_borrar_archivo($archivo);
        }
    }
}

function rutinawp_backup_listar() {
    $dir_info = rutinawp_backup_directorio();
    if (is_wp_error($dir_info)) {
        return array();
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_glob -- Listing plugin backup files in a known directory.
    $archivos = glob(trailingslashit($dir_info['path']) . 'vw-backup-*.zip');
    if (!is_array($archivos)) {
        return array();
    }
    $lista = array();
    foreach ($archivos as $ruta) {
        $nombre = basename($ruta);
        if (!rutinawp_backup_es_nombre_valido($nombre)) {
            continue;
        }
        $lista[] = array(
            'nombre' => $nombre,
            'ruta' => $ruta,
            'fecha' => @filemtime($ruta) ? (int) @filemtime($ruta) : 0,
            'tamano' => @filesize($ruta) ? (int) @filesize($ruta) : 0,
        );
    }
    usort($lista, function ($a, $b) {
        return $b['fecha'] - $a['fecha'];
    });
    return $lista;
}

function rutinawp_backup_estado_ultima() {
    $lista = rutinawp_backup_listar();
    $ultima = !empty($lista) ? $lista[0] : null;
    $registro = null;
    if (function_exists('rutinawp_bitacora_leer')) {
        $filas = rutinawp_bitacora_leer(array('limit' => 1, 'comprobacion' => 'copia_seguridad'));
        if (!empty($filas)) {
            $registro = $filas[0];
        }
    }
    return array('archivo' => $ultima, 'registro' => $registro);
}

function rutinawp_ejecutar_backup($excluir_purga = array(), $omitir_purga = false) {
    $inicio = microtime(true);
    $opciones = rutinawp_backup_get_opciones();

    $dir_info = rutinawp_backup_directorio();
    if (is_wp_error($dir_info)) {
        /* translators: %s: error message. */
        $msg = sprintf(__('The backup could not be created: %s', 'rutinawp'), $dir_info->get_error_message());
        rutinawp_backup_registrar_bitacora('rojo', $msg);
        return $dir_info;
    }

    if (!class_exists('ZipArchive')) {
        $msg = __('The backup could not be created: the ZipArchive extension is not available on this server.', 'rutinawp');
        rutinawp_backup_registrar_bitacora('rojo', $msg);
        return new WP_Error('vw_zip_missing', $msg);
    }

    $nombre = rutinawp_backup_nombre_archivo();
    $ruta_zip = trailingslashit($dir_info['path']) . $nombre;
    $ruta_sql = trailingslashit($dir_info['path']) . 'db-' . wp_generate_password(8, false, false) . '.sql';

    $dump = rutinawp_backup_dump_base_datos($ruta_sql);
    if (is_wp_error($dump)) {
        rutinawp_backup_borrar_archivo($ruta_sql);
        /* translators: %s: error message. */
        $msg = sprintf(__('The backup could not be created: %s', 'rutinawp'), $dump->get_error_message());
        rutinawp_backup_registrar_bitacora('rojo', $msg);
        return $dump;
    }

    $zip = rutinawp_backup_crear_zip($ruta_zip, $ruta_sql);
    rutinawp_backup_borrar_archivo($ruta_sql);

    if (is_wp_error($zip)) {
        rutinawp_backup_borrar_archivo($ruta_zip);
        /* translators: %s: error message. */
        $msg = sprintf(__('The backup could not be created: %s', 'rutinawp'), $zip->get_error_message());
        rutinawp_backup_registrar_bitacora('rojo', $msg);
        return $zip;
    }

    $duracion = round(microtime(true) - $inicio, 2);
    $tamano = @filesize($ruta_zip) ? (int) @filesize($ruta_zip) : 0;
    $tamano_legible = function_exists('size_format') ? size_format($tamano, 2) : ($tamano . ' B');
    $ubicacion = __('in the protected wp-content/rutinawp-backups folder', 'rutinawp');

    if (!$omitir_purga) {
        rutinawp_backup_purgar_antiguas($opciones['retencion'], $excluir_purga);
    }

    $aviso_tamano = '';
    $limite_aviso = 2 * 1024 * 1024 * 1024;
    $tamano_wpcontent = rutinawp_backup_dir_tamano(WP_CONTENT_DIR, $limite_aviso + 1);
    if ($tamano_wpcontent > $limite_aviso) {
        $tamano_texto = function_exists('size_format') ? size_format($tamano_wpcontent, 2) : $tamano_wpcontent . ' B';
        $aviso_tamano = ' ' . sprintf(
            /* translators: %s: wp-content folder size. */
            __('Warning: wp-content exceeds 2 GB (%s); the backup may be slow or fail on limited hosting.', 'rutinawp'),
            $tamano_texto
        );
        /* translators: %s: wp-content folder size. */
        rutinawp_backup_registrar_bitacora('amarillo', sprintf(__('Size warning: wp-content exceeds 2 GB (%s). The backup may be slow or fail on this server. Attempting anyway.', 'rutinawp'), (function_exists('size_format') ? size_format($tamano_wpcontent, 2) : $tamano_wpcontent . ' B')));
    }

    $msg = sprintf(
        /* translators: %1$s: value; %2$s: value; %3$s: value; %4$s: value; %5$s: value. */
        __('Backup created successfully (%1$s, %2$s seconds, stored %3$s). File: %4$s.%5$s', 'rutinawp'),
        $tamano_legible,
        $duracion,
        $ubicacion,
        $nombre,
        $aviso_tamano
    );
    rutinawp_backup_registrar_bitacora('verde', $msg);

    return array(
        'archivo' => $nombre,
        'ruta' => $ruta_zip,
        'tamano' => $tamano,
        'duracion' => $duracion,
    );
}

/* ---- Cron de copias ---- */

function rutinawp_backup_cron_intervalos($schedules) {
    if (!isset($schedules['vw_monthly'])) {
        $schedules['vw_monthly'] = array(
            'interval' => 30 * DAY_IN_SECONDS,
            'display'  => __('Once a month (RutinaWP)', 'rutinawp'),
        );
    }
    if (!isset($schedules['vw_yearly'])) {
        $schedules['vw_yearly'] = array(
            'interval' => 365 * DAY_IN_SECONDS,
            'display'  => __('Once a year (RutinaWP)', 'rutinawp'),
        );
    }
    return $schedules;
}
add_filter('cron_schedules', 'rutinawp_backup_cron_intervalos');

function rutinawp_backup_frecuencia_a_recurrencia($frecuencia) {
    $mapa = array(
        'daily'   => 'daily',
        'weekly'  => 'weekly',
        'monthly' => 'vw_monthly',
        'yearly'  => 'vw_yearly',
    );
    return isset($mapa[$frecuencia]) ? $mapa[$frecuencia] : '';
}

function rutinawp_backup_programar_cron($frecuencia = null) {
    $opciones = rutinawp_backup_get_opciones();
    if (null === $frecuencia) {
        $frecuencia = $opciones['frecuencia'];
    }
    $recurrencia = rutinawp_backup_frecuencia_a_recurrencia($frecuencia);

    $actual = wp_get_schedule('rutinawp_cron_backup');
    if ('' === $recurrencia || !empty($opciones['externo_activo'])) {
        wp_clear_scheduled_hook('rutinawp_cron_backup');
        return;
    }

    if ($actual !== $recurrencia) {
        wp_clear_scheduled_hook('rutinawp_cron_backup');
    }
    if (!wp_next_scheduled('rutinawp_cron_backup')) {
        wp_schedule_event(time() + 300, $recurrencia, 'rutinawp_cron_backup');
    }
}

function rutinawp_backup_cron_ejecutar() {
    $opciones = rutinawp_backup_get_opciones();
    if (!empty($opciones['externo_activo'])) {
        return;
    }
    rutinawp_ejecutar_backup();
}
add_action('rutinawp_cron_backup', 'rutinawp_backup_cron_ejecutar');

/* ---- Ajustes (Settings API registro ligero) ---- */

function rutinawp_backup_registrar_ajustes() {
    register_setting('rutinawp_backup_group', 'rutinawp_backup', array(
        'type' => 'array',
        'sanitize_callback' => 'rutinawp_backup_sanitizar_ajustes',
        'default' => rutinawp_backup_opciones_defecto(),
    ));
}
add_action('admin_init', 'rutinawp_backup_registrar_ajustes');

function rutinawp_backup_sanitizar_ajustes($input) {
    $actual = rutinawp_backup_get_opciones();
    $input = is_array($input) ? $input : array();
    $externo = !empty($input['externo_activo']) ? 1 : 0;
    $nombre = isset($input['externo_nombre']) ? sanitize_text_field($input['externo_nombre']) : $actual['externo_nombre'];
    $frecuencia = isset($input['frecuencia']) ? sanitize_text_field($input['frecuencia']) : $actual['frecuencia'];
    $permitidas = array('desactivado', 'daily', 'weekly', 'monthly', 'yearly');
    if (!in_array($frecuencia, $permitidas, true)) {
        $frecuencia = 'desactivado';
    }
    $retencion = isset($input['retencion']) ? max(1, min(20, absint($input['retencion']))) : $actual['retencion'];
    $abandonados_optin = !empty($input['abandonados_optin']) ? 1 : 0;
    if ($externo) {
        $frecuencia = 'desactivado';
    }
    $limpias = array(
        'externo_activo'    => $externo,
        'externo_nombre'    => $nombre,
        'frecuencia'        => $frecuencia,
        'retencion'         => $retencion,
        'abandonados_optin' => $abandonados_optin,
    );
    // reprogramar cron al guardar
    add_action('shutdown', function () use ($limpias) {
        // asegurar que la opcion ya está guardada; reprogramar según valor limpio
        $op = rutinawp_backup_get_opciones();
        rutinawp_backup_programar_cron($op['externo_activo'] ? 'desactivado' : $op['frecuencia']);
        rutinawp_programar_cron();
    });
    return $limpias;
}

/* ---- Handlers admin-post (crear / descargar / borrar / guardar ajustes) ---- */

function rutinawp_backup_accion_guardar_ajustes() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission.', 'rutinawp'));
    }
    check_admin_referer('rutinawp_backup_ajustes', 'rutinawp_backup_nonce');

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified above; unslashed only, each expected key is sanitized below before saving.
    $crudo = isset($_POST['rutinawp_backup']) && is_array($_POST['rutinawp_backup']) ? wp_unslash($_POST['rutinawp_backup']) : array();
    $input = array('externo_activo' => !empty($crudo['externo_activo']) ? 1 : 0);
    if (isset($crudo['externo_nombre'])) {
        $input['externo_nombre'] = sanitize_text_field((string) $crudo['externo_nombre']);
    }
    if (isset($crudo['frecuencia'])) {
        $input['frecuencia'] = sanitize_key((string) $crudo['frecuencia']);
    }
    if (isset($crudo['retencion'])) {
        $input['retencion'] = absint($crudo['retencion']);
    }
    $input['abandonados_optin'] = !empty($crudo['abandonados_optin']) ? 1 : 0;
    $opciones = rutinawp_backup_actualizar_opciones($input);
    rutinawp_backup_programar_cron($opciones['externo_activo'] ? 'desactivado' : $opciones['frecuencia']);
    rutinawp_programar_cron();

    $url = add_query_arg(array('page' => 'rutinawp', 'vw_backup_msg' => 'ajustes'), admin_url('admin.php'));
    wp_safe_redirect($url);
    exit;
}
add_action('admin_post_rutinawp_backup_guardar', 'rutinawp_backup_accion_guardar_ajustes');

function rutinawp_backup_accion_crear() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission.', 'rutinawp'));
    }
    check_admin_referer('rutinawp_backup_crear', 'rutinawp_backup_crear_nonce');

    $opciones = rutinawp_backup_get_opciones();
    if (!empty($opciones['externo_activo'])) {
        $url = add_query_arg(array('page' => 'rutinawp', 'vw_backup_msg' => 'externo'), admin_url('admin.php'));
        wp_safe_redirect($url);
        exit;
    }

    $res = rutinawp_ejecutar_backup();
    $clave = is_wp_error($res) ? 'error' : 'creada';
    $url = add_query_arg(array('page' => 'rutinawp', 'vw_backup_msg' => $clave), admin_url('admin.php'));
    wp_safe_redirect($url);
    exit;
}
add_action('admin_post_rutinawp_backup_crear', 'rutinawp_backup_accion_crear');

function rutinawp_backup_accion_descargar() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission.', 'rutinawp'));
    }
    $nombre = isset($_GET['archivo']) ? sanitize_file_name(wp_unslash($_GET['archivo'])) : '';
    check_admin_referer('rutinawp_backup_descargar_' . $nombre);

    if (!rutinawp_backup_es_nombre_valido($nombre)) {
        wp_die(esc_html__('Invalid backup file.', 'rutinawp'));
    }
    $dir_info = rutinawp_backup_directorio();
    if (is_wp_error($dir_info)) {
        wp_die(esc_html__('The backups folder could not be accessed.', 'rutinawp'));
    }
    $ruta = trailingslashit($dir_info['path']) . $nombre;
    $real_dir = realpath($dir_info['path']);
    $real_file = realpath($ruta);
    if (!$real_dir || !$real_file || strpos($real_file, $real_dir) !== 0 || !is_file($real_file)) {
        wp_die(esc_html__('The requested backup does not exist.', 'rutinawp'));
    }

    nocache_headers();
    header('Content-Type: application/zip');
    header('Content-Length: ' . filesize($real_file));
    header('Content-Disposition: attachment; filename="' . basename($real_file) . '"');
    header('Content-Transfer-Encoding: binary');
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streaming file download to client; WP_Filesystem is not appropriate here.
    readfile($real_file);
    exit;
}
add_action('admin_post_rutinawp_backup_descargar', 'rutinawp_backup_accion_descargar');

function rutinawp_backup_accion_borrar() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission.', 'rutinawp'));
    }
    $nombre = isset($_GET['archivo']) ? sanitize_file_name(wp_unslash($_GET['archivo'])) : '';
    check_admin_referer('rutinawp_backup_borrar_' . $nombre);

    if (!rutinawp_backup_es_nombre_valido($nombre)) {
        wp_die(esc_html__('Invalid backup file.', 'rutinawp'));
    }
    $dir_info = rutinawp_backup_directorio();
    if (is_wp_error($dir_info)) {
        wp_die(esc_html__('The backups folder could not be accessed.', 'rutinawp'));
    }
    $ruta = trailingslashit($dir_info['path']) . $nombre;
    $real_dir = realpath($dir_info['path']);
    $real_file = realpath($ruta);
    if ($real_dir && $real_file && strpos($real_file, $real_dir) === 0 && is_file($real_file)) {
        rutinawp_backup_borrar_archivo($real_file);
        /* translators: %s: backup filename. */
        rutinawp_backup_registrar_bitacora('amarillo', sprintf(__('Backup manually deleted: %s.', 'rutinawp'), $nombre));
    }

    $url = add_query_arg(array('page' => 'rutinawp', 'vw_backup_msg' => 'borrada'), admin_url('admin.php'));
    wp_safe_redirect($url);
    exit;
}
add_action('admin_post_rutinawp_backup_borrar', 'rutinawp_backup_accion_borrar');

/* ---- Comprobación de presencia para modo externo ---- */

function rutinawp_backup_comprobar_externo() {
    $opciones = rutinawp_backup_get_opciones();
    if (empty($opciones['externo_activo'])) {
        return null;
    }
    $nombre = trim((string) $opciones['externo_nombre']);
    $nombre_mostrar = $nombre !== '' ? $nombre : __('the specified plugin', 'rutinawp');

    $activos = (array) get_option('active_plugins', array());
    $encontrado = false;
    $archivo_encontrado = '';
    $nombre_lower = strtolower($nombre);
    foreach ($activos as $plugin_file) {
        $slug = strtolower(dirname((string) $plugin_file));
        $base = strtolower(basename((string) $plugin_file, '.php'));
        if ($nombre_lower !== '' && (strpos($slug, $nombre_lower) !== false || strpos($base, $nombre_lower) !== false || strpos(strtolower((string) $plugin_file), $nombre_lower) !== false)) {
            $encontrado = true;
            $archivo_encontrado = (string) $plugin_file;
            break;
        }
    }

    if ($nombre === '') {
        // sin nombre: solo informar modo externo
        return rutinawp_resultado(
            'amarillo',
            __('Backups are managed by an external plugin, but no name was specified.', 'rutinawp'),
            __('Enter the backup plugin name in the Backups section so RutinaWP can check whether it is active.', 'rutinawp')
        );
    }

    if ($encontrado) {
        return rutinawp_resultado(
            'verde',
            /* translators: 1: external backup plugin name, 2: active plugin file. */
            sprintf(__('Backups are managed by "%1$s" and the plugin is active (%2$s).', 'rutinawp'), $nombre_mostrar, $archivo_encontrado),
            /* translators: %s: external backup plugin name. */
            sprintf(__('Check inside %1$s that the last backup completed successfully and is stored outside the server.', 'rutinawp'), $nombre_mostrar)
        );
    }

    return rutinawp_resultado(
        'rojo',
        /* translators: %s: external backup plugin name. */
        sprintf(__('Backups should be managed by "%s", but no active plugin with that name was detected. There is no RutinaWP backup for this check.', 'rutinawp'), $nombre_mostrar),
        /* translators: %s: external backup plugin name. */
        sprintf(__('Activate or reinstall %1$s, or change the setting in RutinaWP if you use another backup plugin.', 'rutinawp'), $nombre_mostrar)
    );
}