<?php

if (!defined('ABSPATH')) {
    exit;
}

function rutinawp_registrar_opciones() {
    $opciones = array(
        'rutinawp_vistas_actualizaciones' => array(),
        'rutinawp_log_size'               => -1,
        'rutinawp_abandonados_cache'      => array(),
        'rutinawp_ssl_caducidad'          => 0,
    );

    foreach ($opciones as $clave => $valor) {
        add_option($clave, $valor, '', false);
    }
}
add_action('init', 'rutinawp_registrar_opciones');

function rutinawp_cargar_admin($archivo) {
    $ruta = ABSPATH . 'wp-admin/includes/' . $archivo;
    if (file_exists($ruta)) {
        require_once $ruta;
        return true;
    }
    return false;
}

function rutinawp_resultado($estado, $que_pasa, $que_tocar) {
    return array(
        'estado'    => $estado,
        'que_pasa'  => $que_pasa,
        'que_tocar' => $que_tocar,
    );
}

function rutinawp_dias_desde($marca) {
    $marca = (int) $marca;
    if ($marca <= 0) {
        return 0;
    }
    return max(0, (int) floor((time() - $marca) / DAY_IN_SECONDS));
}

function rutinawp_dias_hasta($marca) {
    return (int) floor(((int) $marca - time()) / DAY_IN_SECONDS);
}

function rutinawp_fecha_legible($marca) {
    return gmdate('d/m/Y', (int) $marca);
}

function rutinawp_bytes_legibles($bytes) {
    $unidades = array('B', 'KB', 'MB', 'GB', 'TB');
    $valor = (float) $bytes;
    $indice = 0;
    while ($valor >= 1024 && $indice < count($unidades) - 1) {
        $valor /= 1024;
        $indice++;
    }
    return number_format($valor, 1, ',', '.') . ' ' . $unidades[$indice];
}

function rutinawp_partes_version($version) {
    $partes = explode('.', (string) $version);
    return array(
        isset($partes[0]) ? (int) $partes[0] : 0,
        isset($partes[1]) ? (int) $partes[1] : 0,
        isset($partes[2]) ? (int) $partes[2] : 0,
    );
}

function rutinawp_indice_version_mayor($version) {
    $partes = rutinawp_partes_version($version);
    return $partes[0] * 100 + $partes[1];
}

function rutinawp_actualizar_vistas($claves, $prefijos) {
    $vistas = get_option('rutinawp_vistas_actualizaciones', array());
    if (!is_array($vistas)) {
        $vistas = array();
    }

    $ahora = time();
    $primera = array();

    foreach ($claves as $clave) {
        if (isset($vistas[$clave]) && is_numeric($vistas[$clave])) {
            $primera[$clave] = (int) $vistas[$clave];
        } else {
            $vistas[$clave] = $ahora;
            $primera[$clave] = $ahora;
        }
    }

    foreach (array_keys($vistas) as $clave) {
        foreach ($prefijos as $prefijo) {
            if (0 === strpos($clave, $prefijo) && !array_key_exists($clave, $primera)) {
                unset($vistas[$clave]);
                break;
            }
        }
    }

    update_option('rutinawp_vistas_actualizaciones', $vistas, false);

    return $primera;
}

function rutinawp_comprobar_wordpress() {
    if (!function_exists('get_core_updates')) {
        rutinawp_cargar_admin('update.php');
    }
    if (!function_exists('get_core_updates')) {
        return rutinawp_resultado(
            'no comprobable',
            __('Could not check the WordPress core because update information is not available.', 'rutinawp'),
            __('Check Dashboard -> Updates manually to see if a new WordPress version is available and apply it after making a full backup.', 'rutinawp')
        );
    }

    $actualizaciones = get_core_updates();
    $pendiente = null;
    if (is_array($actualizaciones)) {
        foreach ($actualizaciones as $actualizacion) {
            $respuesta = isset($actualizacion->response) ? (string) $actualizacion->response : '';
            $version = isset($actualizacion->version) ? (string) $actualizacion->version : '';
            if ('latest' !== $respuesta && '' !== $version) {
                $pendiente = $actualizacion;
                break;
            }
        }
    }

    $version_actual = function_exists('get_bloginfo') ? (string) get_bloginfo('version') : '';

    if (null === $pendiente) {
        return rutinawp_resultado(
            'verde',
            /* translators: %s: value. */
            sprintf(__('WordPress is on version %s and has no pending updates.', 'rutinawp'), $version_actual),
            __('Keep automatic core updates enabled and review this row on each log run.', 'rutinawp')
        );
    }

    $version_nueva = (string) $pendiente->version;
    $primera = rutinawp_actualizar_vistas(array('core:' . $version_nueva), array('core:'));
    $dias = rutinawp_dias_desde($primera['core:' . $version_nueva]);

    $actual = rutinawp_partes_version($version_actual);
    $nueva = rutinawp_partes_version($version_nueva);
    $es_mayor = ($nueva[0] !== $actual[0] || $nueva[1] !== $actual[1]);

    $que_pasa = sprintf(
        /* translators: %1$s: value; %2$s: value; %3$s: value; %4$d: number; %5$s: value. */
        __('WordPress %1$s has a pending update to %2$s (%3$s), first seen %4$d %5$s ago.', 'rutinawp'),
        $version_actual,
        $version_nueva,
        $es_mayor ? __('major version', 'rutinawp') : __('maintenance release', 'rutinawp'),
        $dias,
        _n('day', 'days', $dias, 'rutinawp')
    );

    if ($es_mayor || $dias > 30) {
        $motivo = $es_mayor ? __('it is a major version change', 'rutinawp') : __('it has been pending for more than 30 days', 'rutinawp');
        /* translators: %s: reason for the pending core update. */
        $que_pasa .= ' ' . sprintf(__('Reason: %s.', 'rutinawp'), $motivo);
        return rutinawp_resultado(
            'rojo',
            $que_pasa,
            /* translators: %s: value. */
            sprintf(__('Make a full backup of files and database, check plugin and theme compatibility with %s, then update core; if unsure, test on a staging copy first and verify the site afterwards.', 'rutinawp'), $version_nueva)
        );
    }

    return rutinawp_resultado(
        'amarillo',
        $que_pasa,
        __('Make a full backup and update core from Dashboard -> Updates; then verify the site and forms still work.', 'rutinawp')
    );
}

