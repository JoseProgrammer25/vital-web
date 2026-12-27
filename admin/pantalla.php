<?php

if (!defined('ABSPATH')) {
    exit;
}

function vital_web_estado_clase($estado) {
    $estado = strtolower(trim((string) $estado));
    $mapa = array(
        'verde' => 'ok',
        'ok' => 'ok',
        'amarillo' => 'aviso',
        'aviso' => 'aviso',
        'rojo' => 'problema',
        'no comprobable' => 'desconocido',
    );
    return isset($mapa[$estado]) ? $mapa[$estado] : 'desconocido';
}

function vital_web_estado_etiqueta($estado) {
    $clase = vital_web_estado_clase($estado);
    $etiquetas = array(
        'ok' => 'En orden',
        'aviso' => 'Aviso',
        'problema' => 'Problema',
        'desconocido' => 'No comprobable',
    );
    return isset($etiquetas[$clase]) ? $etiquetas[$clase] : 'No comprobable';
}

function vital_web_estado_general($filas) {
    $nivel = 'ok';
    foreach ($filas as $fila) {
        $clase = vital_web_estado_clase(isset($fila['estado']) ? $fila['estado'] : '');
        if ('problema' === $clase) {
            return 'problema';
        }
        if ('aviso' === $clase) {
            $nivel = 'aviso';
        }
        if ('desconocido' === $clase && 'ok' === $nivel) {
            $nivel = 'desconocido';
        }
    }
    return $nivel;
}

function vital_web_estado_general_texto($clase) {
    $textos = array(
        'ok' => 'Todo en orden',
        'aviso' => 'Hay avisos',
        'problema' => 'Hay problemas',
        'desconocido' => 'Sin datos suficientes',
    );
    return isset($textos[$clase]) ? $textos[$clase] : 'Sin datos suficientes';
}

function vital_web_icono_comprobacion($clave) {
    $iconos = array(
        'wordpress' => 'dashicons-wordpress',
        'plugins_temas' => 'dashicons-admin-plugins',
        'plugins_abandonados' => 'dashicons-warning',
        'errores_php' => 'dashicons-editor-code',
        'certificado_ssl' => 'dashicons-lock',
        'ultima_copia' => 'dashicons-database',
        'version_php' => 'dashicons-media-code',
        'espacio_disco' => 'dashicons-portfolio',
        'administradores' => 'dashicons-admin-users',
        'core' => 'dashicons-wordpress',
        'plugins' => 'dashicons-admin-plugins',
        'themes' => 'dashicons-admin-appearance',
    );
    return isset($iconos[$clave]) ? $iconos[$clave] : 'dashicons-yes-alt';
}

function vital_web_etiqueta_comprobacion($clave) {
    $definidas = function_exists('vital_web_comprobaciones_ordenadas') ? vital_web_comprobaciones_ordenadas() : array();
    if (isset($definidas[$clave]['etiqueta'])) {
        return $definidas[$clave]['etiqueta'];
    }
    $legacy = array(
        'core' => 'Núcleo de WordPress',
        'plugins' => 'Plugins',
        'themes' => 'Temas',
    );
    if (isset($legacy[$clave])) {
        return $legacy[$clave];
    }
    return ucfirst(str_replace('_', ' ', (string) $clave));
}

function vital_web_obtener_pasadas($limite = 3) {
    global $wpdb;
    $tabla = vital_web_tabla_bitacora();
    $limite = max(1, absint($limite));

    $fechas = $wpdb->get_col(
        $wpdb->prepare(
            "SELECT ejecutado_en FROM {$tabla} GROUP BY ejecutado_en ORDER BY ejecutado_en DESC LIMIT %d",
            $limite
        )
    );

    if (empty($fechas)) {
        return array();
    }

    $placeholders = implode(',', array_fill(0, count($fechas), '%s'));
    $sql = "SELECT id, ejecutado_en, comprobacion, estado, mensaje
            FROM {$tabla}
            WHERE ejecutado_en IN ($placeholders)
            ORDER BY ejecutado_en DESC, id ASC";
    $filas = $wpdb->get_results($wpdb->prepare($sql, $fechas), ARRAY_A);
    if (!is_array($filas)) {
        return array();
    }

    $pasadas = array();
    foreach ($filas as $fila) {
        $clave = (string) $fila['ejecutado_en'];
        if (!isset($pasadas[$clave])) {
            $pasadas[$clave] = array(
                'ejecutado_en' => $clave,
                'filas' => array(),
            );
        }
        $pasadas[$clave]['filas'][] = $fila;
    }
    return array_values($pasadas);
}

