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
        return new WP_Error('vw_restore_nombre', 'El nombre de la copia no es válido.');
    }
    $dir_info = vitalweb_backup_directorio();
    if (is_wp_error($dir_info)) {
        return $dir_info;
    }
    $ruta = trailingslashit($dir_info['path']) . $nombre;
    $real_dir = realpath($dir_info['path']);
    $real_file = realpath($ruta);
    if (!$real_dir || !$real_file || strpos($real_file, $real_dir) !== 0 || !is_file($real_file)) {
        return new WP_Error('vw_restore_noexiste', 'La copia solicitada no existe en la carpeta propia del plugin.');
    }
    return array('nombre' => $nombre, 'ruta' => $real_file, 'dir' => $real_dir);
}

function vitalweb_restore_validar_zip($ruta_zip) {
    if (!class_exists('ZipArchive')) {
        return new WP_Error('vw_restore_zip', 'La extensión ZipArchive no está disponible en este servidor.');
    }
    if (!is_file($ruta_zip) || !is_readable($ruta_zip)) {
        return new WP_Error('vw_restore_lectura', 'El archivo ZIP no existe o no se puede leer.');
    }
    $zip = new ZipArchive();
    $abierto = $zip->open($ruta_zip);
    if (true !== $abierto) {
        return new WP_Error('vw_restore_zip_abierto', 'El archivo ZIP está dañado o no se puede abrir.');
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
        return new WP_Error('vw_restore_sin_sql', 'La copia no contiene un archivo .sql válido dentro de database/.');
    }
    if (!$tiene_wp_content) {
        return new WP_Error('vw_restore_sin_wpcontent', 'La copia no contiene la carpeta wp-content.');
    }
    return array('sql_entry' => $sql_entry);
}
function vitalweb_restore_extraer_sql($ruta_zip, $sql_entry) {
    $zip = new ZipArchive();
    if (true !== $zip->open($ruta_zip)) {
        return new WP_Error('vw_restore_zip_abierto', 'No se pudo abrir el ZIP para extraer el SQL.');
    }
    $contenido = $zip->getFromName($sql_entry);
    $zip->close();
    if (false === $contenido || '' === trim($contenido)) {
        return new WP_Error('vw_restore_sql_vacio', 'El archivo SQL de la copia está vacío o no se pudo leer.');
    }
    $tmp = wp_tempnam('vw-restore-');
    if (!$tmp) {
        return new WP_Error('vw_restore_tmp', 'No se pudo crear un archivo temporal para el SQL.');
    }
    $escrito = @file_put_contents($tmp, $contenido); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
    if (false === $escrito) {
        @unlink($tmp);
        return new WP_Error('vw_restore_tmp_write', 'No se pudo escribir el SQL temporal.');
    }
    return $tmp;
}

function vitalweb_restore_ejecutar_sql($ruta_sql) {
    global $wpdb;

    $fh = @fopen($ruta_sql, 'rb');
    if (!$fh) {
        return new WP_Error('vw_restore_sql_open', 'No se pudo abrir el SQL extraído para restaurar la base de datos.');
    }

    $wpdb->query('SET FOREIGN_KEY_CHECKS=0');
    $buffer = '';
    $sentencias = 0;
    $errores = array();
    $dentro_string = false;
    $escape = false;
    $string_char = '';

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
                if ('' === $sql) {
                    continue;
                }
                $sentencias++;
                $resultado = $wpdb->query($sql); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                if (false === $resultado && !empty($wpdb->last_error)) {
                    $errores[] = 'Sentencia ' . $sentencias . ': ' . $wpdb->last_error;
                    // continuar para intentar completar; se reporta al final
                    if (count($errores) >= 10) {
                        $errores[] = 'Se detiene el detalle tras 10 errores.';
                        fclose($fh);
                        $wpdb->query('SET FOREIGN_KEY_CHECKS=1');
                        return new WP_Error('vw_restore_sql_ejec', 'Errores al ejecutar el SQL de restauración. ' . implode(' | ', $errores));
                    }
                }
            }
        }
    }

    // sentencia final sin ; 
    $sql = trim($buffer);
    if ('' !== $sql) {
        $sentencias++;
        $resultado = $wpdb->query($sql); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        if (false === $resultado && !empty($wpdb->last_error)) {
            $errores[] = 'Sentencia ' . $sentencias . ': ' . $wpdb->last_error;
        }
    }

    fclose($fh);
    $wpdb->query('SET FOREIGN_KEY_CHECKS=1');

    if (!empty($errores)) {
        return new WP_Error('vw_restore_sql_ejec', 'La restauración de la base de datos terminó con errores. ' . implode(' | ', $errores));
    }

    return $sentencias;
}
function vitalweb_restore_copiar_directorio($origen, $destino) {
    $origen = rtrim($origen, '/\\');
    $destino = rtrim($destino, '/\\');
    if (!is_dir($destino) && !@mkdir($destino, 0755, true)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
        return new WP_Error('vw_restore_mkdir', 'No se pudo crear la carpeta: ' . $destino);
    }
    $items = @scandir($origen);
    if (!is_array($items)) {
        return new WP_Error('vw_restore_scan', 'No se pudo leer la carpeta: ' . $origen);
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
        } elseif (is_file($src)) {
            $dir_dst = dirname($dst);
            if (!is_dir($dir_dst) && !@mkdir($dir_dst, 0755, true)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
                return new WP_Error('vw_restore_mkdir', 'No se pudo crear la carpeta: ' . $dir_dst);
            }
            if (!@copy($src, $dst)) {
                return new WP_Error('vw_restore_copy', 'No se pudo copiar el archivo: ' . $dst);
            }
        }
    }
    return true;
}