function rutinawp_comprobar_plugins_temas() {
    if (!function_exists('get_plugin_updates') || !function_exists('get_theme_updates')) {
        rutinawp_cargar_admin('update.php');
    }
    if (!function_exists('get_plugin_updates') || !function_exists('get_theme_updates')) {
        return rutinawp_resultado(
            'no comprobable',
            __('Could not check plugin and theme status because update information is not available.', 'rutinawp'),
            __('Check Dashboard -> Updates manually for pending plugins and themes, make a backup before updating, and verify the site after each update.', 'rutinawp')
        );
    }

    $pendientes = array();

    $plugin_updates = get_plugin_updates();
    if (is_array($plugin_updates)) {
        foreach ($plugin_updates as $archivo => $datos) {
            $nombre = isset($datos->Name) ? (string) $datos->Name : (string) $archivo;
            $nueva = isset($datos->update->new_version) ? (string) $datos->update->new_version : '';
            $pendientes['plugin:' . $archivo] = array(
                'nombre' => $nombre,
                'nueva'  => $nueva,
            );
        }
    }

    $theme_updates = get_theme_updates();
    if (is_array($theme_updates)) {
        foreach ($theme_updates as $hoja => $datos) {
            $nombre = is_object($datos) && isset($datos->Name) ? (string) $datos->Name : (string) $hoja;
            $update = is_object($datos) && isset($datos->update) ? $datos->update : (is_array($datos) && isset($datos['update']) ? $datos['update'] : null);
            $nueva = '';
            if (is_array($update) && isset($update['new_version'])) {
                $nueva = (string) $update['new_version'];
            } elseif (is_object($update) && isset($update->new_version)) {
                $nueva = (string) $update->new_version;
            }
            $pendientes['theme:' . $hoja] = array(
                'nombre' => $nombre,
                'nueva'  => $nueva,
            );
        }
    }

    $primera = rutinawp_actualizar_vistas(array_keys($pendientes), array('plugin:', 'theme:'));
    $total = count($pendientes);

    if (0 === $total) {
        return rutinawp_resultado(
            'verde',
            __('There are no pending plugin or theme updates.', 'rutinawp'),
            __('Keep automatic updates enabled and review changelogs before applying non-automatic updates.', 'rutinawp')
        );
    }

    $mas_antigua = '';
    $dias_max = 0;
    foreach ($pendientes as $clave => $datos) {
        $dias = rutinawp_dias_desde($primera[$clave]);
        if ($dias > $dias_max) {
            $dias_max = $dias;
            $mas_antigua = $datos['nombre'];
        }
    }

    $que_pasa = sprintf(
            /* translators: %1$d: number; %2$s: value; %3$d: number; %4$s: value; %5$s: value. */
            _n('%1$d pending update (%2$s), first seen %3$d %4$s ago%5$s.', '%1$d pending updates (%2$s), first seen %3$d %4$s ago%5$s.', $total, 'rutinawp'),
            $total,
            $mas_antigua,
            $dias_max,
            _n('day', 'days', $dias_max, 'rutinawp'),
            0 === $dias_max ? __(' (just detected)', 'rutinawp') : ''
        );

    if ($total >= 4 || $dias_max > 60) {
        return rutinawp_resultado(
            'rojo',
            $que_pasa,
            __('Review each changelog, make a full backup, and update plugins/themes one by one verifying the site after each; prioritize the ones pending the longest.', 'rutinawp')
        );
    }

    return rutinawp_resultado(
        'amarillo',
        $que_pasa,
        __('Review each pending changelog, make a full backup, and apply updates from Dashboard -> Updates, verifying the site when done.', 'rutinawp')
    );
}

