<?php

if (!defined('ABSPATH')) {
    exit;
}

function rutinawp_restore_registrar($estado, $mensaje) {
    if (function_exists('rutinawp_bitacora_insertar')) {
        rutinawp_bitacora_insertar('restauracion', $estado, $mensaje, current_time('mysql'));
    }
}

function rutinawp_restore_resolver_ruta($archivo) {
    $nombre = sanitize_file_name((string) $archivo);
    if (!function_exists('rutinawp_backup_es_nombre_valido') || !rutinawp_backup_es_nombre_valido($nombre)) {
        return new WP_Error('vw_restore_nombre', __('The backup name is not valid.', 'rutinawp'));
    }
    $dir_info = rutinawp_backup_directorio();
    if (is_wp_error($dir_info)) {
        return $dir_info;
    }
    $ruta = trailingslashit($dir_info['path']) . $nombre;
    $real_dir = realpath($dir_info['path']);
    $real_file = realpath($ruta);
    if (!$real_dir || !$real_file || strpos($real_file, $real_dir) !== 0 || !is_file($real_file)) {
        return new WP_Error('vw_restore_noexiste', __('The requested backup does not exist in the plugin folder.', 'rutinawp'));
    }
    return array('nombre' => $nombre, 'ruta' => $real_file, 'dir' => $real_dir);
}

function rutinawp_restore_validar_zip($ruta_zip) {
    if (!class_exists('ZipArchive')) {
        return new WP_Error('vw_restore_zip', __('The ZipArchive extension is not available on this server.', 'rutinawp'));
    }
    if (!is_file($ruta_zip) || !is_readable($ruta_zip)) {
        return new WP_Error('vw_restore_lectura', __('The ZIP file does not exist or cannot be read.', 'rutinawp'));
    }
    $zip = new ZipArchive();
    $abierto = $zip->open($ruta_zip);
    if (true !== $abierto) {
        return new WP_Error('vw_restore_zip_abierto', __('The ZIP file is damaged or cannot be opened.', 'rutinawp'));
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
        return new WP_Error('vw_restore_sin_sql', __('The backup does not contain a valid .sql file inside database/.', 'rutinawp'));
    }
    if (!$tiene_wp_content) {
        return new WP_Error('vw_restore_sin_wpcontent', __('The backup does not contain the wp-content folder.', 'rutinawp'));
    }
    return array('sql_entry' => $sql_entry);
}

function rutinawp_restore_extraer_sql($ruta_zip, $sql_entry) {
    $zip = new ZipArchive();
    if (true !== $zip->open($ruta_zip)) {
        return new WP_Error('vw_restore_zip_abierto', __('The ZIP could not be opened to extract the SQL.', 'rutinawp'));
    }
    $contenido = $zip->getFromName($sql_entry);
    $zip->close();
    if (false === $contenido || '' === trim($contenido)) {
        return new WP_Error('vw_restore_sql_vacio', __('The backup SQL file is empty or could not be read.', 'rutinawp'));
    }
    $tmp = trailingslashit(get_temp_dir()) . 'vw-restore-' . wp_generate_password(12, false, false) . '.sql';
    if (!is_dir(get_temp_dir())) {
        return new WP_Error('vw_restore_tmp', __('A temporary file for the SQL could not be created.', 'rutinawp'));
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing extracted SQL to a temp file for streaming execution; WP_Filesystem not reliable in this context.
    $escrito = @file_put_contents($tmp, $contenido);
    if (false === $escrito) {
        rutinawp_backup_borrar_archivo($tmp);
        return new WP_Error('vw_restore_tmp_write', __('The temporary SQL file could not be written.', 'rutinawp'));
    }
    return $tmp;
}

function rutinawp_restore_normalizar_tabla($tabla) {
    return trim((string) $tabla, "`\" \t\n\r\0\x0B");
}

function rutinawp_restore_tablas_sitio() {
    global $wpdb;

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reading exact table names of the current site for the restore whitelist.
    $todas = $wpdb->get_col('SHOW TABLES');
    if (!is_array($todas)) {
        return array();
    }

    $prefijos_otros = array();
    if (function_exists('is_multisite') && is_multisite() && isset($wpdb->blogs)) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Core multisite blogs table name from $wpdb.
        $blogs = $wpdb->get_col("SELECT blog_id FROM `{$wpdb->blogs}`");
        if (is_array($blogs)) {
            foreach ($blogs as $blog_id) {
                $prefijo = $wpdb->get_blog_prefix((int) $blog_id);
                if ($prefijo !== $wpdb->prefix) {
                    $prefijos_otros[] = $prefijo;
                }
            }
        }
    }

    $todos_prefijos = array_merge(array($wpdb->prefix), $prefijos_otros);
    usort($todos_prefijos, function ($a, $b) {
        return strlen($b) - strlen($a);
    });

    $propias = array();
    foreach ($todas as $tabla) {
        $tabla = (string) $tabla;
        foreach ($todos_prefijos as $prefijo) {
            if ('' !== $prefijo && strpos($tabla, $prefijo) === 0) {
                if ($prefijo === $wpdb->prefix) {
                    $propias[$tabla] = true;
                }
                break;
            }
        }
    }
    return array_keys($propias);
}