function vitalweb_restore_extraer_wpcontent($ruta_zip) {
    $tmp = trailingslashit(get_temp_dir()) . 'vw-restore-' . wp_generate_password(8, false, false);
    if (!wp_mkdir_p($tmp)) {
        return new WP_Error('vw_restore_tmpdir', 'No se pudo crear la carpeta temporal para extraer archivos.');
    }

    $zip = new ZipArchive();
    if (true !== $zip->open($ruta_zip)) {
        vitalweb_restore_rrmdir($tmp);
        return new WP_Error('vw_restore_zip_abierto', 'No se pudo abrir el ZIP para restaurar archivos.');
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
            return new WP_Error('vw_restore_traversal', 'La copia contiene rutas no seguras y se ha abortado.');
        }
        $zip->extractTo($tmp, array($stat['name']));
    }
    $zip->close();

    // localizar carpeta wp-content extraída
    $candidata = trailingslashit($tmp) . 'wp-content';
    if (!is_dir($candidata)) {
        // buscar un nivel dentro
        $encontrada = '';
        $items = @scandir($tmp);
        if (is_array($items)) {
            foreach ($items as $item) {
                if ('.' === $item || '..' === $item) continue;
                $p = trailingslashit($tmp) . $item . '/wp-content';
                if (is_dir($p)) { $encontrada = $p; break; }
            }
        }
        $candidata = $encontrada;
    }
    if (!$candidata || !is_dir($candidata)) {
        vitalweb_restore_rrmdir($tmp);
        return new WP_Error('vw_restore_wpcontent', 'No se encontró la carpeta wp-content dentro del ZIP.');
    }

    $res = vitalweb_restore_copiar_directorio($candidata, WP_CONTENT_DIR);
    vitalweb_restore_rrmdir($tmp);
    return $res;
}