function rutinawp_comprobar_plugins_abandonados() {
    if (!rutinawp_abandonados_optin_activo()) {
        return rutinawp_resultado(
            'no comprobable',
            __('Abandoned plugin check is disabled: no active plugin slugs are sent to wordpress.org.', 'rutinawp'),
            __('Enable the consent option on the RutinaWP screen if you want active plugin slugs to be sent to wordpress.org for this check.', 'rutinawp')
        );
    }

    $clave_cache = 'rutinawp_abandonados_cache';
    $hoy = gmdate('Y-m-d');
    $cache = get_option($clave_cache, array());

    if (is_array($cache) && isset($cache['dia'], $cache['resultado']) && $cache['dia'] === $hoy && is_array($cache['resultado'])) {
        return $cache['resultado'];
    }

    if (!function_exists('plugins_api')) {
        rutinawp_cargar_admin('plugin-install.php');
    }
    if (!function_exists('plugins_api')) {
        return rutinawp_resultado(
            'no comprobable',
            __('Could not query the plugin directory because PHP does not allow plugins_api.', 'rutinawp'),
            __('Manually check in Plugins -> Add New or on wordpress.org the last-updated date and "Tested up to" value for each active plugin, and replace those without maintenance.', 'rutinawp')
        );
    }
    if (!function_exists('get_plugins')) {
        rutinawp_cargar_admin('plugin.php');
    }

    $activos = get_option('active_plugins', array());
    if (!is_array($activos)) {
        $activos = array();
    }
    if (function_exists('is_multisite') && is_multisite()) {
        $red = get_site_option('active_sitewide_plugins', array());
        if (is_array($red)) {
            $activos = array_merge($activos, array_keys($red));
        }
    }

    $slugs = array();
    foreach ($activos as $archivo) {
        $slug = dirname((string) $archivo);
        if ('' !== $slug && '.' !== $slug && '/' !== $slug) {
            $slugs[$slug] = $slug;
        }
    }

    if (empty($slugs)) {
        $resultado = rutinawp_resultado(
            'verde',
            __('There are no active plugins that may be abandoned.', 'rutinawp'),
            __('If you install new plugins, check their last published date and compatibility with your WordPress version first, and keep regular backups.', 'rutinawp')
        );
        update_option($clave_cache, array('dia' => $hoy, 'senales' => array(), 'resultado' => $resultado), false);
        return $resultado;
    }

    $sin_publicacion = array();
    $wp_atrasado = array();
    $consultados = 0;
    $indice_actual = rutinawp_indice_version_mayor(get_bloginfo('version'));

    foreach ($slugs as $slug) {
        $info = plugins_api('plugin_information', array(
            'slug'   => $slug,
            'fields' => array('last_updated' => true, 'tested' => true),
        ));

        if (is_wp_error($info) || !is_object($info)) {
            continue;
        }
        $consultados++;

        $ultima = isset($info->last_updated) ? strtotime((string) $info->last_updated) : false;
        if (false !== $ultima && (time() - $ultima) > 2 * 365 * DAY_IN_SECONDS) {
            /* translators: %s: value. */
            $sin_publicacion[] = $slug . ' (' . sprintf(__('last published %s', 'rutinawp'), rutinawp_fecha_legible($ultima)) . ')';
        }

        $tested = isset($info->tested) ? (string) $info->tested : '';
        if ('' !== $tested && ($indice_actual - rutinawp_indice_version_mayor($tested)) >= 2) {
            /* translators: 1: plugin slug, 2: WordPress version tested up to. */
            $wp_atrasado[] = sprintf(__('%1$s (tested up to WP %2$s)', 'rutinawp'), $slug, $tested);
        }
    }

    $senales = array(
        'sin_publicacion' => $sin_publicacion,
        'wp_atrasado'     => $wp_atrasado,
    );

    if (0 === $consultados) {
        $resultado = rutinawp_resultado(
            'no comprobable',
            /* translators: %d: number. */
            sprintf(__('Could not query the WordPress directory for the %d active plugins.', 'rutinawp'), count($slugs)),
            __('Check the connection to wordpress.org and that PHP allows network requests; in the meantime manually review each active plugin.', 'rutinawp')
        );
    } elseif (empty($sin_publicacion) && empty($wp_atrasado)) {
        $resultado = rutinawp_resultado(
            'verde',
            /* translators: %d: number. */
            sprintf(__('Of the %d active plugins checked, none has gone more than two years without an update or is two major WordPress versions behind.', 'rutinawp'), $consultados),
            __('Keep reviewing plugin updates and replace any plugin whose author stops maintaining it.', 'rutinawp')
        );
    } else {
        $partes = array();
        if (!empty($sin_publicacion)) {
            $partes[] = __('no publication for more than two years: ', 'rutinawp') . implode(', ', $sin_publicacion);
        }
        if (!empty($wp_atrasado)) {
            $partes[] = __('two or more major WordPress versions behind: ', 'rutinawp') . implode(', ', $wp_atrasado);
        }

        $resultado = rutinawp_resultado(
            'rojo',
            /* translators: %1$d: number; %2$s: value. */
            sprintf(__('Abandonment signals detected among %1$d active plugins: %2$s.', 'rutinawp'), $consultados, implode('; ', $partes)),
            __('For each flagged plugin, find a maintained alternative or deactivate and remove it after making a backup; confirm it is not essential first and test the site after the change.', 'rutinawp')
        );
    }

    update_option($clave_cache, array('dia' => $hoy, 'senales' => $senales, 'resultado' => $resultado), false);

    return $resultado;
}