function vital_web_formatear_fecha($mysql_datetime) {
    $ts = strtotime((string) $mysql_datetime);
    if (!$ts) {
        return (string) $mysql_datetime;
    }
    return date_i18n('d/m/Y H:i', $ts);
}

function vital_web_mensaje_resumen($mensaje) {
    $mensaje = trim((string) $mensaje);
    if ('' === $mensaje) {
        return '';
    }
    $partes = preg_split("/\n+/", $mensaje);
    $primera = trim((string) $partes[0]);
    if (strlen($primera) > 140) {
        return substr($primera, 0, 137) . '...';
    }
    return $primera;
}

function vital_web_render_pantalla() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $mensaje_accion = '';
    if (isset($_SERVER['REQUEST_METHOD']) && 'POST' === $_SERVER['REQUEST_METHOD'] && isset($_POST['vital_web_ejecutar_ahora'])) {
        check_admin_referer('vital_web_ejecutar_ahora', 'vital_web_ejecutar_ahora_nonce');
        if (current_user_can('manage_options')) {
            vital_web_ejecutar_comprobaciones();
            $mensaje_accion = 'Comprobaciones ejecutadas y guardadas en la bitácora.';
        }
    }

    $ver_todo = isset($_GET['historial']) && '1' === $_GET['historial']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $limite_pasadas = $ver_todo ? 20 : 3;
    $pasadas = vital_web_obtener_pasadas($limite_pasadas);
    $ultima_pasada = !empty($pasadas) ? $pasadas[0] : null;
    $filas_ultima = $ultima_pasada ? $ultima_pasada['filas'] : array();
    $estado_general = !empty($filas_ultima) ? vital_web_estado_general($filas_ultima) : 'desconocido';
    $url_historial = add_query_arg(array('page' => 'vital-web', 'historial' => '1'), admin_url('admin.php'));
    $url_resumen = add_query_arg(array('page' => 'vital-web'), admin_url('admin.php'));

    $tarjetas = array();
    if (!empty($filas_ultima)) {
        foreach ($filas_ultima as $fila) {
            $tarjetas[] = $fila;
        }
    } else {
        foreach (vital_web_comprobaciones_ordenadas() as $clave => $def) {
            $tarjetas[] = array(
                'comprobacion' => $clave,
                'estado' => 'desconocido',
                'mensaje' => 'Aún no hay datos. Pulsa «Revisar ahora» para ejecutar la primera comprobación.',
            );
        }
    }
    ?>
    <div class="wrap vital-web-wrap">
        <div class="vw-header">
            <div class="vw-header__title">
                <span class="vw-header__icon dashicons dashicons-heart" aria-hidden="true"></span>
                <div>
                    <h1 class="vw-header__name">Vital Web</h1>
                    <p class="vw-header__tagline">Salud y mantenimiento de tu sitio</p>
                </div>
            </div>
            <div class="vw-header__actions">
                <div class="vw-status-pill vw-status-pill--<?php echo esc_attr($estado_general); ?>">
                    <span class="vw-status-pill__dot" aria-hidden="true"></span>
                    <span class="vw-status-pill__text"><?php echo esc_html(vital_web_estado_general_texto($estado_general)); ?></span>
                </div>
                <form method="post" class="vw-header__form">
                    <?php wp_nonce_field('vital_web_ejecutar_ahora', 'vital_web_ejecutar_ahora_nonce'); ?>
                    <button type="submit" name="vital_web_ejecutar_ahora" class="button button-primary vw-btn-primary">
                        <span class="dashicons dashicons-update" aria-hidden="true"></span>
                        Revisar ahora
                    </button>
                </form>
            </div>
        </div>

        <?php if ('' !== $mensaje_accion) : ?>
            <div class="notice notice-success is-dismissible vw-notice"><p><?php echo esc_html($mensaje_accion); ?></p></div>
        <?php endif; ?>

        <div class="vw-cards">
            <?php foreach ($tarjetas as $tarjeta) :
                $clave = isset($tarjeta['comprobacion']) ? (string) $tarjeta['comprobacion'] : '';
                $estado = isset($tarjeta['estado']) ? (string) $tarjeta['estado'] : '';
                $clase = vital_web_estado_clase($estado);
                $resumen = vital_web_mensaje_resumen(isset($tarjeta['mensaje']) ? $tarjeta['mensaje'] : '');
                ?>
                <div class="vw-card vw-card--<?php echo esc_attr($clase); ?>">
                    <div class="vw-card__top">
                        <span class="vw-card__icon dashicons <?php echo esc_attr(vital_web_icono_comprobacion($clave)); ?>" aria-hidden="true"></span>
                        <span class="vw-badge vw-badge--<?php echo esc_attr($clase); ?>"><?php echo esc_html(vital_web_estado_etiqueta($estado)); ?></span>
                    </div>
                    <div class="vw-card__name"><?php echo esc_html(vital_web_etiqueta_comprobacion($clave)); ?></div>
                    <p class="vw-card__summary"><?php echo esc_html($resumen); ?></p>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="vw-section">
            <div class="vw-section__header">
                <div>
                    <h2 class="vw-section__title">Bitácora de comprobaciones</h2>
                    <p class="vw-section__subtitle">
                        <?php echo $ver_todo ? 'Mostrando las últimas 20 pasadas.' : 'Mostrando las 3 últimas pasadas con todo su detalle.'; ?>
                    </p>
                </div>
                <div class="vw-section__meta">
                    <?php if ($ultima_pasada) : ?>
                        <span class="vw-muted">Última revisión: <?php echo esc_html(vital_web_formatear_fecha($ultima_pasada['ejecutado_en'])); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="vw-log" aria-label="Bitácora de comprobaciones">
                <?php if (empty($pasadas)) : ?>
                    <div class="vw-empty">
                        <span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
                        <p>No hay registros todavía. Pulsa <strong>Revisar ahora</strong> para crear la primera pasada.</p>
                    </div>
                <?php else : ?>
                    <?php foreach ($pasadas as $indice => $pasada) :
                        $es_ultima = (0 === $indice);
                        $clase_general_pasada = vital_web_estado_general($pasada['filas']);
                        ?>
                        <div class="vw-run <?php echo $es_ultima ? 'vw-run--latest' : 'vw-run--past'; ?>">
                            <div class="vw-run__header">
                                <div class="vw-run__heading">
                                    <?php if ($es_ultima) : ?>
                                        <span class="vw-run__tag">Última comprobación</span>
                                    <?php else : ?>
                                        <span class="vw-run__tag vw-run__tag--muted">Comprobación anterior</span>
                                    <?php endif; ?>
                                    <span class="vw-run__date"><?php echo esc_html(vital_web_formatear_fecha($pasada['ejecutado_en'])); ?></span>
                                </div>
                                <div class="vw-run__status vw-run__status--<?php echo esc_attr($clase_general_pasada); ?>">
                                    <span class="vw-status-pill__dot" aria-hidden="true"></span>
                                    <span><?php echo esc_html(vital_web_estado_general_texto($clase_general_pasada)); ?></span>
                                </div>
                            </div>
                            <div class="vw-run__items">
                                <?php foreach ($pasada['filas'] as $fila) :
                                    $clave = (string) $fila['comprobacion'];
                                    $estado = (string) $fila['estado'];
                                    $clase = vital_web_estado_clase($estado);
                                    $mensaje = (string) $fila['mensaje'];
                                    $partes = preg_split("/\n+/", $mensaje, 2);
                                    $que_pasa = trim((string) $partes[0]);
                                    $que_tocar = isset($partes[1]) ? trim((string) $partes[1]) : '';
                                    ?>
                                    <div class="vw-item vw-item--<?php echo esc_attr($clase); ?>">
                                        <div class="vw-item__icon">
                                            <span class="dashicons <?php echo esc_attr(vital_web_icono_comprobacion($clave)); ?>" aria-hidden="true"></span>
                                        </div>
                                        <div class="vw-item__body">
                                            <div class="vw-item__top">
                                                <span class="vw-item__name"><?php echo esc_html(vital_web_etiqueta_comprobacion($clave)); ?></span>
                                                <span class="vw-badge vw-badge--<?php echo esc_attr($clase); ?>"><?php echo esc_html(vital_web_estado_etiqueta($estado)); ?></span>
                                            </div>
                                            <p class="vw-item__msg"><?php echo esc_html($que_pasa); ?></p>
                                            <?php if ('' !== $que_tocar) : ?>
                                                <p class="vw-item__action"><span class="vw-item__action-label">Qué hacer:</span> <?php echo esc_html($que_tocar); ?></p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div class="vw-log-footer">
                <?php if ($ver_todo) : ?>
                    <a class="button button-secondary" href="<?php echo esc_url($url_resumen); ?>">Ver solo las 3 últimas</a>
                <?php else : ?>
                    <a class="button button-secondary" href="<?php echo esc_url($url_historial); ?>">Ver historial completo</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
}
