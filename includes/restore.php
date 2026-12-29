<?php

if (!defined('ABSPATH')) {
    exit;
}

function vitalweb_restore_registrar($estado, $mensaje) {
    if (function_exists('vital_web_bitacora_insertar')) {
        vital_web_bitacora_insertar('restauracion', $estado, $mensaje, current_time('mysql'));
    }
}

function vitalweb_restore_resolver_ruta($archivo) {
    $nombre = sanitize_file_name((string) $archivo);
    if (!function_exists('vitalweb_backup_es_nombre_valido') || !vitalweb_backup_es_nombre_valido($nombre)) {
        return new WP_Error('vw_restore_nombre', __('The backup name is not valid.', 'vital-web'));
    }
    $dir_info = vitalweb_backup_directorio();
    if (is_wp_error($dir_info)) {
        return $dir_info;
    }
    $ruta = trailingslashit($dir_info['path']) . $nombre;
    $real_dir = realpath($dir_info['path']);
    $real_file = realpath($ruta);
    if (!$real_dir || !$real_file || strpos($real_file, $real_dir) !== 0 || !is_file($real_file)) {
        return new WP_Error('vw_restore_noexiste', __('The requested backup does not exist in the plugin folder.', 'vital-web'));
    }
    return array('nombre' => $nombre, 'ruta' => $real_file, 'dir' => $real_dir);
}

function vitalweb_restore_validar_zip($ruta_zip) {
    if (!class_exists('ZipArchive')) {
        return new WP_Error('vw_restore_zip', __('The ZipArchive extension is not available on this server.', 'vital-web'));
    }
    if (!is_file($ruta_zip) || !is_readable($ruta_zip)) {
        return new WP_Error('vw_restore_lectura', __('The ZIP file does not exist or cannot be read.', 'vital-web'));
    }
    $zip = new ZipArchive();
    $abierto = $zip->open($ruta_zip);
    if (true !== $abierto) {
        return new WP_Error('vw_restore_zip_abierto', __('The ZIP file is damaged or cannot be opened.', 'vital-web'));
    }

    $tiene_sql = false;
    $tiene_wp_content = false;
    $sql_entry = '';
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        if (!is_array($stat) || empty($stat['name'])) {
            continue;
        }
        $nombre = str_replace('\\', '/', (string) $stat['name']);
        if (preg_match('#(^|/)database/[^/]+\.sql$#i', $nombre)) {
            $tiene_sql = true;
            $sql_entry = $nombre;
        }
        if (preg_match('#(^|/)wp-content/#i', $nombre)) {
            $tiene_wp_content = true;
        }
    }
    $zip->close();

    if (!$tiene_sql) {
        return new WP_Error('vw_restore_sin_sql', __('The backup does not contain a valid .sql file inside database/.', 'vital-web'));
    }
    if (!$tiene_wp_content) {
        return new WP_Error('vw_restore_sin_wpcontent', __('The backup does not contain the wp-content folder.', 'vital-web'));
    }
    return array('sql_entry' => $sql_entry);
}