function vitalweb_restore_rrmdir($dir) {
    if (!is_dir($dir)) {
        return;
    }
    $items = @scandir($dir);
    if (!is_array($items)) {
        return;
    }
    foreach ($items as $item) {
        if ('.' === $item || '..' === $item) continue;
        $ruta = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($ruta)) {
            vitalweb_restore_rrmdir($ruta);
        } else {
            @unlink($ruta);
        }
    }
    @rmdir($dir);
}
function vitalweb_restaurar_backup($archivo) {
    $inicio = microtime(true);

    $resuelta = vitalweb_restore_resolver_ruta($archivo);
    if (is_wp_error($resuelta)) {
        vitalweb_restore_registrar('rojo', 'Restauración abortada (validación): ' . $resuelta->get_error_message());
        return $resuelta;
    }
    $nombre = $resuelta['nombre'];
    $ruta_zip = $resuelta['ruta'];

    $validacion = vitalweb_restore_validar_zip($ruta_zip);
    if (is_wp_error($validacion)) {
        vitalweb_restore_registrar('rojo', 'Restauración abortada al validar "' . $nombre . '": ' . $validacion->get_error_message());
        return $validacion;
    }

    // b) copia de rescate ANTES de tocar nada
    $rescate = vitalweb_ejecutar_backup();
    if (is_wp_error($rescate)) {
        $msg = 'Restauración abortada antes de tocar nada: no se pudo crear la copia de rescate. ' . $rescate->get_error_message();
        vitalweb_restore_registrar('rojo', $msg);
        return new WP_Error('vw_restore_rescate', $msg);
    }
    $rescate_nombre = is_array($rescate) && isset($rescate['archivo']) ? $rescate['archivo'] : '(desconocido)';
    vitalweb_restore_registrar('amarillo', 'Copia de rescate creada antes de restaurar "' . $nombre . '": ' . $rescate_nombre . '.');

    // c) restaurar base de datos
    $ruta_sql_tmp = vitalweb_restore_extraer_sql($ruta_zip, $validacion['sql_entry']);
    if (is_wp_error($ruta_sql_tmp)) {
        $msg = 'Restauración falló en el paso de base de datos (extracción SQL) al restaurar "' . $nombre . '": ' . $ruta_sql_tmp->get_error_message() . '. No se modificó la base de datos ni los archivos.';
        vitalweb_restore_registrar('rojo', $msg);
        return $ruta_sql_tmp;
    }

    $sql_res = vitalweb_restore_ejecutar_sql($ruta_sql_tmp);
    @unlink($ruta_sql_tmp);
    if (is_wp_error($sql_res)) {
        $msg = 'Restauración falló en el paso de base de datos al ejecutar el SQL de "' . $nombre . '": ' . $sql_res->get_error_message() . '. La base de datos puede haber quedado parcialmente restaurada; los archivos NO se tocaron. Usa la copia de rescate: ' . $rescate_nombre . '.';
        vitalweb_restore_registrar('rojo', $msg);
        return new WP_Error('vw_restore_db', $msg);
    }

    // d) restaurar archivos
    $arch_res = vitalweb_restore_extraer_wpcontent($ruta_zip);
    if (is_wp_error($arch_res)) {
        $msg = 'Restauraci?n fall? en el paso de archivos (wp-content) al restaurar "' . $nombre . '": ' . $arch_res->get_error_message() . '. La base de datos YA fue restaurada desde la copia; los archivos pueden estar incompletos. Usa la copia de rescate: ' . $rescate_nombre . '.';
        vitalweb_restore_registrar('rojo', $msg);
        return new WP_Error('vw_restore_files', $msg);
    }

    $copiados = isset($arch_res['copiados']) ? (int) $arch_res['copiados'] : 0;
    $fallidos = isset($arch_res['fallidos']) ? (int) $arch_res['fallidos'] : 0;
    $total_arch = $copiados + $fallidos;
    $errores_lista = (!empty($arch_res['errores']) && is_array($arch_res['errores'])) ? $arch_res['errores'] : array();
    $errores_muestra = array_slice($errores_lista, 0, 10);
    $detalle_fallos = '';
    if ($fallidos > 0) {
        $detalle_fallos = ' Archivos con error (' . $fallidos . '): ' . implode(', ', $errores_muestra);
        if (count($errores_lista) > 10) {
            $detalle_fallos .= ' ... (+' . (count($errores_lista) - 10) . ' m?s)';
        }
    }

    $duracion = round(microtime(true) - $inicio, 2);
    $estado = ($fallidos > 0) ? 'amarillo' : 'verde';
    $msg = 'Restauraci?n finalizada desde "' . $nombre . '". Base de datos: OK (' . (int) $sql_res . ' sentencias). Archivos: ' . $copiados . ' de ' . $total_arch . ' copiados, ' . $fallidos . ' fallaron.' . $detalle_fallos . ' Copia de rescate previa: ' . $rescate_nombre . '. Duraci?n: ' . $duracion . ' s.';
    vitalweb_restore_registrar('amarillo', 'Copia de rescate creada antes de restaurar "' . $nombre . '": ' . $rescate_nombre . ' (registro restaurado tras importar BD).');
    vitalweb_restore_registrar($estado, $msg);

    return array(
        'archivo' => $nombre,
        'sentencias' => (int) $sql_res,
        'copiados' => $copiados,
        'fallidos' => $fallidos,
        'errores' => $errores_lista,
        'rescate' => $rescate_nombre,
        'duracion' => $duracion,
    );
}

/* ---- Handler admin-post ---- */

function vitalweb_backup_accion_restaurar() {
    if (!current_user_can('manage_options')) {
        wp_die('No tienes permisos.');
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
    $total = $copiados + $fallidos;
    $resumen = 'BD OK (' . (isset($res['sentencias']) ? (int) $res['sentencias'] : 0) . ' sentencias). Archivos: ' . $copiados . '/' . $total . ' copiados';
    if ($fallidos > 0) {
        $resumen .= ', ' . $fallidos . ' fallaron';
    }
    $url = add_query_arg(array('page' => 'vital-web', 'vw_backup_msg' => ($fallidos > 0 ? 'restaurada_parcial' : 'restaurada'), 'vw_restore_sum' => rawurlencode($resumen)), admin_url('admin.php'));
    wp_safe_redirect($url);
    exit;
}
add_action('admin_post_vitalweb_backup_restaurar', 'vitalweb_backup_accion_restaurar');
