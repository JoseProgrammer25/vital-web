<?php

if (!defined('ABSPATH')) {
    exit;
}

function vital_web_registrar_opciones() {
    $opciones = array(
        'vital_web_vistas_actualizaciones' => array(),
        'vital_web_log_size'               => -1,
        'vital_web_abandonados_cache'      => array(),
        'vital_web_ssl_caducidad'          => 0,
    );

    foreach ($opciones as $clave => $valor) {
        add_option($clave, $valor, '', false);
    }
}
add_action('init', 'vital_web_registrar_opciones');

function vital_web_cargar_admin($archivo) {
    $ruta = ABSPATH . 'wp-admin/includes/' . $archivo;
    if (file_exists($ruta)) {
        require_once $ruta;
        return true;
    }
    return false;
}

function vital_web_resultado($estado, $que_pasa, $que_tocar) {
    return array(
        'estado'    => $estado,
        'que_pasa'  => $que_pasa,
        'que_tocar' => $que_tocar,
    );
}

function vital_web_dias_desde($marca) {
    $marca = (int) $marca;
    if ($marca <= 0) {
        return 0;
    }
    return max(0, (int) floor((time() - $marca) / DAY_IN_SECONDS));
}

function vital_web_dias_hasta($marca) {
    return (int) floor(((int) $marca - time()) / DAY_IN_SECONDS);
}

function vital_web_fecha_legible($marca) {
    return gmdate('d/m/Y', (int) $marca);
}

function vital_web_bytes_legibles($bytes) {
    $unidades = array('B', 'KB', 'MB', 'GB', 'TB');
    $valor = (float) $bytes;
    $indice = 0;
    while ($valor >= 1024 && $indice < count($unidades) - 1) {
        $valor /= 1024;
        $indice++;
    }
    return number_format($valor, 1, ',', '.') . ' ' . $unidades[$indice];
}

function vital_web_partes_version($version) {
    $partes = explode('.', (string) $version);
    return array(
        isset($partes[0]) ? (int) $partes[0] : 0,
        isset($partes[1]) ? (int) $partes[1] : 0,
        isset($partes[2]) ? (int) $partes[2] : 0,
    );
}

function vital_web_indice_version_mayor($version) {
    $partes = vital_web_partes_version($version);
    return $partes[0] * 100 + $partes[1];
}

function vital_web_actualizar_vistas($claves, $prefijos) {
    $vistas = get_option('vital_web_vistas_actualizaciones', array());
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

    update_option('vital_web_vistas_actualizaciones', $vistas, false);

    return $primera;
}

