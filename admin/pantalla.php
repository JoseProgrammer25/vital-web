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
    $partes = preg_split("/\n+/", $mensaje, 2);
    return trim((string) $partes[0]);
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

function vital_web_bitacora_tiene_tipo() {
    static $tiene = null;
    if (null !== $tiene) {
        return $tiene;
    }
    global $wpdb;
    $tabla = vital_web_tabla_bitacora();
    $columna = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$tabla} LIKE %s", 'tipo'));
    $tiene = !empty($columna);
    return $tiene;
}

function vital_web_obtener_pasadas($limite = 3) {
    global $wpdb;
    $tabla = vital_web_tabla_bitacora();
    $limite = max(1, absint($limite));

    if (vital_web_bitacora_tiene_tipo()) {
        $where = "WHERE tipo = 'comprobacion'";
        $where_fechas = "WHERE tipo = 'comprobacion'";
    } else {
        $where = "WHERE comprobacion NOT IN ('copia_seguridad','restauracion')";
        $where_fechas = $where;
    }

    $fechas = $wpdb->get_col(
        $wpdb->prepare(
            "SELECT ejecutado_en FROM {$tabla} {$where_fechas} GROUP BY ejecutado_en ORDER BY ejecutado_en DESC LIMIT %d",
            $limite
        )
    );

    if (empty($fechas)) {
        return array();
    }

    $placeholders = implode(',', array_fill(0, count($fechas), '%s'));
    $sql = "SELECT id, ejecutado_en, comprobacion, estado, mensaje FROM {$tabla} {$where} AND ejecutado_en IN ($placeholders) ORDER BY ejecutado_en DESC, id ASC";
    $filas = $wpdb->get_results($wpdb->prepare($sql, $fechas), ARRAY_A);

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

function vital_web_obtener_eventos_recientes($limite = 5) {
    global $wpdb;
    $tabla = vital_web_tabla_bitacora();
    $limite = max(1, absint($limite));

    if (vital_web_bitacora_tiene_tipo()) {
        $where = "WHERE tipo = 'evento'";
    } else {
        $where = "WHERE comprobacion IN ('copia_seguridad','restauracion')";
    }

    return $wpdb->get_results(
        $wpdb->prepare(
            "SELECT id, ejecutado_en, comprobacion, estado, mensaje FROM {$tabla} {$where} ORDER BY ejecutado_en DESC, id DESC LIMIT %d",
            $limite
        ),
        ARRAY_A
    );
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
    $eventos_recientes = vital_web_obtener_eventos_recientes(5);
    $estado_general = !empty($filas_ultima) ? vital_web_estado_general($filas_ultima) : 'desconocido';
    $url_historial = add_query_arg(array('page' => 'vital-web', 'historial' => '1'), admin_url('admin.php'));
    $url_resumen = add_query_arg(array('page' => 'vital-web'), admin_url('admin.php'));

    $tarjetas = array();
    $por_clave = array();
    foreach ($filas_ultima as $fila) {
        $clave = isset($fila['comprobacion']) ? (string) $fila['comprobacion'] : '';
        if ('' !== $clave && !isset($por_clave[$clave])) {
            $por_clave[$clave] = $fila;
        }
    }
    foreach (vital_web_comprobaciones_ordenadas() as $clave => $def) {
        if (isset($por_clave[$clave])) {
            $tarjetas[] = $por_clave[$clave];
        } else {
            $tarjetas[] = array(
                'comprobacion' => $clave,
                'estado' => 'desconocido',
                'mensaje' => 'Sin datos en la ?ltima comprobaci?n. Pulsa "Revisar ahora" para actualizarla.',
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

        <div class="vw-card vw-card--full" style="margin-top:16px;">
            <div class="vw-card__head">
                <h2 class="vw-card__title">Actividad reciente</h2>
                <p class="vw-card__desc">Eventos operativos de copias y restauraciones (no son comprobaciones).</p>
            </div>
            <?php if (empty($eventos_recientes)) : ?>
                <p class="vw-empty">No hay actividad reciente.</p>
            <?php else : ?>
                <table class="widefat striped vw-table">
                    <thead>
                        <tr>
                            <th scope="col">Fecha</th>
                            <th scope="col">Evento</th>
                            <th scope="col">Estado</th>
                            <th scope="col">Mensaje</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($eventos_recientes as $ev) :
                            $ev_estado = isset($ev['estado']) ? (string) $ev['estado'] : 'desconocido';
                            $ev_clase = function_exists('vital_web_estado_clase') ? vital_web_estado_clase($ev_estado) : 'vw-status--desconocido';
                            $ev_etiqueta = function_exists('vital_web_estado_etiqueta') ? vital_web_estado_etiqueta($ev_estado) : ucfirst($ev_estado);
                            $ev_nombre = isset($ev['comprobacion']) ? vital_web_etiqueta_comprobacion($ev['comprobacion']) : 'Evento';
                            ?>
                            <tr>
                                <td><?php echo esc_html(mysql2date('d/m/Y H:i', $ev['ejecutado_en'])); ?></td>
                                <td><?php echo esc_html($ev_nombre); ?></td>
                                <td><span class="vw-status-badge <?php echo esc_attr($ev_clase); ?>"><?php echo esc_html($ev_etiqueta); ?></span></td>
                                <td><?php echo esc_html(isset($ev['mensaje']) ? $ev['mensaje'] : ''); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <?php vitalweb_render_backup_section(); ?>
    </div>
    <script>
    (function(){
        setTimeout(function(){
            var notices = document.querySelectorAll('.vital-web-wrap .notice.vw-notice');
            notices.forEach(function(n){
                n.style.transition = 'opacity 0.4s ease';
                n.style.opacity = '0';
                setTimeout(function(){ if (n && n.parentNode) { n.parentNode.removeChild(n); } }, 400);
            });
        }, 10000);
    })();
    </script>
    <?php
}function vitalweb_render_backup_section() {
    if (!function_exists('vitalweb_backup_get_opciones')) {
        return;
    }
    $opciones = vitalweb_backup_get_opciones();
    $estado = vitalweb_backup_estado_ultima();
    $lista = vitalweb_backup_listar();
    $externo = !empty($opciones['externo_activo']);
    $msg = isset($_GET['vw_backup_msg']) ? sanitize_key(wp_unslash($_GET['vw_backup_msg'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $restore_file = isset($_GET['vw_restore_file']) ? sanitize_file_name(wp_unslash($_GET['vw_restore_file'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $restore_err = isset($_GET['vw_restore_err']) ? sanitize_text_field(wp_unslash($_GET['vw_restore_err'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $restore_sum = isset($_GET['vw_restore_sum']) ? sanitize_text_field(wp_unslash($_GET['vw_restore_sum'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $avisos = array(
        'ajustes' => array('success', 'Ajustes de copias guardados.'),
        'creada'  => array('success', 'Copia creada correctamente.'),
        'error'   => array('error', 'La copia no se pudo crear. Revisa la bitácora para ver la causa.'),
        'borrada' => array('success', 'Copia borrada.'),
        'externo' => array('warning', 'Las copias propias están desactivadas porque usas un plugin externo.'),
        'restaurada' => array('success', 'Copia restaurada correctamente. ' . ($restore_sum !== '' ? $restore_sum . '.' : 'La base de datos y wp-content se han recuperado al estado de la copia.')),
        'restaurada_parcial' => array('warning', 'Restauración completada con incidencias. ' . ($restore_sum !== '' ? $restore_sum . '.' : '') . ' Revisa la bitácora para ver el detalle de los archivos fallidos.'),
        'restore_error' => array('error', 'La restauración falló: ' . ($restore_err !== '' ? $restore_err : 'revisa la bitácora para ver el detalle.')),
        'confirmar' => array('warning', 'Confirma la restauración: esta acción sobrescribirá la base de datos y los archivos actuales.'),
    );

    $ultima_ok = ($estado['registro'] && isset($estado['registro']['estado']) && 'verde' === $estado['registro']['estado']);
    $ultima_texto = 'Todavía no hay copias registradas.';
    if (!empty($estado['archivo'])) {
        $ultima_texto = 'Última copia: ' . vital_web_formatear_fecha(gmdate('Y-m-d H:i:s', $estado['archivo']['fecha'])) . ' (' . size_format($estado['archivo']['tamano'], 2) . ')';
        if ($estado['registro'] && isset($estado['registro']['estado']) && 'verde' !== $estado['registro']['estado']) {
            $ultima_texto .= ' - la última ejecución registró un problema.';
        }
    } elseif ($estado['registro']) {
        $ultima_texto = 'Último intento: ' . vital_web_formatear_fecha($estado['registro']['ejecutado_en']) . ' - ' . vital_web_mensaje_resumen($estado['registro']['mensaje']);
    }

    $freq_labels = array(
        'desactivado' => 'Desactivado',
        'daily'       => 'Diariamente',
        'weekly'      => 'Semanalmente',
        'monthly'     => 'Mensualmente',
        'yearly'      => 'Anualmente',
    );
    $prox = wp_next_scheduled('vitalweb_cron_backup');
    ?>
    <div class="vw-section vw-backup-section" id="vw-copias">
        <div class="vw-section__header">
            <div>
                <h2 class="vw-section__title">Copias de seguridad</h2>
                <p class="vw-section__subtitle">Copia completa (base de datos + wp-content). La restauración sobrescribe el sitio actual.</p>
            </div>
            <div class="vw-section__meta">
                <span class="vw-muted"><?php echo esc_html($ultima_texto); ?></span>
            </div>
        </div>

        <div class="vw-backup-body">
            <?php if (isset($avisos[$msg])) : ?>
                <div class="notice notice-<?php echo esc_attr($avisos[$msg][0]); ?> inline vw-notice"><p><?php echo esc_html($avisos[$msg][1]); ?></p></div>
            <?php endif; ?>

            <div class="vw-backup-grid">
                <div class="vw-backup-card">
                    <h3 class="vw-backup-card__title">Ajustes</h3>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="vw-backup-form">
                        <input type="hidden" name="action" value="vitalweb_backup_guardar">
                        <?php wp_nonce_field('vitalweb_backup_ajustes', 'vitalweb_backup_nonce'); ?>

                        <label class="vw-field vw-field--check">
                            <input type="checkbox" name="vital_web_backup[externo_activo]" value="1" <?php checked($externo, true); ?>>
                            <span>Yo uso otro plugin para las copias</span>
                        </label>

                        <label class="vw-field">
                            <span class="vw-field__label">Nombre del plugin externo (ej. UpdraftPlus)</span>
                            <input type="text" class="regular-text" name="vital_web_backup[externo_nombre]" value="<?php echo esc_attr($opciones['externo_nombre']); ?>" placeholder="UpdraftPlus, Akeeba, Duplicator...">
                        </label>

                        <label class="vw-field">
                            <span class="vw-field__label">Frecuencia automática</span>
                            <select name="vital_web_backup[frecuencia]" <?php disabled($externo); ?>>
                                <?php foreach ($freq_labels as $valor => $etiqueta) : ?>
                                    <option value="<?php echo esc_attr($valor); ?>" <?php selected($opciones['frecuencia'], $valor); ?>><?php echo esc_html($etiqueta); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($externo) : ?>
                                <span class="vw-field__help">Desactivada porque usas un plugin externo.</span>
                            <?php elseif ($prox) : ?>
                                <span class="vw-field__help">Próxima copia automática: <?php echo esc_html(vital_web_formatear_fecha(gmdate('Y-m-d H:i:s', $prox + (get_option('gmt_offset') * HOUR_IN_SECONDS)))); ?>.</span>
                            <?php else : ?>
                                <span class="vw-field__help">La copia automática está desactivada.</span>
                            <?php endif; ?>
                        </label>

                        <label class="vw-field">
                            <span class="vw-field__label">Copias a conservar</span>
                            <input type="number" min="1" max="20" name="vital_web_backup[retencion]" value="<?php echo esc_attr((string) $opciones['retencion']); ?>" class="small-text">
                            <span class="vw-field__help">Se guardan las últimas N y se borran las más antiguas.</span>
                        </label>

                        <p class="vw-backup-actions">
                            <button type="submit" class="button button-primary">Guardar ajustes</button>
                        </p>
                    </form>
                </div>

                <div class="vw-backup-card">
                    <h3 class="vw-backup-card__title">Copia manual</h3>
                    <?php if ($externo) : ?>
                        <div class="vw-backup-notice vw-backup-notice--info">
                            <p><strong>Las copias las gestiona <?php echo esc_html($opciones['externo_nombre'] !== '' ? $opciones['externo_nombre'] : 'otro plugin'); ?>.</strong></p>
                            <p>Vital Web no creará copias propias mientras este modo esté activo. Solo comprueba que el plugin indicado esté presente.</p>
                        </div>
                    <?php else : ?>
                        <p class="vw-muted">Crea una copia completa ahora mismo (base de datos + wp-content). Puede tardar según el tamaño del sitio.</p>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="vitalweb_backup_crear">
                            <?php wp_nonce_field('vitalweb_backup_crear', 'vitalweb_backup_crear_nonce'); ?>
                            <button type="submit" class="button button-secondary">
                                <span class="dashicons dashicons-database" aria-hidden="true"></span> Crear copia ahora
                            </button>
                        </form>
                    <?php endif; ?>

                    <div class="vw-backup-state">
                        <span class="vw-badge <?php echo $ultima_ok ? 'vw-badge--ok' : (!empty($estado['archivo']) ? 'vw-badge--aviso' : 'vw-badge--desconocido'); ?>">
                            <?php echo $ultima_ok ? 'Última copia correcta' : (!empty($estado['archivo']) ? 'Copia disponible' : 'Sin copias'); ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="vw-backup-list">
                <h3 class="vw-backup-card__title">Copias guardadas</h3>
                <p class="vw-restore-warning"><span class="dashicons dashicons-warning" aria-hidden="true"></span> <strong>Restaurar está pensado para entornos de prueba.</strong> Sobrescribe la base de datos y los archivos actuales. Antes de restaurar se crea automáticamente una copia de rescate.</p>
                <?php if (empty($lista)) : ?>
                    <p class="vw-muted">No hay copias guardadas en la carpeta de Vital Web.</p>
                <?php else : ?>
                    <table class="widefat striped vw-backup-table">
                        <thead>
                            <tr>
                                <th>Archivo</th>
                                <th>Fecha</th>
                                <th>Tamaño</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($lista as $copia) :
                                $descargar = wp_nonce_url(add_query_arg(array('action' => 'vitalweb_backup_descargar', 'archivo' => $copia['nombre']), admin_url('admin-post.php')), 'vitalweb_backup_descargar_' . $copia['nombre']);
                                $borrar = wp_nonce_url(add_query_arg(array('action' => 'vitalweb_backup_borrar', 'archivo' => $copia['nombre']), admin_url('admin-post.php')), 'vitalweb_backup_borrar_' . $copia['nombre']);
                                $es_confirmar = ($msg === 'confirmar' && $restore_file === $copia['nombre']);
                                ?>
                                <tr>
                                    <td><code><?php echo esc_html($copia['nombre']); ?></code></td>
                                    <td><?php echo esc_html(vital_web_formatear_fecha(gmdate('Y-m-d H:i:s', $copia['fecha']))); ?></td>
                                    <td><?php echo esc_html(size_format($copia['tamano'], 2)); ?></td>
                                    <td class="vw-backup-table__actions">
                                        <a class="button button-small" href="<?php echo esc_url($descargar); ?>">Descargar</a>
                                        <a class="button button-small button-link-delete" href="<?php echo esc_url($borrar); ?>" onclick="return confirm('¿Borrar esta copia? Esta acción no se puede deshacer.');">Borrar</a>
                                        <?php if ($es_confirmar) : ?>
                                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="vw-restore-form">
                                                <input type="hidden" name="action" value="vitalweb_backup_restaurar">
                                                <input type="hidden" name="archivo" value="<?php echo esc_attr($copia['nombre']); ?>">
                                                <input type="hidden" name="vw_confirm_restore" value="RESTAURAR">
                                                <?php wp_nonce_field('vitalweb_backup_restaurar_' . $copia['nombre']); ?>
                                                <button type="submit" class="button button-small vw-btn-restore-confirm">Confirmar restauración</button>
                                                <a class="button button-small" href="<?php echo esc_url(add_query_arg(array('page' => 'vital-web'), admin_url('admin.php'))); ?>">Cancelar</a>
                                                <span class="vw-restore-confirm-text">Se va a sobrescribir la base de datos y wp-content. Se ha creado/creará una copia de rescate antes.</span>
                                            </form>
                                        <?php else : ?>
                                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="vw-restore-form">
                                                <input type="hidden" name="action" value="vitalweb_backup_restaurar">
                                                <input type="hidden" name="archivo" value="<?php echo esc_attr($copia['nombre']); ?>">
                                                <?php wp_nonce_field('vitalweb_backup_restaurar_' . $copia['nombre']); ?>
                                                <button type="submit" class="button button-small vw-btn-restore">Restaurar</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
}