function rutinawp_comprobar_errores_php() {
    if (!function_exists('fopen') || !function_exists('fseek') || !function_exists('fread') || !function_exists('fclose') || !function_exists('filesize')) {
        return rutinawp_resultado(
            'no comprobable',
            __('Could not check the PHP error log because file-reading functions are disabled.', 'rutinawp'),
            __('Enable fopen, fseek, fread, filesize, and fclose on the hosting, or manually review the PHP error log from the server panel.', 'rutinawp')
        );
    }

    $archivo = (string) ini_get('error_log');
    if ('' === $archivo && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
        $archivo = is_string(WP_DEBUG_LOG) ? WP_DEBUG_LOG : WP_CONTENT_DIR . '/debug.log';
    }

    if ('' === $archivo || !file_exists($archivo) || !is_file($archivo) || !is_readable($archivo)) {
        return rutinawp_resultado(
            'no comprobable',
            __('Could not check the PHP error log: logging is off, the file does not exist, or it is not readable.', 'rutinawp'),
            __('Enable PHP error logging in the hosting panel using the error_log directive and make sure the file is readable so the next check only counts new errors.', 'rutinawp')
        );
    }

    $tamano_actual = @filesize($archivo);
    if (false === $tamano_actual) {
        return rutinawp_resultado(
            'no comprobable',
            __('Could not check the PHP error log because its size could not be determined.', 'rutinawp'),
            __('Check the log file permissions on the hosting and run the check again when it is readable.', 'rutinawp')
        );
    }
    $tamano_actual = (int) $tamano_actual;

    $guardado = get_option('rutinawp_log_size', -1);
    if (!is_numeric($guardado) || (int) $guardado < 0) {
        update_option('rutinawp_log_size', $tamano_actual, false);
        return rutinawp_resultado(
            'verde',
            __('First read of the PHP error log: current size taken as the baseline, with no new lines from a previous run.', 'rutinawp'),
            __('Keep the hosting error log enabled so future checks only count lines added since then.', 'rutinawp')
        );
    }

    $offset = (int) $guardado;
    if ($tamano_actual < $offset) {
        $offset = 0;
    }

    $nuevo = '';
    if ($tamano_actual > $offset) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming read of a tail segment from a potentially large PHP log; WP_Filesystem has no seek/read-range API.
        $gestor = @fopen($archivo, 'rb');
        if (!$gestor) {
            return rutinawp_resultado(
                'no comprobable',
                __('Could not check the PHP error log because the file could not be opened for reading.', 'rutinawp'),
                __('Review the log file permissions on the hosting and run the check again when it can be read.', 'rutinawp')
            );
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fseek -- Seeking to last-read offset for incremental log reading.
        @fseek($gestor, $offset);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Reading only new bytes from log.
        $leido = @fread($gestor, $tamano_actual - $offset);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with streaming fopen above.
        @fclose($gestor);
        if (!is_string($leido)) {
            return rutinawp_resultado(
                'no comprobable',
                __('Could not check the PHP error log because reading the file failed.', 'rutinawp'),
                __('Review disk space and permissions on the hosting and run the check again.', 'rutinawp')
            );
        }
        $nuevo = $leido;
    }

    update_option('rutinawp_log_size', $tamano_actual, false);

    $lineas = ('' === $nuevo) ? 0 : substr_count($nuevo, "\n");
    if ($lineas > 0 && "\n" !== substr($nuevo, -1)) {
        $lineas++;
    }
    $hay_fatal = (false !== stripos($nuevo, 'Fatal'));

    if ($hay_fatal) {
        return rutinawp_resultado(
            'rojo',
            sprintf(
                /* translators: %d: number of new lines added to the PHP error log. */
                _n('The PHP log added %d new line since the last check, with at least one Fatal error.', 'The PHP log added %d new lines since the last check, with at least one Fatal error.', $lineas, 'rutinawp'),
                $lineas
            ),
            __('Open the hosting PHP error log, locate the most recent fatal error, fix or deactivate the plugin, theme, or file causing it, and reload the site to confirm it does not recur.', 'rutinawp')
        );
    }

    if ($lineas > 20) {
        return rutinawp_resultado(
            'rojo',
            sprintf(
                /* translators: %d: number of new lines added to the PHP error log. */
                __('The PHP log added %d new lines since the last check, exceeding 20 and with no Fatal errors.', 'rutinawp'),
                $lineas
            ),
            __('Review the new warnings in the hosting log, identify the plugin or theme generating them, and fix or deactivate it before they fill the disk.', 'rutinawp')
        );
    }

    if ($lineas >= 1) {
        return rutinawp_resultado(
            'amarillo',
            sprintf(
                /* translators: %d: number of new lines added to the PHP error log. */
                _n('The PHP log added %d new line since the last check, with no Fatal errors.', 'The PHP log added %d new lines since the last check, with no Fatal errors.', $lineas, 'rutinawp'),
                $lineas
            ),
            __('Review those warnings in the hosting error log and fix the cause before they accumulate; you do not need to enable WP_DEBUG.', 'rutinawp')
        );
    }

    return rutinawp_resultado(
        'verde',
        __('The PHP error log added no new lines since the last check.', 'rutinawp'),
        __('Keep the hosting error log enabled and check it if the site starts failing.', 'rutinawp')
    );
}