function vital_web_comprobar_wordpress() {
    if (!function_exists('get_core_updates')) {
        vital_web_cargar_admin('update.php');
    }
    if (!function_exists('get_core_updates')) {
        return vital_web_resultado(
            'no comprobable',
            'No se pudo comprobar el núcleo de WordPress porque no está disponible la consulta de actualizaciones.',
            'Revise manualmente Escritorio → Actualizaciones para ver si hay una versión nueva de WordPress y aplíquela con una copia completa hecha antes.'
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
        return vital_web_resultado(
            'verde',
            sprintf('WordPress está en la versión %s y no tiene actualizaciones pendientes.', $version_actual),
            'Mantenga activas las actualizaciones automáticas del núcleo y revise esta fila con cada ejecución de la bitácora.'
        );
    }

    $version_nueva = (string) $pendiente->version;
    $primera = vital_web_actualizar_vistas(array('core:' . $version_nueva), array('core:'));
    $dias = vital_web_dias_desde($primera['core:' . $version_nueva]);

    $actual = vital_web_partes_version($version_actual);
    $nueva = vital_web_partes_version($version_nueva);
    $es_mayor = ($nueva[0] !== $actual[0] || $nueva[1] !== $actual[1]);

    $que_pasa = sprintf(
        'WordPress %s tiene pendiente %s (%s), vista por primera vez hace %d %s.',
        $version_actual,
        $version_nueva,
        $es_mayor ? 'versión mayor' : 'mantenimiento',
        $dias,
        1 === $dias ? 'día' : 'días'
    );

    if ($es_mayor || $dias > 30) {
        $motivo = $es_mayor ? 'cambia la versión mayor' : 'lleva más de 30 días vista sin aplicarse';
        $que_pasa .= ' ' . ucfirst($motivo) . '.';
        return vital_web_resultado(
            'rojo',
            $que_pasa,
            'Haga una copia completa de archivos y base de datos, revise la compatibilidad de plugins y temas con ' . $version_nueva . ' y actualice el núcleo; si hay dudas, pruebe primero en una copia del sitio y compruebe la web al terminar.'
        );
    }

    return vital_web_resultado(
        'amarillo',
        $que_pasa,
        'Haga una copia completa y actualice el núcleo desde Escritorio → Actualizaciones; compruebe después que la web y los formularios siguen funcionando.'
    );
}

function vital_web_comprobar_plugins_temas() {
    if (!function_exists('get_plugin_updates') || !function_exists('get_theme_updates')) {
        vital_web_cargar_admin('update.php');
    }
    if (!function_exists('get_plugin_updates') || !function_exists('get_theme_updates')) {
        return vital_web_resultado(
            'no comprobable',
            'No se pudo comprobar el estado de plugins y temas porque no están disponibles las consultas de actualizaciones.',
            'Revise manualmente Escritorio → Actualizaciones para ver los plugins y temas pendientes, haga una copia antes de actualizarlos y compruebe la web tras cada actualización.'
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

    $primera = vital_web_actualizar_vistas(array_keys($pendientes), array('plugin:', 'theme:'));
    $total = count($pendientes);

    if (0 === $total) {
        return vital_web_resultado(
            'verde',
            'No hay actualizaciones pendientes de plugins ni de temas.',
            'Mantenga activas las actualizaciones automáticas y revise el registro de cambios antes de aplicar las que no sean automáticas.'
        );
    }

    $mas_antigua = '';
    $dias_max = 0;
    foreach ($pendientes as $clave => $datos) {
        $dias = vital_web_dias_desde($primera[$clave]);
        if ($dias > $dias_max) {
            $dias_max = $dias;
            $mas_antigua = $datos['nombre'];
        }
    }

    $que_pasa = sprintf(
        '%d %s pendientes (%s), la primera vista hace %d %s%s.',
        $total,
        1 === $total ? 'actualización' : 'actualizaciones',
        $mas_antigua,
        $dias_max,
        1 === $dias_max ? 'día' : 'días',
        0 === $dias_max ? ' (recién detectada)' : ''
    );

    if ($total >= 4 || $dias_max > 60) {
        return vital_web_resultado(
            'rojo',
            $que_pasa,
            'Revise qué cambia cada actualización, haga una copia completa y actualice plugins y temas de uno en uno comprobando la web tras cada uno; priorice los que llevan más tiempo pendientes.'
        );
    }

    return vital_web_resultado(
        'amarillo',
        $que_pasa,
        'Revise el registro de cambios de cada pendiente, haga una copia completa y aplíquela desde Escritorio → Actualizaciones comprobando la web al terminar.'
    );
}

function vital_web_comprobar_plugins_abandonados() {
    $clave_cache = 'vital_web_abandonados_cache';
    $hoy = gmdate('Y-m-d');
    $cache = get_option($clave_cache, array());

    if (is_array($cache) && isset($cache['dia'], $cache['resultado']) && $cache['dia'] === $hoy && is_array($cache['resultado'])) {
        return $cache['resultado'];
    }

    if (!function_exists('plugins_api')) {
        vital_web_cargar_admin('plugin-install.php');
    }
    if (!function_exists('plugins_api')) {
        return vital_web_resultado(
            'no comprobable',
            'No se pudo consultar el directorio de plugins porque PHP no permite usar plugins_api.',
            'Revise manualmente en Plugins → Añadir nuevo o en wordpress.org la fecha de «Última actualización» y el valor «Probado hasta» de cada plugin activo y sustituya los que estén sin mantenimiento.'
        );
    }
    if (!function_exists('get_plugins')) {
        vital_web_cargar_admin('plugin.php');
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
        $resultado = vital_web_resultado(
            'verde',
            'No hay plugins activos que puedan estar abandonados.',
            'Si instala plugins nuevos, compruebe antes su fecha de última publicación y compatibilidad con la versión de WordPress y siga manteniendo una copia periódica.'
        );
        update_option($clave_cache, array('dia' => $hoy, 'senales' => array(), 'resultado' => $resultado), false);
        return $resultado;
    }

    $sin_publicacion = array();
    $wp_atrasado = array();
    $consultados = 0;
    $indice_actual = vital_web_indice_version_mayor(get_bloginfo('version'));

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
            $sin_publicacion[] = $slug . ' (última publicación ' . vital_web_fecha_legible($ultima) . ')';
        }

        $tested = isset($info->tested) ? (string) $info->tested : '';
        if ('' !== $tested && ($indice_actual - vital_web_indice_version_mayor($tested)) >= 2) {
            $wp_atrasado[] = $slug . ' (probado hasta WP ' . $tested . ')';
        }
    }

    $senales = array(
        'sin_publicacion' => $sin_publicacion,
        'wp_atrasado'     => $wp_atrasado,
    );

    if (0 === $consultados) {
        $resultado = vital_web_resultado(
            'no comprobable',
            sprintf('No se pudo consultar el directorio de WordPress para los %d plugins activos.', count($slugs)),
            'Compruebe la conexión con wordpress.org y que PHP permite peticiones de red; mientras tanto revise manualmente «Última actualización» y «Probado hasta» en la ficha de cada plugin activo.'
        );
    } elseif (empty($sin_publicacion) && empty($wp_atrasado)) {
        $resultado = vital_web_resultado(
            'verde',
            sprintf('De los %d plugins activos consultados, ninguno lleva más de dos años sin publicar ni está dos versiones mayores de WordPress por detrás.', $consultados),
            'Siga revisando las actualizaciones de los plugins y sustituya cualquier plugin cuyo autor deje de mantenerlo.'
        );
    } else {
        $partes = array();
        if (!empty($sin_publicacion)) {
            $partes[] = 'sin publicación desde hace más de dos años: ' . implode(', ', $sin_publicacion);
        }
        if (!empty($wp_atrasado)) {
            $partes[] = 'dos o más versiones mayores de WordPress por detrás: ' . implode(', ', $wp_atrasado);
        }

        $resultado = vital_web_resultado(
            'rojo',
            'Señales de abandono detectadas entre los ' . $consultados . ' plugins activos: ' . implode('; ', $partes) . '.',
            'Para cada plugin marcado, busque un alternativo mantenido o desactívelo y elimínelo tras hacer copia; confirme primero que no sea imprescindible y pruebe la web después del cambio.'
        );
    }

    update_option($clave_cache, array('dia' => $hoy, 'senales' => $senales, 'resultado' => $resultado), false);

    return $resultado;
}

function vital_web_comprobar_errores_php() {
    if (!function_exists('fopen') || !function_exists('fseek') || !function_exists('fread') || !function_exists('fclose') || !function_exists('filesize')) {
        return vital_web_resultado(
            'no comprobable',
            'No se pudo comprobar el registro de errores de PHP porque están desactivadas las funciones de lectura de archivos.',
            'Active en el hosting fopen, fseek, fread, filesize y fclose, o revise manualmente el registro de errores de PHP desde el panel del servidor.'
        );
    }

    $archivo = (string) ini_get('error_log');
    if ('' === $archivo && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
        $archivo = is_string(WP_DEBUG_LOG) ? WP_DEBUG_LOG : WP_CONTENT_DIR . '/debug.log';
    }

    if ('' === $archivo || !file_exists($archivo) || !is_file($archivo) || !is_readable($archivo)) {
        return vital_web_resultado(
            'no comprobable',
            'No se pudo comprobar el registro de errores de PHP: el registro está apagado, no existe o no se puede leer.',
            'Active el registro de errores de PHP en el panel del hosting mediante la directiva error_log y compruebe que el archivo sea legible para que la próxima revisión cuente solo los errores nuevos.'
        );
    }

    $tamano_actual = @filesize($archivo);
    if (false === $tamano_actual) {
        return vital_web_resultado(
            'no comprobable',
            'No se pudo comprobar el registro de errores de PHP porque no se pudo obtener su tamaño.',
            'Compruebe los permisos del archivo de registro en el hosting y vuelva a ejecutar la revisión cuando sea legible.'
        );
    }
    $tamano_actual = (int) $tamano_actual;

    $guardado = get_option('vital_web_log_size', -1);
    if (!is_numeric($guardado) || (int) $guardado < 0) {
        update_option('vital_web_log_size', $tamano_actual, false);
        return vital_web_resultado(
            'verde',
            'Primera lectura del registro de errores de PHP: se toma el tamaño actual como referencia, sin líneas nuevas desde una ejecución anterior.',
            'Mantenga activo el registro de errores del hosting para que las próximas revisiones cuenten únicamente las líneas añadidas desde entonces.'
        );
    }

    $offset = (int) $guardado;
    if ($tamano_actual < $offset) {
        $offset = 0;
    }

    $nuevo = '';
    if ($tamano_actual > $offset) {
        $gestor = @fopen($archivo, 'rb');
        if (!$gestor) {
            return vital_web_resultado(
                'no comprobable',
                'No se pudo comprobar el registro de errores de PHP porque no se pudo abrir el archivo para leerlo.',
                'Revise los permisos del archivo de registro en el hosting y vuelva a ejecutar la revisión cuando pueda leerse.'
            );
        }
        @fseek($gestor, $offset);
        $leido = @fread($gestor, $tamano_actual - $offset);
        @fclose($gestor);
        if (!is_string($leido)) {
            return vital_web_resultado(
                'no comprobable',
                'No se pudo comprobar el registro de errores de PHP porque falló la lectura del archivo.',
                'Revise el espacio y los permisos del disco en el hosting y vuelva a ejecutar la revisión.'
            );
        }
        $nuevo = $leido;
    }

    update_option('vital_web_log_size', $tamano_actual, false);

    $lineas = ('' === $nuevo) ? 0 : substr_count($nuevo, "\n");
    if ($lineas > 0 && "\n" !== substr($nuevo, -1)) {
        $lineas++;
    }
    $hay_fatal = (false !== stripos($nuevo, 'Fatal'));

    if ($hay_fatal) {
        return vital_web_resultado(
            'rojo',
            sprintf('El registro de PHP añadió %d %s desde la última revisión, con al menos un error Fatal.', $lineas, 1 === $lineas ? 'línea nueva' : 'líneas nuevas'),
            'Abra el registro de errores de PHP del hosting, localice el «Fatal error» más reciente, corrija o desactive el plugin, tema o archivo que lo provoca y recargue la web para comprobar que no se repite.'
        );
    }

    if ($lineas > 20) {
        return vital_web_resultado(
            'rojo',
            sprintf('El registro de PHP añadió %d líneas nuevas desde la última revisión, por encima de 20 y sin errores Fatales.', $lineas),
            'Revise los avisos nuevos en el registro del hosting, identifique el plugin o tema que los genera y corríjalo o desactívelo antes de que sature el disco.'
        );
    }

    if ($lineas >= 1) {
        return vital_web_resultado(
            'amarillo',
            sprintf('El registro de PHP añadió %d %s desde la última revisión, sin errores Fatales.', $lineas, 1 === $lineas ? 'línea nueva' : 'líneas nuevas'),
            'Revise esos avisos en el registro de errores del hosting y corrija la causa antes de que se acumulen; no hace falta activar WP_DEBUG.'
        );
    }

    return vital_web_resultado(
        'verde',
        'El registro de errores de PHP no añadió líneas nuevas desde la última revisión.',
        'Mantenga activo el registro de errores en el hosting y consúltelo si la web empieza a fallar.'
    );
}

function vital_web_comprobar_certificado_ssl() {
    if (!function_exists('stream_socket_client') || !function_exists('stream_context_create') || !function_exists('stream_context_get_params') || !function_exists('openssl_x509_parse')) {
        return vital_web_resultado(
            'no comprobable',
            'No se pudo comprobar el certificado SSL porque PHP tiene desactivadas las funciones de red o de OpenSSL.',
            'Active stream_socket_client, stream_context_get_params y openssl_x509_parse en el hosting, o compruebe manualmente la fecha de caducidad del certificado en el panel del hosting y programe su renovación.'
        );
    }

    $dominio = function_exists('wp_parse_url') ? (string) wp_parse_url(home_url(), PHP_URL_HOST) : '';
    if ('' === $dominio) {
        $dominio = (string) parse_url(home_url(), PHP_URL_HOST);
    }
    if ('' === $dominio) {
        return vital_web_resultado(
            'no comprobable',
            'No se pudo determinar el dominio del sitio para comprobar su certificado SSL.',
            'Confirme que la opción «Dirección del sitio» en Ajustes → Generales contiene la URL pública correcta y vuelva a ejecutar la revisión.'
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
        return vital_web_resultado(
            'rojo',
            'No se pudo abrir una conexión TLS con ' . $dominio . ' para leer el certificado SSL.',
            'Compruebe en el hosting que el certificado SSL está instalado y vigente, que el puerto 443 está abierto y que PHP permite conexiones salientes; reinstale o renueve el certificado si está caducado.'
        );
    }

    $params = @stream_context_get_params($socket);
    @fclose($socket);
    $certificado = isset($params['options']['ssl']['peer_certificate']) ? $params['options']['ssl']['peer_certificate'] : null;
    $datos = $certificado ? @openssl_x509_parse($certificado) : false;

    if (!is_array($datos) || empty($datos['validTo_time_t'])) {
        return vital_web_resultado(
            'rojo',
            'Se abrió la conexión TLS con ' . $dominio . ', pero no se pudo leer la fecha de caducidad del certificado.',
            'Compruebe en el panel del hosting que el certificado instalado es válido y complete su instalación o renovación; verifique después que la web carga por HTTPS sin avisos.'
        );
    }

    $fin = (int) $datos['validTo_time_t'];
    update_option('vital_web_ssl_caducidad', $fin, false);
    $dias = vital_web_dias_hasta($fin);
    $fecha = vital_web_fecha_legible($fin);

    if ($dias < 0) {
        $que_pasa = sprintf('El certificado SSL de %s caducó el %s (hace %d %s).', $dominio, $fecha, abs($dias), 1 === abs($dias) ? 'día' : 'días');
    } elseif (0 === $dias) {
        $que_pasa = sprintf('El certificado SSL de %s caduca hoy, el %s.', $dominio, $fecha);
    } else {
        $que_pasa = sprintf('El certificado SSL de %s caduca el %s (en %d %s).', $dominio, $fecha, $dias, 1 === $dias ? 'día' : 'días');
    }

    if ($dias < 7) {
        return vital_web_resultado(
            'rojo',
            $que_pasa,
            'Renueve e instale el certificado SSL hoy desde el panel del hosting o con Let\'s Encrypt y confirme que la web carga por HTTPS sin avisos de seguridad.'
        );
    }

    if ($dias < 21) {
        return vital_web_resultado(
            'amarillo',
            $que_pasa,
            'Programe la renovación del certificado esta semana, instale el nuevo antes del ' . $fecha . ' y compruebe que se aplica sin avisos en el navegador.'
        );
    }

    return vital_web_resultado(
        'verde',
        $que_pasa,
        'Deje activada la renovación automática del certificado y vigile esta fila para detectar renovaciones fallidas antes de los últimos 21 días.'
    );
}

function vital_web_marcas_de_valor($valor, &$marcas, $profundidad = 0) {
    if ($profundidad > 3) {
        return;
    }
    if (is_array($valor) || is_object($valor)) {
        foreach ((array) $valor as $subvalor) {
            vital_web_marcas_de_valor($subvalor, $marcas, $profundidad + 1);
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

function vital_web_comprobar_ultima_copia() {
    // Modo externo: Vital Web no hace copias, solo comprueba el plugin indicado.
    if (function_exists('vitalweb_backup_comprobar_externo')) {
        $externo = vitalweb_backup_comprobar_externo();
        if (is_array($externo)) {
            return $externo;
        }
    }

    // Primero: copias propias de Vital Web.
    $hallazgos = array();
    if (function_exists('vitalweb_backup_listar')) {
        $propias = vitalweb_backup_listar();
        if (!empty($propias)) {
            $hallazgos['Vital Web'] = (int) $propias[0]['fecha'];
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
        vital_web_marcas_de_valor($valor, $marcas);
        if (!empty($marcas)) {
            $hallazgos[$etiqueta] = max($marcas);
        }
    }

    $carpetas = array(
        WP_CONTENT_DIR . '/backups'       => 'carpeta de copias',
        WP_CONTENT_DIR . '/updraft'       => 'UpdraftPlus',
        WP_CONTENT_DIR . '/backwpup'      => 'BackWPup',
        WP_CONTENT_DIR . '/aiowpm-backups' => 'All-in-One WP Migration',
        ABSPATH . 'backups'               => 'carpeta de copias',
    );

    if (function_exists('scandir') && function_exists('filemtime')) {
        foreach ($carpetas as $carpeta => $etiqueta) {
            if (!is_dir($carpeta) || !is_readable($carpeta)) {
                continue;
            }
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
        return vital_web_resultado(
            'amarillo',
            'La fecha de la última copia no se pudo comprobar: no se encontraron registros legibles en los plugins de copia conocidos ni en las carpetas habituales.',
            'Confirme manualmente en el plugin de copias o en el panel del hosting cuándo se hizo la última copia, programe copias automáticas diarias guardadas fuera del servidor y anote la fecha para futuras revisiones.'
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

    $dias = vital_web_dias_desde($ultima);
    $que_pasa = sprintf('Última copia detectable el %s (hace %d %s), según %s.', vital_web_fecha_legible($ultima), $dias, 1 === $dias ? 'día' : 'días', $origen);

    if ($dias > 7) {
        return vital_web_resultado(
            'rojo',
            $que_pasa,
            'Haga una copia completa ahora mismo de archivos y base de datos y guárdela fuera del servidor; después revise por qué la copia automática no se ha ejecutado en más de una semana.'
        );
    }

    return vital_web_resultado(
        'verde',
        $que_pasa,
        'Mantenga las copias automáticas activas y compruebe periódicamente que los archivos se guarden fuera del servidor y se puedan restaurar.'
    );
}

function vital_web_comprobar_version_php() {
    $version = function_exists('phpversion') ? (string) phpversion() : '';
    if ('' === $version) {
        return vital_web_resultado(
            'no comprobable',
            'No se pudo determinar la versión de PHP del servidor.',
            'Consulte la versión de PHP en el panel del hosting o con el comando php -v y compruebe que sea 8.3 o superior.'
        );
    }

    if (version_compare($version, '8.1', '<')) {
        return vital_web_resultado(
            'rojo',
            sprintf('El sitio corre sobre PHP %s, por debajo del mínimo recomendado 8.1.', $version),
            'Pida al hosting cambiar la versión de PHP a 8.2 o superior, haga una copia completa antes y compruebe la web, los plugins y los formularios tras el cambio.'
        );
    }

    if (version_compare($version, '8.3', '<')) {
        return vital_web_resultado(
            'amarillo',
            sprintf('El sitio corre sobre PHP %s, una versión que conviene actualizar.', $version),
            'Programe con el hosting el salto a PHP 8.3 o superior, con copia previa y prueba de plugins y temas antes de aplicarlo en producción.'
        );
    }

    return vital_web_resultado(
        'verde',
        sprintf('El sitio corre sobre PHP %s, una versión actualizada.', $version),
        'Mantenga PHP al día y vigile los avisos del hosting antes de cada cambio de versión.'
    );
}

function vital_web_comprobar_espacio_disco() {
    if (!function_exists('disk_free_space') || !function_exists('disk_total_space')) {
        return vital_web_resultado(
            'no comprobable',
            'No se pudo comprobar el espacio en disco porque PHP tiene desactivadas disk_free_space o disk_total_space.',
            'Active disk_free_space y disk_total_space en el hosting o revise el espacio disponible en el panel del hosting y libere espacio si queda poco margen.'
        );
    }

    $libre = @disk_free_space(ABSPATH);
    $total = @disk_total_space(ABSPATH);
    if (false === $libre || false === $total || (float) $total <= 0) {
        return vital_web_resultado(
            'no comprobable',
            'No se pudo comprobar el espacio en disco porque el servidor no devolvió el tamaño del volumen.',
            'Revise el espacio disponible en el panel del hosting y confirme que ABSPATH apunta a un volumen legible.'
        );
    }

    $porcentaje = ((float) $libre / (float) $total) * 100;
    $que_pasa = sprintf('Quedan %s libres de %s en el disco (%.1f %%).', vital_web_bytes_legibles($libre), vital_web_bytes_legibles($total), $porcentaje);

    if ($porcentaje < 10) {
        return vital_web_resultado(
            'rojo',
            $que_pasa . ' Menos del 10 % libre.',
            'Libere espacio ahora: borre copias antiguas, archivos temporales y cachés o amplíe el plan del hosting antes de que el sitio deje de guardar archivos y bases de datos.'
        );
    }

    if ($porcentaje < 20) {
        return vital_web_resultado(
            'amarillo',
            $que_pasa . ' Menos del 20 % libre.',
            'Programe una limpieza de copias y archivos temporales o amplíe el espacio del hosting para no bajar del 10 % libre.'
        );
    }

    return vital_web_resultado(
        'verde',
        $que_pasa,
        'Mantenga el hábito de limpiar copias antiguas y cachés y vigile el espacio antes de subir archivos grandes o hacer nuevas copias.'
    );
}

function vital_web_comprobar_administradores() {
    if (!function_exists('get_users')) {
        return vital_web_resultado(
            'no comprobable',
            'No se pudo comprobar el número de administradores.',
            'Revise manualmente Usuarios → Todos los usuarios, filtre por rol Administrador y elimine o rebaje las cuentas que no reconozca.'
        );
    }

    $administradores = get_users(array(
        'role'   => 'administrator',
        'fields' => 'ID',
    ));
    $total = is_array($administradores) ? count($administradores) : 0;

    if ($total > 2) {
        return vital_web_resultado(
            'amarillo',
            sprintf('Hay %d cuentas con rol de administrador, más de las dos recomendadas.', $total),
            'Revise manualmente en Usuarios qué cuentas necesitan de verdad el rol de administrador y pase las demás a editor o elimínelas; WordPress no guarda la fecha de última entrada por defecto, así que confirme su actividad con un registro de accesos.'
        );
    }

    return vital_web_resultado(
        'verde',
        sprintf('Hay %d %s con rol de administrador, dentro de lo recomendable.', $total, 1 === $total ? 'cuenta' : 'cuentas'),
        'Revise manualmente de vez en cuando que esas cuentas sigan siendo legítimas y que tengan contraseñas fuertes y verificación en dos pasos; WordPress no guarda la última entrada por defecto.'
    );
}

function vital_web_color_estado($estado) {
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

function vital_web_comprobaciones_ordenadas() {
    return array(
        'wordpress'          => array('etiqueta' => __('Núcleo de WordPress', 'vital-web'), 'funcion' => 'vital_web_comprobar_wordpress'),
        'plugins_temas'      => array('etiqueta' => __('Actualizaciones de plugins y temas', 'vital-web'), 'funcion' => 'vital_web_comprobar_plugins_temas'),
        'plugins_abandonados' => array('etiqueta' => __('Plugins abandonados', 'vital-web'), 'funcion' => 'vital_web_comprobar_plugins_abandonados'),
        'errores_php'        => array('etiqueta' => __('Errores de PHP', 'vital-web'), 'funcion' => 'vital_web_comprobar_errores_php'),
        'certificado_ssl'    => array('etiqueta' => __('Certificado SSL', 'vital-web'), 'funcion' => 'vital_web_comprobar_certificado_ssl'),
        'ultima_copia'       => array('etiqueta' => __('Última copia', 'vital-web'), 'funcion' => 'vital_web_comprobar_ultima_copia'),
        'version_php'        => array('etiqueta' => __('Versión de PHP', 'vital-web'), 'funcion' => 'vital_web_comprobar_version_php'),
        'espacio_disco'      => array('etiqueta' => __('Espacio en disco', 'vital-web'), 'funcion' => 'vital_web_comprobar_espacio_disco'),
        'administradores'    => array('etiqueta' => __('Administradores', 'vital-web'), 'funcion' => 'vital_web_comprobar_administradores'),
    );
}

function vital_web_ejecutar_comprobaciones_ordenadas() {
    $resultados = array();
    foreach (vital_web_comprobaciones_ordenadas() as $clave => $comprobacion) {
        if (is_callable($comprobacion['funcion'])) {
            $resultados[$clave] = call_user_func($comprobacion['funcion']);
        }
    }
    return $resultados;
}

function vital_web_registrar_comprobaciones_en_bitacora() {
    if (!function_exists('vital_web_bitacora_insertar')) {
        return;
    }
    $ejecutado_en = current_time('mysql');
    foreach (vital_web_ejecutar_comprobaciones_ordenadas() as $clave => $resultado) {
        $mensaje = $resultado['que_pasa'] . "\n" . $resultado['que_tocar'];
        vital_web_bitacora_insertar($clave, $resultado['estado'], $mensaje, $ejecutado_en);
    }
}

function vital_web_sustituir_cron_legado() {
    remove_action('vitalweb_cron_diario', 'vital_web_ejecutar_comprobaciones', 10);
}
add_action('init', 'vital_web_sustituir_cron_legado', 20);
add_action('vitalweb_cron_diario', 'vital_web_registrar_comprobaciones_en_bitacora', 10);

function vital_web_get_update_counts() {
    if (!function_exists('get_core_updates') || !function_exists('get_plugin_updates') || !function_exists('get_theme_updates')) {
        vital_web_cargar_admin('update.php');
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

function vital_web_render_comprobaciones() {
    $comprobaciones = vital_web_comprobaciones_ordenadas();
    ?>
    <h2><?php echo esc_html__('Comprobaciones', 'vital-web'); ?></h2>
    <table class="widefat striped">
        <thead>
            <tr>
                <th scope="col"><?php echo esc_html__('Comprobación', 'vital-web'); ?></th>
                <th scope="col"><?php echo esc_html__('Estado', 'vital-web'); ?></th>
                <th scope="col"><?php echo esc_html__('Qué pasa', 'vital-web'); ?></th>
                <th scope="col"><?php echo esc_html__('Qué tocar', 'vital-web'); ?></th>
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
                        <span aria-hidden="true" style="display:inline-block;width:12px;height:12px;border-radius:50%;background:<?php echo esc_attr(vital_web_color_estado($estado)); ?>;vertical-align:middle;margin-right:6px;"></span>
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