function rutinawp_restore_tabla_permitida($tabla, $permitidas) {
    $tabla = rutinawp_restore_normalizar_tabla($tabla);
    return '' !== $tabla && in_array($tabla, $permitidas, true);
}

function rutinawp_restore_tablas_en_sentencia($sql) {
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

function rutinawp_restore_sentencia_permitida($sql, $permitidas) {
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

    $tablas = rutinawp_restore_tablas_en_sentencia($sql);
    if (is_array($tablas)) {
        if (empty($tablas)) {
            return true;
        }
        if (count($tablas) === 1 && '__vw_unlock__' === $tablas[0]) {
            return true;
        }
        foreach ($tablas as $tabla) {
            if (!rutinawp_restore_tabla_permitida($tabla, $permitidas)) {
                return false;
            }
        }
        return true;
    }

    // Statements that don't reference site tables are not executed.
    return false;
}

function rutinawp_restore_recorrer_sql($ruta_sql, $callback) {
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming read of potentially large SQL dump; WP_Filesystem has no streaming API.
    $fh = @fopen($ruta_sql, 'rb');
    if (!$fh) {
        return false;
    }

    $buffer = '';
    $dentro_string = false;
    $escape = false;
    $string_char = '';
    $dentro_bloque = false;

    while (!feof($fh)) {
        $linea = fgets($fh);
        if (false === $linea) {
            break;
        }
        $trim = ltrim($linea);
        if (!$dentro_string && !$dentro_bloque && ('' === $trim || 0 === strpos($trim, '--') || 0 === strpos($trim, '#'))) {
            if ('' !== $buffer) {
                $buffer .= "\n";
            }
            continue;
        }

        $len = strlen($linea);
        for ($i = 0; $i < $len; $i++) {
            $ch = $linea[$i];
            $siguiente = ($i + 1 < $len) ? $linea[$i + 1] : '';
            if ($dentro_bloque) {
                if ('*' === $ch && '/' === $siguiente) {
                    $dentro_bloque = false;
                    $i++;
                    $buffer .= ' ';
                }
                continue;
            }
            if ($dentro_string) {
                $buffer .= $ch;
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
                $buffer .= $ch;
                continue;
            }
            if ('/' === $ch && '*' === $siguiente) {
                $dentro_bloque = true;
                $i++;
                $buffer .= ' ';
                continue;
            }
            if ('#' === $ch || ('-' === $ch && '-' === $siguiente && ($i + 2 >= $len || ctype_space($linea[$i + 2])))) {
                break;
            }
            if (';' === $ch) {
                $sql = trim($buffer);
                $buffer = '';
                if ('' !== $sql) {
                    $res = $callback($sql);
                    if (is_wp_error($res)) {
                        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with streaming fopen above.
                        fclose($fh);
                        return $res;
                    }
                }
                continue;
            }
            $buffer .= $ch;
        }
        if ('' !== $buffer) {
            $buffer .= "\n";
        }
    }

    $sql = trim($buffer);
    if ('' !== $sql) {
        $res = $callback($sql);
        if (is_wp_error($res)) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with streaming fopen above.
            fclose($fh);
            return $res;
        }
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with streaming fopen above.
    fclose($fh);
    return true;
}

function rutinawp_restore_ejecutar_sql($ruta_sql) {
    global $wpdb;

    $tablas_dump = array();
    $lector = rutinawp_restore_recorrer_sql($ruta_sql, function ($sql) use (&$tablas_dump) {
        $tablas = rutinawp_restore_tablas_en_sentencia($sql);
        if (is_array($tablas)) {
            foreach ($tablas as $tabla) {
                if ('__vw_unlock__' !== $tabla) {
                    $tablas_dump[rutinawp_restore_normalizar_tabla($tabla)] = true;
                }
            }
        }
        return null;
    });
    if (true !== $lector) {
        return new WP_Error('vw_restore_sql_open', __('The extracted SQL could not be opened to restore the database.', 'rutinawp'));
    }

    $permitidas = array_values(array_intersect(array_keys($tablas_dump), rutinawp_restore_tablas_sitio()));

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Session-level SQL setting required for restore.
    $wpdb->query('SET FOREIGN_KEY_CHECKS=0');
    $sentencias = 0;
    $sentencias_tablas = 0;
    $omitidas = 0;
    $errores = array();

    $ejecutar = function ($sql) use (&$wpdb, &$sentencias, &$sentencias_tablas, &$omitidas, &$errores, $permitidas) {
        $sql = trim($sql);
        if ('' === $sql) {
            return null;
        }
        if (!rutinawp_restore_sentencia_permitida($sql, $permitidas)) {
            $omitidas++;
            return null;
        }
        $sentencias++;
        $tablas = rutinawp_restore_tablas_en_sentencia($sql);
        // UNLOCK TABLES returns a marker, not a real table.
        if (!empty($tablas) && array('__vw_unlock__') !== $tablas) {
            $sentencias_tablas++;
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Replaying statements from a trusted backup SQL dump; cannot be parameterized.
        $resultado = $wpdb->query($sql);
        if (false === $resultado && !empty($wpdb->last_error)) {
            /* translators: %d: SQL statement number. */
            $errores[] = sprintf(__('Statement %d', 'rutinawp'), $sentencias) . ': ' . $wpdb->last_error;
            if (count($errores) >= 10) {
                $errores[] = __('Stopping error details after 10 errors.', 'rutinawp');
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Session-level SQL setting required for restore.
                $wpdb->query('SET FOREIGN_KEY_CHECKS=1');
                /* translators: %s: SQL error details. */
                return new WP_Error('vw_restore_sql_ejec', sprintf(__('Errors while executing restore SQL: %s', 'rutinawp'), implode(' | ', array_slice($errores, 0, 3))));
            }
        }
        return null;
    };

    $res = rutinawp_restore_recorrer_sql($ruta_sql, $ejecutar);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Session-level SQL setting required for restore.
    $wpdb->query('SET FOREIGN_KEY_CHECKS=1');
    if (is_wp_error($res)) {
        return $res;
    }
    if (true !== $res) {
        return new WP_Error('vw_restore_sql_open', __('The extracted SQL could not be opened to restore the database.', 'rutinawp'));
    }

    if (!empty($errores)) {
        /* translators: 1: executed statements count, 2: SQL error details. */
        return new WP_Error('vw_restore_sql_ejec', sprintf(__('Database restore finished with errors. Statements executed: %1$d. %2$s', 'rutinawp'), $sentencias, implode(' | ', array_slice($errores, 0, 3))));
    }

    return array(
        'sentencias'        => $sentencias,
        'sentencias_tablas' => $sentencias_tablas,
        'omitidas'          => $omitidas,
    );
}

function rutinawp_restore_copiar_directorio($origen, $destino) {
    $origen = rtrim($origen, '/\\');
    $destino = rtrim($destino, '/\\');
    $resultado = array('copiados' => 0, 'fallidos' => 0, 'total' => 0, 'errores' => array());
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Recursive folder creation during restore; WP_Filesystem is not initialized here.
    if (!is_dir($destino) && !@mkdir($destino, 0755, true)) {
        /* translators: %s: directory path. */
        return new WP_Error('vw_restore_mkdir', sprintf(__('Folder could not be created: %s', 'rutinawp'), $destino));
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.directory_functions_scandir -- Recursive directory copy during restore.
    $items = @scandir($origen);
    if (!is_array($items)) {
        /* translators: %s: directory path. */
        return new WP_Error('vw_restore_scan', sprintf(__('Folder could not be read: %s', 'rutinawp'), $origen));
    }
    foreach ($items as $item) {
        if ('.' === $item || '..' === $item) {
            continue;
        }
        $src = $origen . DIRECTORY_SEPARATOR . $item;
        $dst = $destino . DIRECTORY_SEPARATOR . $item;
        if (is_dir($src)) {
            $res = rutinawp_restore_copiar_directorio($src, $dst);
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

function rutinawp_restore_extraer_wpcontent($ruta_zip) {
    $tmp = trailingslashit(get_temp_dir()) . 'vw-restore-' . wp_generate_password(8, false, false);
    if (!wp_mkdir_p($tmp)) {
        return new WP_Error('vw_restore_tmpdir', __('A temporary folder to extract files could not be created.', 'rutinawp'));
    }
    if (!rutinawp_backup_proteger_directorio($tmp)) {
        rutinawp_restore_rrmdir($tmp);
        return new WP_Error('vw_restore_tmpdir_protect', __('The temporary folder to extract files could not be protected.', 'rutinawp'));
    }

    $zip = new ZipArchive();
    if (true !== $zip->open($ruta_zip)) {
        rutinawp_restore_rrmdir($tmp);
        return new WP_Error('vw_restore_zip_abierto', __('The ZIP could not be opened to restore files.', 'rutinawp'));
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
            rutinawp_restore_rrmdir($tmp);
            return new WP_Error('vw_restore_traversal', __('The backup contains unsafe paths and was aborted.', 'rutinawp'));
        }
        if (false === $zip->extractTo($tmp, array($stat['name']))) {
            $zip->close();
            rutinawp_restore_rrmdir($tmp);
            return new WP_Error('vw_restore_extract', __('A file could not be extracted from the ZIP.', 'rutinawp'));
        }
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
        rutinawp_restore_rrmdir($tmp);
        return new WP_Error('vw_restore_wpcontent', __('The wp-content folder was not found inside the ZIP.', 'rutinawp'));
    }

    $res = rutinawp_restore_copiar_directorio($candidata, WP_CONTENT_DIR);
    rutinawp_restore_rrmdir($tmp);
    return $res;
}

function rutinawp_restore_rrmdir($dir) {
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
            rutinawp_restore_rrmdir($ruta);
        } else {
            rutinawp_backup_borrar_archivo($ruta);
        }
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removing temporary restore directory; WP_Filesystem not initialized for temp paths.
    @rmdir($dir);
}

function rutinawp_restaurar_backup($archivo) {
    $inicio = microtime(true);

    $resuelta = rutinawp_restore_resolver_ruta($archivo);
    if (is_wp_error($resuelta)) {
        /* translators: %s: value. */
        rutinawp_restore_registrar('rojo', sprintf(__('Restore aborted (validation): %s', 'rutinawp'), $resuelta->get_error_message()));
        return $resuelta;
    }
    $nombre = $resuelta['nombre'];
    $ruta_zip = $resuelta['ruta'];

    $validacion = rutinawp_restore_validar_zip($ruta_zip);
    if (is_wp_error($validacion)) {
        /* translators: 1: backup filename, 2: validation error message. */
        rutinawp_restore_registrar('rojo', sprintf(__('Restore aborted while validating "%1$s": %2$s', 'rutinawp'), $nombre, $validacion->get_error_message()));
        return $validacion;
    }

    // b) copia de rescate ANTES de tocar nada (sin purgar por retención y protegiendo el archivo en restauración)
    $rescate = rutinawp_ejecutar_backup(array($nombre), true);
    if (is_wp_error($rescate)) {
        /* translators: %s: rescue backup error message. */
        $msg = sprintf(__('Restore aborted before touching anything: the rescue backup could not be created. %s', 'rutinawp'), $rescate->get_error_message());
        rutinawp_restore_registrar('rojo', $msg);
        return new WP_Error('vw_restore_rescate', $msg);
    }
    $rescate_nombre = is_array($rescate) && isset($rescate['archivo']) ? $rescate['archivo'] : __('(unknown)', 'rutinawp');
    /* translators: 1: backup filename being restored, 2: rescue backup filename. */
    rutinawp_restore_registrar('amarillo', sprintf(__('Rescue backup created before restoring "%1$s": %2$s.', 'rutinawp'), $nombre, $rescate_nombre));

    // c) restaurar base de datos
    $ruta_sql_tmp = rutinawp_restore_extraer_sql($ruta_zip, $validacion['sql_entry']);
    if (is_wp_error($ruta_sql_tmp)) {
        $msg = sprintf(
            /* translators: 1: backup filename, 2: error message, 3: rescue backup filename. */
            __('Restore failed at database step (SQL extraction) while restoring "%1$s": %2$s. Rescue backup: %3$s.', 'rutinawp'),
            $nombre,
            $ruta_sql_tmp->get_error_message(),
            $rescate_nombre
        );
        rutinawp_restore_registrar('rojo', $msg);
        return $ruta_sql_tmp;
    }

    $sql_res = rutinawp_restore_ejecutar_sql($ruta_sql_tmp);
    rutinawp_backup_borrar_archivo($ruta_sql_tmp);
    if (is_wp_error($sql_res)) {
        $msg = sprintf(
            /* translators: 1: backup filename, 2: error message, 3: rescue backup filename. */
            __('Restore failed at database step while executing SQL from "%1$s": %2$s. Rescue backup: %3$s.', 'rutinawp'),
            $nombre,
            $sql_res->get_error_message(),
            $rescate_nombre
        );
        rutinawp_restore_registrar('rojo', $msg);
        return new WP_Error('vw_restore_db', $msg);
    }

    $sentencias_sql = is_array($sql_res) && isset($sql_res['sentencias']) ? (int) $sql_res['sentencias'] : (int) $sql_res;
    $omitidas_sql = is_array($sql_res) && isset($sql_res['omitidas']) ? (int) $sql_res['omitidas'] : 0;

    $sentencias_tablas_sql = isset($sql_res['sentencias_tablas']) ? (int) $sql_res['sentencias_tablas'] : 0;

    if (0 === $sentencias_tablas_sql) {
        $msg = sprintf(
            /* translators: 1: backup filename, 2: skipped statements count, 3: rescue backup filename. */
            __('Restore aborted before touching files: no SQL statements matching this site prefix were executed from "%1$s" (%2$d statements skipped due to other prefixes or disallowed syntax). Rescue backup: %3$s.', 'rutinawp'),
            $nombre,
            $omitidas_sql,
            $rescate_nombre
        );
        rutinawp_restore_registrar('rojo', $msg);
        return new WP_Error('vw_restore_prefix_mismatch', $msg);
    }

    // d) restaurar archivos
    $arch_res = rutinawp_restore_extraer_wpcontent($ruta_zip);
    if (is_wp_error($arch_res)) {
        $msg = sprintf(
            /* translators: 1: backup filename, 2: error message, 3: rescue backup filename. */
            __('Restore failed at files step (wp-content) while restoring "%1$s": %2$s. The database may have been restored. Rescue backup: %3$s.', 'rutinawp'),
            $nombre,
            $arch_res->get_error_message(),
            $rescate_nombre
        );
        rutinawp_restore_registrar('rojo', $msg);
        return new WP_Error('vw_restore_files', $msg);
    }

    $copiados = isset($arch_res['copiados']) ? (int) $arch_res['copiados'] : 0;
    $fallidos = isset($arch_res['fallidos']) ? (int) $arch_res['fallidos'] : 0;
    $total_arch = isset($arch_res['total']) ? (int) $arch_res['total'] : ($copiados + $fallidos);
    $errores_lista = (!empty($arch_res['errores']) && is_array($arch_res['errores'])) ? $arch_res['errores'] : array();
    $errores_muestra = array_slice($errores_lista, 0, 10);
    $detalle_fallos = '';
    if ($fallidos > 0) {
        /* translators: 1: number of files with errors, 2: list of file paths with errors. */
        $detalle_fallos = ' ' . sprintf(__('Files with errors (%1$d): %2$s', 'rutinawp'), $fallidos, implode(', ', $errores_muestra));
        if (count($errores_lista) > 10) {
            /* translators: %d: number of additional files with errors not shown. */
            $detalle_fallos .= ' ' . sprintf(__('... (+%d more)', 'rutinawp'), count($errores_lista) - 10);
        }
    }

    $duracion = round(microtime(true) - $inicio, 2);
    $estado = ($fallidos > 0) ? 'rojo' : 'verde';
    $msg = sprintf(
        /* translators: 1: backup filename, 2: executed SQL statements, 3: copied files, 4: total files, 5: failed files, 6: skipped SQL statements. */
        __('Restore finished from "%1$s". Database: OK (%2$d statements, %6$d skipped). Files restored: %3$d of %4$d copied, %5$d failed.', 'rutinawp'),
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
    /* translators: 1: backup filename being restored, 2: rescue backup filename. */
    rutinawp_restore_registrar('amarillo', sprintf(__('Rescue backup created before restoring "%1$s": %2$s (log restored after importing the database).', 'rutinawp'), $nombre, $rescate_nombre));
    rutinawp_restore_registrar($estado, $msg);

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

function rutinawp_backup_accion_restaurar() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission.', 'rutinawp'));
    }
    $nombre = isset($_POST['archivo']) ? sanitize_file_name(wp_unslash($_POST['archivo'])) : '';
    check_admin_referer('rutinawp_backup_restaurar_' . $nombre);

    $confirm = isset($_POST['vw_confirm_restore']) ? sanitize_text_field(wp_unslash($_POST['vw_confirm_restore'])) : '';
    if ('RESTAURAR' !== $confirm) {
        $url = add_query_arg(array('page' => 'rutinawp', 'vw_backup_msg' => 'confirmar', 'vw_restore_file' => $nombre), admin_url('admin.php'));
        wp_safe_redirect($url);
        exit;
    }

    $res = rutinawp_restaurar_backup($nombre);
    if (is_wp_error($res)) {
        $url = add_query_arg(array('page' => 'rutinawp', 'vw_backup_msg' => 'restore_error', 'vw_restore_err' => rawurlencode($res->get_error_message())), admin_url('admin.php'));
        wp_safe_redirect($url);
        exit;
    }

    $copiados = isset($res['copiados']) ? (int) $res['copiados'] : 0;
    $fallidos = isset($res['fallidos']) ? (int) $res['fallidos'] : 0;
    $omitidas = isset($res['omitidas']) ? (int) $res['omitidas'] : 0;
    $total = $copiados + $fallidos;
    /* translators: 1: executed SQL statements, 2: skipped SQL statements, 3: copied files, 4: total files. */
    $resumen = sprintf(__('Database OK (%1$d statements, %2$d skipped). Files: %3$d/%4$d copied', 'rutinawp'), isset($res['sentencias']) ? (int) $res['sentencias'] : 0, $omitidas, $copiados, $total);
    if ($fallidos > 0) {
        /* translators: %d: number of files that failed to restore. */
        $resumen .= sprintf(__(', %d failed', 'rutinawp'), $fallidos);
    }
    $url = add_query_arg(array('page' => 'rutinawp', 'vw_backup_msg' => ($fallidos > 0 ? 'restaurada_parcial' : 'restaurada'), 'vw_restore_sum' => rawurlencode($resumen)), admin_url('admin.php'));
    wp_safe_redirect($url);
    exit;
}
add_action('admin_post_rutinawp_backup_restaurar', 'rutinawp_backup_accion_restaurar');