function rutinawp_comprobar_certificado_ssl() {
    if (!function_exists('stream_socket_client') || !function_exists('stream_context_create') || !function_exists('stream_context_get_params') || !function_exists('openssl_x509_parse')) {
        return rutinawp_resultado(
            'no comprobable',
            __('Could not check the SSL certificate because PHP network or OpenSSL functions are disabled.', 'rutinawp'),
            __('Enable stream_socket_client, stream_context_get_params, and openssl_x509_parse on the hosting, or manually check the certificate expiration date in the hosting panel and schedule its renewal.', 'rutinawp')
        );
    }

    $dominio = (string) wp_parse_url(home_url(), PHP_URL_HOST);
    if ('' === $dominio) {
        return rutinawp_resultado(
            'no comprobable',
            __('Could not determine the site domain to check its SSL certificate.', 'rutinawp'),
            __('Make sure the "Site Address (URL)" option under Settings > General contains the correct public URL and run the check again.', 'rutinawp')
        );
    }

    $contexto = stream_context_create(array(
        'ssl' => array(
            'capture_peer_cert' => true,
            'peer_name'         => $dominio,
            'SNI_enabled'       => true,
            'verify_peer'       => true,
            'verify_peer_name'  => true,
        ),
    ));

    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client('ssl://' . $dominio . ':443', $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $contexto);

    if (!$socket) {
        return rutinawp_resultado(
            'rojo',
            /* translators: %s: value. */
            sprintf(__('Could not open a TLS connection to %s to read the SSL certificate.', 'rutinawp'), $dominio),
            __('Check on the hosting that the SSL certificate is installed and valid, port 443 is open, and PHP allows outbound connections; reinstall or renew the certificate if it has expired.', 'rutinawp')
        );
    }

    $params = @stream_context_get_params($socket);
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing a TLS socket stream, not a filesystem handle.
    @fclose($socket);
    $certificado = isset($params['options']['ssl']['peer_certificate']) ? $params['options']['ssl']['peer_certificate'] : null;
    $datos = $certificado ? @openssl_x509_parse($certificado) : false;

    if (!is_array($datos) || empty($datos['validTo_time_t'])) {
        return rutinawp_resultado(
            'rojo',
            /* translators: %s: value. */
            sprintf(__('A TLS connection to %s was opened, but the certificate expiration date could not be read.', 'rutinawp'), $dominio),
            __('Check in the hosting panel that the installed certificate is valid and complete its installation or renewal; then verify the site loads over HTTPS without warnings.', 'rutinawp')
        );
    }

    $fin = (int) $datos['validTo_time_t'];
    update_option('rutinawp_ssl_caducidad', $fin, false);
    $dias = rutinawp_dias_hasta($fin);
    $fecha = rutinawp_fecha_legible($fin);

    if ($dias < 0) {
        /* translators: %1$s: value; %2$s: value; %3$d: number; %4$s: value. */
        $que_pasa = sprintf(__('The SSL certificate for %1$s expired on %2$s (%3$d %4$s ago).', 'rutinawp'), $dominio, $fecha, abs($dias), _n('day', 'days', abs($dias), 'rutinawp'));
    } elseif (0 === $dias) {
        /* translators: %1$s: value; %2$s: value; %3$d: number; %4$s: value. */
        $que_pasa = sprintf(__('The SSL certificate for %1$s expires today, %2$s.', 'rutinawp'), $dominio, $fecha);
    } else {
        /* translators: %1$s: value; %2$s: value; %3$d: number; %4$s: value. */
        $que_pasa = sprintf(__('The SSL certificate for %1$s expires on %2$s (in %3$d %4$s).', 'rutinawp'), $dominio, $fecha, $dias, _n('day', 'days', $dias, 'rutinawp'));
    }

    if ($dias < 7) {
        return rutinawp_resultado(
            'rojo',
            $que_pasa,
            __('Renew and install the SSL certificate today from the hosting panel or with Let\'s Encrypt and confirm the site loads over HTTPS without security warnings.', 'rutinawp')
        );
    }

    if ($dias < 21) {
        return rutinawp_resultado(
            'amarillo',
            $que_pasa,
            /* translators: %s: value. */
            sprintf(__('Schedule certificate renewal this week, install the new one before %s, and verify it applies without browser warnings.', 'rutinawp'), $fecha)
        );
    }

    return rutinawp_resultado(
        'verde',
        $que_pasa,
        __('Keep automatic certificate renewal enabled and watch this row to catch failed renewals before the final 21 days.', 'rutinawp')
    );
}

function rutinawp_marcas_de_valor($valor, &$marcas, $profundidad = 0) {
    if ($profundidad > 3) {
        return;
    }
    if (is_array($valor) || is_object($valor)) {
        foreach ((array) $valor as $subvalor) {
            rutinawp_marcas_de_valor($subvalor, $marcas, $profundidad + 1);
        }
        return;
    }
    if (is_numeric($valor)) {
        $numero = (float) $valor;
        if ($numero > 1000000000 && $numero < 2000000000) {
            $marcas[] = (int) $numero;
        }
        return;
    }
    if (is_string($valor) && strlen($valor) >= 8) {
        $hora = strtotime($valor);
        if (false !== $hora && $hora > 1000000000) {
            $marcas[] = $hora;
        }
    }
}