function vitalweb_restore_extraer_sql($ruta_zip, $sql_entry) {
    $zip = new ZipArchive();
    if (true !== $zip->open($ruta_zip)) {
        return new WP_Error('vw_restore_zip_abierto', __('The ZIP could not be opened to extract the SQL.', 'vital-web'));
    }
    $contenido = $zip->getFromName($sql_entry);
    $zip->close();
    if (false === $contenido || '' === trim($contenido)) {
        return new WP_Error('vw_restore_sql_vacio', __('The backup SQL file is empty or could not be read.', 'vital-web'));
    }
    $tmp = wp_tempnam('vw-restore-');
    if (!$tmp) {
        return new WP_Error('vw_restore_tmp', __('A temporary file for the SQL could not be created.', 'vital-web'));
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing extracted SQL to a temp file for streaming execution; WP_Filesystem not reliable in this context.
    $escrito = @file_put_contents($tmp, $contenido);
    if (false === $escrito) {
        vitalweb_backup_borrar_archivo($tmp);
        return new WP_Error('vw_restore_tmp_write', __('The temporary SQL file could not be written.', 'vital-web'));
    }
    return $tmp;
}

function vitalweb_restore_tabla_permitida($tabla) {
    global $wpdb;
    $tabla = (string) $tabla;
    $tabla = trim($tabla, "`\" \t\n\r\0\x0B");
    return '' !== $tabla && strpos($tabla, $wpdb->prefix) === 0;
}

function vitalweb_restore_tablas_en_sentencia($sql) {
    $tablas = array();

    if (preg_match('/^\s*DROP\s+TABLE\s+(?:IF\s+EXISTS\s+)?(.+?)(?:\s*;?\s*)$/is', $sql, $m)) {
        $partes = preg_split('/\s*,\s*/', $m[1]);
        foreach ($partes as $parte) {
            $parte = trim($parte);
            if ('' !== $parte && preg_match('/^([`\"\w]+)/', $parte, $mm)) {
                $tablas[] = $mm[1];
            }
        }
        return $tablas;
    }

    foreach (array(
        '/^\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?([`\"\w]+)/is',
        '/^\s*INSERT\s+INTO\s+([`\"\w]+)/is',
        '/^\s*ALTER\s+TABLE\s+([`\"\w]+)/is',
        '/^\s*TRUNCATE\s+(?:TABLE\s+)?([`\"\w]+)/is',
    ) as $patron) {
        if (preg_match($patron, $sql, $m)) {
            $tablas[] = $m[1];
            return $tablas;
        }
    }

    if (preg_match('/^\s*LOCK\s+TABLES\s+(.+?)\s+(?:WRITE|READ)/is', $sql, $m)) {
        $partes = preg_split('/\s*,\s*/', $m[1]);
        foreach ($partes as $parte) {
            $parte = trim($parte);
            if ('' !== $parte && preg_match('/^([`\"\w]+)/', $parte, $mm)) {
                $tablas[] = $mm[1];
            }
        }
        return $tablas;
    }

    if (preg_match('/^\s*UNLOCK\s+TABLES\s*$/is', $sql)) {
        return array('__vw_unlock__');
    }

    return null;
}

function vitalweb_restore_sentencia_permitida($sql) {
    $trim = ltrim($sql);
    if ('' === $trim) {
        return true;
    }
    $inicio = strtoupper(substr($trim, 0, 30));
    $seguras_sin_tabla = array('SET ', 'START TRANSACTION', 'COMMIT', 'BEGIN', 'ROLLBACK');
    foreach ($seguras_sin_tabla as $segura) {
        if (strpos($inicio, $segura) === 0) {
            return true;
        }
    }

    $tablas = vitalweb_restore_tablas_en_sentencia($sql);
    if (is_array($tablas)) {
        if (empty($tablas)) {
            return true;
        }
        if (count($tablas) === 1 && '__vw_unlock__' === $tablas[0]) {
            return true;
        }
        foreach ($tablas as $tabla) {
            if (!vitalweb_restore_tabla_permitida($tabla)) {
                return false;
            }
        }
        return true;
    }

    // Statements that don't reference site tables are not executed.
    return false;
}

function vitalweb_restore_ejecutar_sql($ruta_sql) {
    global $wpdb;

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming read of potentially large SQL dump; WP_Filesystem has no streaming API.
    $fh = @fopen($ruta_sql, 'rb');
    if (!$fh) {
        return new WP_Error('vw_restore_sql_open', __('The extracted SQL could not be opened to restore the database.', 'vital-web'));
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Session-level SQL setting required for restore.
    $wpdb->query('SET FOREIGN_KEY_CHECKS=0');
    $buffer = '';
    $sentencias = 0;
    $sentencias_tablas = 0;
    $omitidas = 0;
    $errores = array();
    $dentro_string = false;
    $escape = false;
    $string_char = '';

    $ejecutar = function ($sql) use (&$wpdb, &$sentencias, &$sentencias_tablas, &$omitidas, &$errores, &$fh) {
        $sql = trim($sql);
        if ('' === $sql) {
            return null;
        }
        if (!vitalweb_restore_sentencia_permitida($sql)) {
            $omitidas++;
            return null;
        }
        $sentencias++;
        $tablas = vitalweb_restore_tablas_en_sentencia($sql);
        // UNLOCK TABLES returns a marker, not a real table.
        if (!empty($tablas) && array('__vw_unlock__') !== $tablas) {
            $sentencias_tablas++;
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Replaying statements from a trusted backup SQL dump; cannot be parameterized.
        $resultado = $wpdb->query($sql);
        if (false === $resultado && !empty($wpdb->last_error)) {
            $errores[] = 'Sentencia ' . $sentencias . ': ' . $wpdb->last_error;
            if (count($errores) >= 10) {
                $errores[] = 'Se detiene el detalle tras 10 errores.';
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with streaming fopen above.
                fclose($fh);
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Session-level SQL setting required for restore.
                $wpdb->query('SET FOREIGN_KEY_CHECKS=1');
                /* translators: %s: SQL error details. */
                return new WP_Error('vw_restore_sql_ejec', sprintf(__('Errors while executing restore SQL: %s', 'vital-web'), implode(' | ', array_slice($errores, 0, 3))));
            }
        }
        return null;
    };

    while (!feof($fh)) {
        $linea = fgets($fh);
        if (false === $linea) {
            break;
        }
        $trim = ltrim($linea);
        if ('' === $buffer && ('' === $trim || strpos($trim, '--') === 0 || strpos($trim, '#') === 0)) {
            continue;
        }

        $len = strlen($linea);
        for ($i = 0; $i < $len; $i++) {
            $ch = $linea[$i];
            $buffer .= $ch;
            if ($dentro_string) {
                if ($escape) {
                    $escape = false;
                } elseif ('\\' === $ch) {
                    $escape = true;
                } elseif ($ch === $string_char) {
                    $dentro_string = false;
                    $string_char = '';
                }
                continue;
            }
            if ("'" === $ch || '"' === $ch) {
                $dentro_string = true;
                $string_char = $ch;
                continue;
            }
            if (';' === $ch) {
                $sql = trim($buffer);
                $buffer = '';
                $res = $ejecutar($sql);
                if (is_wp_error($res)) {
                    return $res;
                }
            }
        }
    }

    $sql = trim($buffer);
    if ('' !== $sql) {
        $res = $ejecutar($sql);
        if (is_wp_error($res)) {
            return $res;
        }
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with streaming fopen above.
    fclose($fh);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Session-level SQL setting required for restore.
    $wpdb->query('SET FOREIGN_KEY_CHECKS=1');

    if (!empty($errores)) {
        /* translators: 1: executed statements count, 2: SQL error details. */
        return new WP_Error('vw_restore_sql_ejec', sprintf(__('Database restore finished with errors. Statements executed: %1$d. %2$s', 'vital-web'), $sentencias, implode(' | ', array_slice($errores, 0, 3))));
    }

    return array(
        'sentencias'        => $sentencias,
        'sentencias_tablas' => $sentencias_tablas,
        'omitidas'          => $omitidas,
    );
}

function vitalweb_restore_copiar_directorio($origen, $destino) {
    $origen = rtrim($origen, '/\\');
    $destino = rtrim($destino, '/\\');
    $resultado = array('copiados' => 0, 'fallidos' => 0, 'total' => 0, 'errores' => array());
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Recursive folder creation during restore; WP_Filesystem is not initialized here.
    if (!is_dir($destino) && !@mkdir($destino, 0755, true)) {
        /* translators: %s: directory path. */
        return new WP_Error('vw_restore_mkdir', sprintf(__('Folder could not be created: %s', 'vital-web'), $destino));
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.directory_functions_scandir -- Recursive directory copy during restore.
    $items = @scandir($origen);
    if (!is_array($items)) {
        /* translators: %s: directory path. */
        return new WP_Error('vw_restore_scan', sprintf(__('Folder could not be read: %s', 'vital-web'), $origen));
    }
    foreach ($items as $item) {
        if ('.' === $item || '..' === $item) {
            continue;
        }
        $src = $origen . DIRECTORY_SEPARATOR . $item;
        $dst = $destino . DIRECTORY_SEPARATOR . $item;
        if (is_dir($src)) {
            $res = vitalweb_restore_copiar_directorio($src, $dst);
            if (is_wp_error($res)) {
                return $res;
            }
            $resultado['copiados'] += (int) $res['copiados'];
            $resultado['fallidos'] += (int) $res['fallidos'];
            $resultado['total'] += (int) $res['total'];
            if (!empty($res['errores']) && is_array($res['errores'])) {
                $resultado['errores'] = array_merge($resultado['errores'], $res['errores']);
            }
        } elseif (is_file($src)) {
            $resultado['total']++;
            $dir_dst = dirname($dst);
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Recursive folder creation during restore; WP_Filesystem is not initialized here.
            if (!is_dir($dir_dst) && !@mkdir($dir_dst, 0755, true)) {
                $resultado['fallidos']++;
                $resultado['errores'][] = $dst;
                continue;
            }
            if (@copy($src, $dst)) {
                $resultado['copiados']++;
            } else {
                $resultado['fallidos']++;
                $resultado['errores'][] = $dst;
            }
        }
    }
    return $resultado;
}

function vitalweb_restore_extraer_wpcontent($ruta_zip) {
    $tmp = trailingslashit(get_temp_dir()) . 'vw-restore-' . wp_generate_password(8, false, false);
    if (!wp_mkdir_p($tmp)) {
        return new WP_Error('vw_restore_tmpdir', __('A temporary folder to extract files could not be created.', 'vital-web'));
    }

    $zip = new ZipArchive();
    if (true !== $zip->open($ruta_zip)) {
        vitalweb_restore_rrmdir($tmp);
        return new WP_Error('vw_restore_zip_abierto', __('The ZIP could not be opened to restore files.', 'vital-web'));
    }

    // Extraer solo entradas bajo wp-content/
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        if (!is_array($stat) || empty($stat['name'])) {
            continue;
        }
        $nombre = str_replace('\\', '/', (string) $stat['name']);
        if (!preg_match('#(^|/)wp-content(/|$)#', $nombre)) {
            continue;
        }
        // evitar traversal
        if (strpos($nombre, '../') !== false || strpos($nombre, '..\\') !== false) {
            $zip->close();
            vitalweb_restore_rrmdir($tmp);
            return new WP_Error('vw_restore_traversal', __('The backup contains unsafe paths and was aborted.', 'vital-web'));
        }
        $zip->extractTo($tmp, array($stat['name']));
    }
    $zip->close();

    // localizar carpeta wp-content extraída
    $candidata = trailingslashit($tmp) . 'wp-content';
    if (!is_dir($candidata)) {
        // buscar un nivel dentro
        $encontrada = '';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.directory_functions_scandir -- Scanning temporary extraction directory during restore.
        $items = @scandir($tmp);
        if (is_array($items)) {
            foreach ($items as $item) {
                if ('.' === $item || '..' === $item) {
                    continue;
                }
                $p = trailingslashit($tmp) . $item . '/wp-content';
                if (is_dir($p)) {
                    $encontrada = $p;
                    break;
                }
            }
        }
        $candidata = $encontrada;
    }
    if (!$candidata || !is_dir($candidata)) {
        vitalweb_restore_rrmdir($tmp);
        return new WP_Error('vw_restore_wpcontent', __('The wp-content folder was not found inside the ZIP.', 'vital-web'));
    }

    $res = vitalweb_restore_copiar_directorio($candidata, WP_CONTENT_DIR);
    vitalweb_restore_rrmdir($tmp);
    return $res;
}

function vitalweb_restore_rrmdir($dir) {
    if (!is_dir($dir)) {
        return;
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.directory_functions_scandir -- Recursive removal of temporary restore directory.
    $items = @scandir($dir);
    if (!is_array($items)) {
        return;
    }
    foreach ($items as $item) {
        if ('.' === $item || '..' === $item) {
            continue;
        }
        $ruta = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($ruta)) {
            vitalweb_restore_rrmdir($ruta);
        } else {
            vitalweb_backup_borrar_archivo($ruta);
        }
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removing temporary restore directory; WP_Filesystem not initialized for temp paths.
    @rmdir($dir);
}

function vitalweb_restaurar_backup($archivo) {
    $inicio = microtime(true);

    $resuelta = vitalweb_restore_resolver_ruta($archivo);
    if (is_wp_error($resuelta)) {
        /* translators: %s: value. */
        vitalweb_restore_registrar('rojo', sprintf(__('Restore aborted (validation): %s', 'vital-web'), $resuelta->get_error_message()));
        return $resuelta;
    }
    $nombre = $resuelta['nombre'];
    $ruta_zip = $resuelta['ruta'];

    $validacion = vitalweb_restore_validar_zip($ruta_zip);
    if (is_wp_error($validacion)) {
        vitalweb_restore_registrar('rojo', 'Restauración abortada al validar "' . $nombre . '": ' . $validacion->get_error_message());
        return $validacion;
    }

    // b) copia de rescate ANTES de tocar nada (sin purgar por retención y protegiendo el archivo en restauración)
    $rescate = vitalweb_ejecutar_backup(array($nombre), true);
    if (is_wp_error($rescate)) {
        /* translators: %s: rescue backup error message. */
        $msg = sprintf(__('Restore aborted before touching anything: the rescue backup could not be created. %s', 'vital-web'), $rescate->get_error_message());
        vitalweb_restore_registrar('rojo', $msg);
        return new WP_Error('vw_restore_rescate', $msg);
    }
    $rescate_nombre = is_array($rescate) && isset($rescate['archivo']) ? $rescate['archivo'] : '(desconocido)';
    vitalweb_restore_registrar('amarillo', 'Copia de rescate creada antes de restaurar "' . $nombre . '": ' . $rescate_nombre . '.');

    // c) restaurar base de datos
    $ruta_sql_tmp = vitalweb_restore_extraer_sql($ruta_zip, $validacion['sql_entry']);
    if (is_wp_error($ruta_sql_tmp)) {
        $msg = sprintf(
            /* translators: 1: backup filename, 2: error message, 3: rescue backup filename. */
            __('Restore failed at database step (SQL extraction) while restoring "%1$s": %2$s. Rescue backup: %3$s.', 'vital-web'),
            $nombre,
            $ruta_sql_tmp->get_error_message(),
            $rescate_nombre
        );
        vitalweb_restore_registrar('rojo', $msg);
        return $ruta_sql_tmp;
    }

    $sql_res = vitalweb_restore_ejecutar_sql($ruta_sql_tmp);
    vitalweb_backup_borrar_archivo($ruta_sql_tmp);
    if (is_wp_error($sql_res)) {
        $msg = sprintf(
            /* translators: 1: backup filename, 2: error message, 3: rescue backup filename. */
            __('Restore failed at database step while executing SQL from "%1$s": %2$s. Rescue backup: %3$s.', 'vital-web'),
            $nombre,
            $sql_res->get_error_message(),
            $rescate_nombre
        );
        vitalweb_restore_registrar('rojo', $msg);
        return new WP_Error('vw_restore_db', $msg);
    }

    $sentencias_sql = is_array($sql_res) && isset($sql_res['sentencias']) ? (int) $sql_res['sentencias'] : (int) $sql_res;
    $omitidas_sql = is_array($sql_res) && isset($sql_res['omitidas']) ? (int) $sql_res['omitidas'] : 0;

    $sentencias_tablas_sql = isset($sql_res['sentencias_tablas']) ? (int) $sql_res['sentencias_tablas'] : 0;

    if (0 === $sentencias_tablas_sql) {
        $msg = sprintf(
            /* translators: 1: backup filename, 2: skipped statements count, 3: rescue backup filename. */
            __('Restore aborted before touching files: no SQL statements matching this site prefix were executed from "%1$s" (%2$d statements skipped due to other prefixes or disallowed syntax). Rescue backup: %3$s.', 'vital-web'),
            $nombre,
            $omitidas_sql,
            $rescate_nombre
        );
        vitalweb_restore_registrar('rojo', $msg);
        return new WP_Error('vw_restore_prefix_mismatch', $msg);
    }

    // d) restaurar archivos
    $arch_res = vitalweb_restore_extraer_wpcontent($ruta_zip);
    if (is_wp_error($arch_res)) {
        $msg = sprintf(
            /* translators: 1: backup filename, 2: error message, 3: rescue backup filename. */
            __('Restore failed at files step (wp-content) while restoring "%1$s": %2$s. The database may have been restored. Rescue backup: %3$s.', 'vital-web'),
            $nombre,
            $arch_res->get_error_message(),
            $rescate_nombre
        );
        vitalweb_restore_registrar('rojo', $msg);
        return new WP_Error('vw_restore_files', $msg);
    }

    $copiados = isset($arch_res['copiados']) ? (int) $arch_res['copiados'] : 0;
    $fallidos = isset($arch_res['fallidos']) ? (int) $arch_res['fallidos'] : 0;
    $total_arch = isset($arch_res['total']) ? (int) $arch_res['total'] : ($copiados + $fallidos);
    $errores_lista = (!empty($arch_res['errores']) && is_array($arch_res['errores'])) ? $arch_res['errores'] : array();
    $errores_muestra = array_slice($errores_lista, 0, 10);
    $detalle_fallos = '';
    if ($fallidos > 0) {
        $detalle_fallos = ' Archivos con error (' . $fallidos . '): ' . implode(', ', $errores_muestra);
        if (count($errores_lista) > 10) {
            $detalle_fallos .= ' ... (+' . (count($errores_lista) - 10) . ' más)';
        }
    }

    $duracion = round(microtime(true) - $inicio, 2);
    $estado = ($fallidos > 0) ? 'rojo' : 'verde';
    $msg = sprintf(
        /* translators: 1: backup filename, 2: executed SQL statements, 3: copied files, 4: total files, 5: failed files, 6: skipped SQL statements. */
        __('Restore finished from "%1$s". Database: OK (%2$d statements, %6$d skipped). Files restored: %3$d of %4$d copied, %5$d failed.', 'vital-web'),
        $nombre,
        $sentencias_sql,
        $copiados,
        $total_arch,
        $fallidos,
        $omitidas_sql
    );
    if ($detalle_fallos !== '') {
        $msg .= $detalle_fallos;
    }
    vitalweb_restore_registrar('amarillo', 'Copia de rescate creada antes de restaurar "' . $nombre . '": ' . $rescate_nombre . ' (registro restaurado tras importar BD).');
    vitalweb_restore_registrar($estado, $msg);

    if ($fallidos > 0) {
        return new WP_Error('vw_restore_files_partial', $msg, $arch_res);
    }

    return array(
        'archivo'    => $nombre,
        'sentencias' => $sentencias_sql,
        'omitidas'   => $omitidas_sql,
        'copiados'   => $copiados,
        'fallidos'   => $fallidos,
        'errores'    => $errores_lista,
        'rescate'    => $rescate_nombre,
        'duracion'   => $duracion,
    );
}

/* ---- Handler admin-post ---- */

function vitalweb_backup_accion_restaurar() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission.', 'vital-web'));
    }
    $nombre = isset($_POST['archivo']) ? sanitize_file_name(wp_unslash($_POST['archivo'])) : '';
    check_admin_referer('vitalweb_backup_restaurar_' . $nombre);

    $confirm = isset($_POST['vw_confirm_restore']) ? sanitize_text_field(wp_unslash($_POST['vw_confirm_restore'])) : '';
    if ('RESTAURAR' !== $confirm) {
        $url = add_query_arg(array('page' => 'vital-web', 'vw_backup_msg' => 'confirmar', 'vw_restore_file' => $nombre), admin_url('admin.php'));
        wp_safe_redirect($url);
        exit;
    }

    $res = vitalweb_restaurar_backup($nombre);
    if (is_wp_error($res)) {
        $url = add_query_arg(array('page' => 'vital-web', 'vw_backup_msg' => 'restore_error', 'vw_restore_err' => rawurlencode($res->get_error_message())), admin_url('admin.php'));
        wp_safe_redirect($url);
        exit;
    }

    $copiados = isset($res['copiados']) ? (int) $res['copiados'] : 0;
    $fallidos = isset($res['fallidos']) ? (int) $res['fallidos'] : 0;
    $omitidas = isset($res['omitidas']) ? (int) $res['omitidas'] : 0;
    $total = $copiados + $fallidos;
    $resumen = 'BD OK (' . (isset($res['sentencias']) ? (int) $res['sentencias'] : 0) . ' sentencias, ' . $omitidas . ' omitidas). Archivos: ' . $copiados . '/' . $total . ' copiados';
    if ($fallidos > 0) {
        $resumen .= ', ' . $fallidos . ' fallaron';
    }
    $url = add_query_arg(array('page' => 'vital-web', 'vw_backup_msg' => ($fallidos > 0 ? 'restaurada_parcial' : 'restaurada'), 'vw_restore_sum' => rawurlencode($resumen)), admin_url('admin.php'));
    wp_safe_redirect($url);
    exit;
}
add_action('admin_post_vitalweb_backup_restaurar', 'vitalweb_backup_accion_restaurar');