function rutinawp_comprobar_ultima_copia() {
    // Modo externo: RutinaWP no hace copias, solo comprueba el plugin indicado.
    if (function_exists('rutinawp_backup_comprobar_externo')) {
        $externo = rutinawp_backup_comprobar_externo();
        if (is_array($externo)) {
            return $externo;
        }
    }

    // Primero: copias propias de RutinaWP.
    $hallazgos = array();
    if (function_exists('rutinawp_backup_listar')) {
        $propias = rutinawp_backup_listar();
        if (!empty($propias)) {
            $hallazgos['RutinaWP'] = (int) $propias[0]['fecha'];
        }
    }

    $origenes = array(
        'updraftplus_last_backup_time'  => 'UpdraftPlus',
        'updraftplus_backup_results'    => 'UpdraftPlus',
        'backwpup_jobs'                 => 'BackWPup',
        'backwpup_lastbackup'           => 'BackWPup',
        'jetpack_backup_last_backup'    => 'Jetpack Backup',
        'jetpack_backup_last_success'   => 'Jetpack Backup',
        'jetpack_backup_recent'         => 'Jetpack Backup',
        'vaultpress_last_backup'        => 'VaultPress',
        'aiowpm_last_backup'            => 'All-in-One WP Migration',
    );

    foreach ($origenes as $opcion => $etiqueta) {
        $valor = get_option($opcion, false);
        if (false === $valor || null === $valor || '' === $valor) {
            continue;
        }
        $marcas = array();
        rutinawp_marcas_de_valor($valor, $marcas);
        if (!empty($marcas)) {
            $hallazgos[$etiqueta] = max($marcas);
        }
    }

    $carpetas = array(
        WP_CONTENT_DIR . '/backups'       => __('backup folder', 'rutinawp'),
        WP_CONTENT_DIR . '/updraft'       => 'UpdraftPlus',
        WP_CONTENT_DIR . '/backwpup'      => 'BackWPup',
        WP_CONTENT_DIR . '/aiowpm-backups' => 'All-in-One WP Migration',
        ABSPATH . 'backups'               => __('backup folder', 'rutinawp'),
    );

    if (function_exists('scandir') && function_exists('filemtime')) {
        foreach ($carpetas as $carpeta => $etiqueta) {
            if (!is_dir($carpeta) || !is_readable($carpeta)) {
                continue;
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.directory_functions_scandir -- Scanning known backup folders to detect last backup date.
        $entradas = @scandir($carpeta);
            if (!is_array($entradas)) {
                continue;
            }
            foreach ($entradas as $entrada) {
                if ('.' === $entrada || '..' === $entrada) {
                    continue;
                }
                $ruta = $carpeta . DIRECTORY_SEPARATOR . $entrada;
                if (is_file($ruta) && is_readable($ruta)) {
                    $tiempo = @filemtime($ruta);
                    if (false !== $tiempo && $tiempo > 1000000000) {
                        if (!isset($hallazgos[$etiqueta]) || $tiempo > $hallazgos[$etiqueta]) {
                            $hallazgos[$etiqueta] = (int) $tiempo;
                        }
                    }
                }
            }
        }
    }

    if (empty($hallazgos)) {
        return rutinawp_resultado(
            'amarillo',
            __('The last backup date could not be checked: no readable records were found in known backup plugins or common server folders.', 'rutinawp'),
            __('Manually confirm in the backup plugin or hosting panel when the last backup was made, schedule daily automatic backups stored outside the server, and note the date for future checks.', 'rutinawp')
        );
    }

    $origen = '';
    $ultima = 0;
    foreach ($hallazgos as $etiqueta => $marca) {
        if ($marca > $ultima) {
            $ultima = $marca;
            $origen = $etiqueta;
        }
    }

    $dias = rutinawp_dias_desde($ultima);
    /* translators: %1$s: value; %2$d: number; %3$s: value; %4$s: value. */
    $que_pasa = sprintf(__('Last detectable backup on %1$s (%2$d %3$s ago), according to %4$s.', 'rutinawp'), rutinawp_fecha_legible($ultima), $dias, _n('day', 'days', $dias, 'rutinawp'), $origen);

    if ($dias > 7) {
        return rutinawp_resultado(
            'rojo',
            $que_pasa,
            __('Make a full backup of files and database now and store it outside the server; then check why the automatic backup has not run for more than a week.', 'rutinawp')
        );
    }

    return rutinawp_resultado(
        'verde',
        $que_pasa,
        __('Keep automatic backups active and periodically verify that files are stored outside the server and can be restored.', 'rutinawp')
    );
}

function rutinawp_comprobar_version_php() {
    $version = function_exists('phpversion') ? (string) phpversion() : '';
    if ('' === $version) {
        return rutinawp_resultado(
            'no comprobable',
            __('Could not determine the server PHP version.', 'rutinawp'),
            __('Check the PHP version in the hosting panel or with `php -v` and make sure it is 8.3 or higher.', 'rutinawp')
        );
    }

    if (version_compare($version, '8.1', '<')) {
        return rutinawp_resultado(
            'rojo',
            /* translators: %s: value. */
            sprintf(__('The site is running PHP %s, below the recommended minimum of 8.1.', 'rutinawp'), $version),
            __('Ask your hosting to switch PHP to 8.2 or higher, make a full backup first, and verify the site, plugins, and forms after the change.', 'rutinawp')
        );
    }

    if (version_compare($version, '8.3', '<')) {
        return rutinawp_resultado(
            'amarillo',
            /* translators: %s: value. */
            sprintf(__('The site is running PHP %s, a version that should be updated.', 'rutinawp'), $version),
            __('Schedule an upgrade to PHP 8.3 or higher with your hosting, with a prior backup and plugin/theme testing before applying it in production.', 'rutinawp')
        );
    }

    return rutinawp_resultado(
        'verde',
        /* translators: %s: value. */
        sprintf(__('The site is running PHP %s, an up-to-date version.', 'rutinawp'), $version),
        __('Keep PHP up to date and watch hosting notices before each version change.', 'rutinawp')
    );
}

function rutinawp_comprobar_espacio_disco() {
    if (!function_exists('disk_free_space') || !function_exists('disk_total_space')) {
        return rutinawp_resultado(
            'no comprobable',
            __('Could not check disk space because PHP has disk_free_space or disk_total_space disabled.', 'rutinawp'),
            __('Enable disk_free_space and disk_total_space on the hosting, or check available space in the hosting panel and free space if it is low.', 'rutinawp')
        );
    }

    $libre = @disk_free_space(ABSPATH);
    $total = @disk_total_space(ABSPATH);
    if (false === $libre || false === $total || (float) $total <= 0) {
        return rutinawp_resultado(
            'no comprobable',
            __('Could not check disk space because the server did not return the volume size.', 'rutinawp'),
            __('Check available space in the hosting panel and confirm ABSPATH points to a readable volume.', 'rutinawp')
        );
    }

    $porcentaje = ((float) $libre / (float) $total) * 100;
    /* translators: %1$s: value; %2$s: value. */
    $que_pasa = sprintf(__('%1$s free of %2$s on disk (%3$.1f%%).', 'rutinawp'), rutinawp_bytes_legibles($libre), rutinawp_bytes_legibles($total), $porcentaje);

    if ($porcentaje < 10) {
        return rutinawp_resultado(
            'rojo',
            $que_pasa . ' ' . __('Less than 10% free.', 'rutinawp'),
            __('Free up space now: delete old backups, temporary files, and caches, or upgrade the hosting plan before the site can no longer save files and databases.', 'rutinawp')
        );
    }

    if ($porcentaje < 20) {
        return rutinawp_resultado(
            'amarillo',
            $que_pasa . ' ' . __('Less than 20% free.', 'rutinawp'),
            __('Schedule a cleanup of backups and temporary files or increase hosting space so it does not drop below 10% free.', 'rutinawp')
        );
    }

    return rutinawp_resultado(
        'verde',
        $que_pasa,
        __('Keep the habit of cleaning old backups and caches and watch space before uploading large files or creating new backups.', 'rutinawp')
    );
}

function rutinawp_comprobar_administradores() {
    if (!function_exists('get_users')) {
        return rutinawp_resultado(
            'no comprobable',
            __('Could not check the number of administrators.', 'rutinawp'),
            __('Manually review Users -> All Users, filter by the Administrator role, and remove or downgrade accounts you do not recognize.', 'rutinawp')
        );
    }

    $administradores = get_users(array(
        'role'   => 'administrator',
        'fields' => 'ID',
    ));
    $total = is_array($administradores) ? count($administradores) : 0;

    if ($total > 2) {
        return rutinawp_resultado(
            'amarillo',
            /* translators: %d: number. */
            sprintf(_n('There is %d account with the administrator role, more than the recommended two.', 'There are %d accounts with the administrator role, more than the recommended two.', $total, 'rutinawp'), $total),
            __('Manually review in Users which accounts truly need the administrator role and change the rest to editor or remove them; WordPress does not store last-login date by default, so confirm their activity with an access log.', 'rutinawp')
        );
    }

    return rutinawp_resultado(
        'verde',
        /* translators: %d: number. */
        sprintf(_n('There is %d account with the administrator role, within the recommended limit.', 'There are %d accounts with the administrator role, within the recommended limit.', $total, 'rutinawp'), $total),
        __('Periodically review manually that these accounts are still legitimate and have strong passwords and two-step verification; WordPress does not store last-login date by default.', 'rutinawp')
    );
}

function rutinawp_color_estado($estado) {
    $colores = array(
        'verde'          => '#00a32a',
        'amarillo'       => '#dba617',
        'rojo'           => '#d63638',
        'no comprobable' => '#8c8f94',
        'ok'             => '#00a32a',
        'aviso'          => '#dba617',
    );
    $estado = strtolower(trim((string) $estado));
    return isset($colores[$estado]) ? $colores[$estado] : '#8c8f94';
}

function rutinawp_comprobaciones_ordenadas() {
    return array(
        'wordpress'          => array('etiqueta' => __('WordPress core', 'rutinawp'), 'funcion' => 'rutinawp_comprobar_wordpress'),
        'plugins_temas'      => array('etiqueta' => __('Plugin and theme updates', 'rutinawp'), 'funcion' => 'rutinawp_comprobar_plugins_temas'),
        'plugins_abandonados' => array('etiqueta' => __('Abandoned plugins', 'rutinawp'), 'funcion' => 'rutinawp_comprobar_plugins_abandonados'),
        'errores_php'        => array('etiqueta' => __('PHP errors', 'rutinawp'), 'funcion' => 'rutinawp_comprobar_errores_php'),
        'certificado_ssl'    => array('etiqueta' => __('SSL certificate', 'rutinawp'), 'funcion' => 'rutinawp_comprobar_certificado_ssl'),
        'ultima_copia'       => array('etiqueta' => __('Last backup', 'rutinawp'), 'funcion' => 'rutinawp_comprobar_ultima_copia'),
        'version_php'        => array('etiqueta' => __('PHP version', 'rutinawp'), 'funcion' => 'rutinawp_comprobar_version_php'),
        'espacio_disco'      => array('etiqueta' => __('Disk space', 'rutinawp'), 'funcion' => 'rutinawp_comprobar_espacio_disco'),
        'administradores'    => array('etiqueta' => __('Administrators', 'rutinawp'), 'funcion' => 'rutinawp_comprobar_administradores'),
    );
}

function rutinawp_ejecutar_comprobaciones_ordenadas() {
    $resultados = array();
    foreach (rutinawp_comprobaciones_ordenadas() as $clave => $comprobacion) {
        if (is_callable($comprobacion['funcion'])) {
            $resultados[$clave] = call_user_func($comprobacion['funcion']);
        }
    }
    return $resultados;
}

function rutinawp_registrar_comprobaciones_en_bitacora() {
    if (!function_exists('rutinawp_bitacora_insertar')) {
        return;
    }
    $ejecutado_en = current_time('mysql');
    foreach (rutinawp_ejecutar_comprobaciones_ordenadas() as $clave => $resultado) {
        $mensaje = $resultado['que_pasa'] . "\n" . $resultado['que_tocar'];
        rutinawp_bitacora_insertar($clave, $resultado['estado'], $mensaje, $ejecutado_en);
    }
}

function rutinawp_sustituir_cron_legado() {
    remove_action('rutinawp_cron_diario', 'rutinawp_ejecutar_comprobaciones', 10);
}
add_action('init', 'rutinawp_sustituir_cron_legado', 20);
add_action('rutinawp_cron_diario', 'rutinawp_registrar_comprobaciones_en_bitacora', 10);

function rutinawp_get_update_counts() {
    if (!function_exists('get_core_updates') || !function_exists('get_plugin_updates') || !function_exists('get_theme_updates')) {
        rutinawp_cargar_admin('update.php');
    }

    $core_counts = 0;
    $plugin_counts = 0;
    $theme_counts = 0;

    if (function_exists('get_core_updates')) {
        $core_updates = get_core_updates();
        if (is_array($core_updates)) {
            foreach ($core_updates as $update) {
                $response = isset($update->response) ? (string) $update->response : '';
                if ('latest' !== $response) {
                    $core_counts++;
                }
            }
        }
    }

    if (function_exists('get_plugin_updates')) {
        $plugin_updates = get_plugin_updates();
        if (is_array($plugin_updates)) {
            $plugin_counts = count($plugin_updates);
        }
    }

    if (function_exists('get_theme_updates')) {
        $theme_updates = get_theme_updates();
        if (is_array($theme_updates)) {
            $theme_counts = count($theme_updates);
        }
    }

    return array(
        'core'    => $core_counts,
        'plugins' => $plugin_counts,
        'themes'  => $theme_counts,
    );
}

function rutinawp_render_comprobaciones() {
    $comprobaciones = rutinawp_comprobaciones_ordenadas();
    ?>
    <h2><?php echo esc_html__('Comprobaciones', 'rutinawp'); ?></h2>
    <table class="widefat striped">
        <thead>
            <tr>
                <th scope="col"><?php echo esc_html__('Comprobación', 'rutinawp'); ?></th>
                <th scope="col"><?php echo esc_html__('Estado', 'rutinawp'); ?></th>
                <th scope="col"><?php echo esc_html__('Qué pasa', 'rutinawp'); ?></th>
                <th scope="col"><?php echo esc_html__('Qué tocar', 'rutinawp'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($comprobaciones as $comprobacion) :
                $resultado = is_callable($comprobacion['funcion']) ? call_user_func($comprobacion['funcion']) : null;
                if (!is_array($resultado)) {
                    continue;
                }
                ?>
                <?php $estado = isset($resultado['estado']) ? (string) $resultado['estado'] : ''; ?>
                <tr>
                    <td><?php echo esc_html($comprobacion['etiqueta']); ?></td>
                    <td>
                        <span aria-hidden="true" style="display:inline-block;width:12px;height:12px;border-radius:50%;background:<?php echo esc_attr(rutinawp_color_estado($estado)); ?>;vertical-align:middle;margin-right:6px;"></span>
                        <span><?php echo esc_html($estado); ?></span>
                    </td>
                    <td><?php echo esc_html(isset($resultado['que_pasa']) ? (string) $resultado['que_pasa'] : ''); ?></td>
                    <td><?php echo esc_html(isset($resultado['que_tocar']) ? (string) $resultado['que_tocar'] : ''); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php
}
