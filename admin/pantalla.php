<?php

if (!defined('ABSPATH')) {
    exit;
}

function rutinawp_estado_clase($estado) {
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

function rutinawp_estado_etiqueta($estado) {
    $clase = rutinawp_estado_clase($estado);
    $etiquetas = array(
        'ok' => __('OK', 'rutinawp'),
        'aviso' => __('Warning', 'rutinawp'),
        'problema' => __('Problem', 'rutinawp'),
        'desconocido' => __('Not checkable', 'rutinawp'),
    );
    return isset($etiquetas[$clase]) ? $etiquetas[$clase] : __('Not checkable', 'rutinawp');
}

function rutinawp_estado_general($filas) {
    $nivel = 'ok';
    foreach ($filas as $fila) {
        $clase = rutinawp_estado_clase(isset($fila['estado']) ? $fila['estado'] : '');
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

function rutinawp_estado_general_texto($clase) {
    $textos = array(
        'ok' => __('All good', 'rutinawp'),
        'aviso' => __('There are warnings', 'rutinawp'),
        'problema' => __('There are problems', 'rutinawp'),
        'desconocido' => __('Not enough data', 'rutinawp'),
    );
    return isset($textos[$clase]) ? $textos[$clase] : __('Not enough data', 'rutinawp');
}

function rutinawp_icono_comprobacion($clave) {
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

function rutinawp_formatear_fecha_local($fecha_local) {
    $fecha_local = (string) $fecha_local;
    $ts = strtotime($fecha_local);
    if (!$ts) {
        return $fecha_local;
    }
    return date_i18n('d/m/Y H:i', $ts, true);
}

function rutinawp_formatear_timestamp($epoch) {
    if (!is_numeric($epoch)) {
        return (string) $epoch;
    }
    return wp_date('d/m/Y H:i', (int) $epoch);
}

function rutinawp_mensaje_resumen($mensaje) {
    $mensaje = trim((string) $mensaje);
    if ('' === $mensaje) {
        return '';
    }
    $partes = preg_split("/\n+/", $mensaje, 2);
    return trim((string) $partes[0]);
}

function rutinawp_etiqueta_comprobacion($clave) {
    $definidas = function_exists('rutinawp_comprobaciones_ordenadas') ? rutinawp_comprobaciones_ordenadas() : array();
    if (isset($definidas[$clave]['etiqueta'])) {
        return $definidas[$clave]['etiqueta'];
    }
    $legacy = array(
        'core' => __('WordPress core', 'rutinawp'),
        'plugins' => 'Plugins',
        'themes' => __('Themes', 'rutinawp'),
    );
    if (isset($legacy[$clave])) {
        return $legacy[$clave];
    }
    return ucfirst(str_replace('_', ' ', (string) $clave));
}

function rutinawp_bitacora_tiene_tipo() {
    static $tiene = null;
    if (null !== $tiene) {
        return $tiene;
    }
    global $wpdb;
    $tabla = rutinawp_tabla_bitacora();
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Internal plugin table from rutinawp_tabla_bitacora(); schema check on admin screen, occasional and cheap, no cache needed.
    $columna = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$tabla} LIKE %s", 'tipo'));
    $tiene = !empty($columna);
    return $tiene;
}

function rutinawp_obtener_pasadas($limite = 3) {
    global $wpdb;
    $tabla = rutinawp_tabla_bitacora();
    $limite = max(1, absint($limite));

    if (rutinawp_bitacora_tiene_tipo()) {
        $where = "WHERE tipo = 'comprobacion'";
        $where_fechas = "WHERE tipo = 'comprobacion'";
    } else {
        $where = "WHERE comprobacion NOT IN ('copia_seguridad','restauracion')";
        $where_fechas = $where;
    }

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Internal plugin table from rutinawp_tabla_bitacora(); schema check on admin screen, occasional and cheap, no cache needed.
    $fechas = $wpdb->get_col(
        $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and fixed WHERE clause are internal constants, not user input.
            "SELECT ejecutado_en FROM {$tabla} {$where_fechas} GROUP BY ejecutado_en ORDER BY ejecutado_en DESC LIMIT %d",
            $limite
        )
    );

    if (empty($fechas)) {
        return array();
    }

    $placeholders = implode(',', array_fill(0, count($fechas), '%s'));
    $sql = "SELECT id, ejecutado_en, comprobacion, estado, mensaje FROM {$tabla} {$where} AND ejecutado_en IN ($placeholders) ORDER BY ejecutado_en DESC, id ASC";
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Query is prepared on the previous line; table name and WHERE clause are internal constants, list values use %s placeholders; admin-only diagnostics, no cache needed.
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

function rutinawp_obtener_eventos_recientes($limite = 5) {
    global $wpdb;
    $tabla = rutinawp_tabla_bitacora();
    $limite = max(1, absint($limite));

    if (rutinawp_bitacora_tiene_tipo()) {
        $where = "WHERE tipo = 'evento'";
    } else {
        $where = "WHERE comprobacion IN ('copia_seguridad','restauracion')";
    }

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Internal plugin table from rutinawp_tabla_bitacora(); schema check on admin screen, occasional and cheap, no cache needed.
    return $wpdb->get_results(
        $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and fixed WHERE clause are internal constants, not user input.
            "SELECT id, ejecutado_en, comprobacion, estado, mensaje FROM {$tabla} {$where} ORDER BY ejecutado_en DESC, id DESC LIMIT %d",
            $limite
        ),
        ARRAY_A
    );
}

function rutinawp_render_pantalla() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $mensaje_accion = '';
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslash before sanitizing below.
    $metodo = isset($_SERVER['REQUEST_METHOD']) ? sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD'])) : '';
    $ejecutar_ahora = isset($_POST['rutinawp_ejecutar_ahora']) ? absint($_POST['rutinawp_ejecutar_ahora']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified below; absint sanitizes the flag.
    if ('post' === $metodo && 1 === $ejecutar_ahora) {
        check_admin_referer('rutinawp_ejecutar_ahora', 'rutinawp_ejecutar_ahora_nonce');
        if (current_user_can('manage_options')) {
            rutinawp_ejecutar_comprobaciones();
            $mensaje_accion = __('Checks executed and saved to the log.', 'rutinawp');
        }
    }

    $historial = isset($_GET['historial']) ? sanitize_key(wp_unslash($_GET['historial'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display filter, no data change.
    $ver_todo = ('1' === $historial);
    $limite_pasadas = $ver_todo ? 20 : 3;
    $pasadas = rutinawp_obtener_pasadas($limite_pasadas);
    $ultima_pasada = !empty($pasadas) ? $pasadas[0] : null;
    $filas_ultima = $ultima_pasada ? $ultima_pasada['filas'] : array();
    $eventos_recientes = rutinawp_obtener_eventos_recientes(5);
    $estado_general = !empty($filas_ultima) ? rutinawp_estado_general($filas_ultima) : 'desconocido';
    $url_historial = add_query_arg(array('page' => 'rutinawp', 'historial' => '1'), admin_url('admin.php'));
    $url_resumen = add_query_arg(array('page' => 'rutinawp'), admin_url('admin.php'));

    $tarjetas = array();
    $por_clave = array();
    foreach ($filas_ultima as $fila) {
        $clave = isset($fila['comprobacion']) ? (string) $fila['comprobacion'] : '';
        if ('' !== $clave && !isset($por_clave[$clave])) {
            $por_clave[$clave] = $fila;
        }
    }
    foreach (rutinawp_comprobaciones_ordenadas() as $clave => $def) {
        if (isset($por_clave[$clave])) {
            $tarjetas[] = $por_clave[$clave];
        } else {
            $tarjetas[] = array(
                'comprobacion' => $clave,
                'estado' => 'desconocido',
                'mensaje' => __('No data in the last check. Click "Check now" to update it.', 'rutinawp'),
            );
        }
    }
    ?>
    <div class="wrap rutinawp-wrap">
        <div class="vw-header">
            <div class="vw-header__title">
                <img class="vw-header__logo" src="<?php echo esc_url(RUTINAWP_URL . 'assets/logo.jpeg'); ?>" alt="RutinaWP" width="44" height="44">
                <div>
                    <h1 class="vw-header__name">RutinaWP</h1>
                    <p class="vw-header__tagline"><?php esc_html_e('Health and maintenance for your site', 'rutinawp'); ?></p>
                </div>
            </div>
            <div class="vw-header__actions">
                <div class="vw-status-pill vw-status-pill--<?php echo esc_attr($estado_general); ?>">
                    <span class="vw-status-pill__dot" aria-hidden="true"></span>
                    <span class="vw-status-pill__text"><?php echo esc_html(rutinawp_estado_general_texto($estado_general)); ?></span>
                </div>
                <form method="post" class="vw-header__form">
                    <?php wp_nonce_field('rutinawp_ejecutar_ahora', 'rutinawp_ejecutar_ahora_nonce'); ?>
                    <button type="submit" name="rutinawp_ejecutar_ahora" value="1" class="button button-primary vw-btn-primary">
                        <span class="dashicons dashicons-update" aria-hidden="true"></span>
                        <?php esc_html_e('Check now', 'rutinawp'); ?>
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
                $clase = rutinawp_estado_clase($estado);
                $resumen = rutinawp_mensaje_resumen(isset($tarjeta['mensaje']) ? $tarjeta['mensaje'] : '');
                ?>
                <div class="vw-card vw-card--<?php echo esc_attr($clase); ?>">
                    <div class="vw-card__top">
                        <span class="vw-card__icon dashicons <?php echo esc_attr(rutinawp_icono_comprobacion($clave)); ?>" aria-hidden="true"></span>
                        <span class="vw-badge vw-badge--<?php echo esc_attr($clase); ?>"><?php echo esc_html(rutinawp_estado_etiqueta($estado)); ?></span>
                    </div>
                    <div class="vw-card__name"><?php echo esc_html(rutinawp_etiqueta_comprobacion($clave)); ?></div>
                    <p class="vw-card__summary"><?php echo esc_html($resumen); ?></p>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="vw-section">
            <div class="vw-section__header">
                <div>
                    <h2 class="vw-section__title"><?php esc_html_e('Checks log', 'rutinawp'); ?></h2>
                    <p class="vw-section__subtitle">
                        <?php echo $ver_todo ? esc_html__('Showing the last 20 runs.', 'rutinawp') : esc_html__('Showing the last 3 runs with full detail.', 'rutinawp'); ?>
                    </p>
                </div>
                <div class="vw-section__meta">
                    <?php if ($ultima_pasada) : ?>
                        <?php /* translators: %s: date and time of the last check. */ ?>
                        <span class="vw-muted"><?php echo esc_html(sprintf(__('Last check: %s', 'rutinawp'), rutinawp_formatear_fecha_local($ultima_pasada['ejecutado_en']))); ?></span>
                    <?php endif; ?>
                    <?php $proxima_revision = wp_next_scheduled('rutinawp_cron_diario'); ?>
                    <?php if ($proxima_revision) : ?>
                        <br>
                        <?php /* translators: %s: date and time of the next scheduled check. */ ?>
                        <span class="vw-muted"><?php echo esc_html(sprintf(__('Next check: %s', 'rutinawp'), rutinawp_formatear_timestamp($proxima_revision))); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="vw-log" aria-label="<?php esc_attr_e('Checks log', 'rutinawp'); ?>">
                <?php if (empty($pasadas)) : ?>
                    <div class="vw-empty">
                        <span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
                        <p><?php echo wp_kses_post(__('No records yet. Click <strong>Check now</strong> to create the first run.', 'rutinawp')); ?></p>
                    </div>
                <?php else : ?>
                    <?php foreach ($pasadas as $indice => $pasada) :
                        $es_ultima = (0 === $indice);
                        $clase_general_pasada = rutinawp_estado_general($pasada['filas']);
                        ?>
                        <div class="vw-run <?php echo $es_ultima ? 'vw-run--latest' : 'vw-run--past'; ?>">
                            <div class="vw-run__header">
                                <div class="vw-run__heading">
                                    <?php if ($es_ultima) : ?>
                                        <span class="vw-run__tag"><?php esc_html_e('Latest check', 'rutinawp'); ?></span>
                                    <?php else : ?>
                                        <span class="vw-run__tag vw-run__tag--muted"><?php esc_html_e('Previous check', 'rutinawp'); ?></span>
                                    <?php endif; ?>
                                    <span class="vw-run__date"><?php echo esc_html(rutinawp_formatear_fecha_local($pasada['ejecutado_en'])); ?></span>
                                </div>
                                <div class="vw-run__status vw-run__status--<?php echo esc_attr($clase_general_pasada); ?>">
                                    <span class="vw-status-pill__dot" aria-hidden="true"></span>
                                    <span><?php echo esc_html(rutinawp_estado_general_texto($clase_general_pasada)); ?></span>
                                </div>
                            </div>
                            <div class="vw-run__items">
                                <?php foreach ($pasada['filas'] as $fila) :
                                    $clave = (string) $fila['comprobacion'];
                                    $estado = (string) $fila['estado'];
                                    $clase = rutinawp_estado_clase($estado);
                                    $mensaje = (string) $fila['mensaje'];
                                    $partes = preg_split("/\n+/", $mensaje, 2);
                                    $que_pasa = trim((string) $partes[0]);
                                    $que_tocar = isset($partes[1]) ? trim((string) $partes[1]) : '';
                                    ?>
                                    <div class="vw-item vw-item--<?php echo esc_attr($clase); ?>">
                                        <div class="vw-item__icon">
                                            <span class="dashicons <?php echo esc_attr(rutinawp_icono_comprobacion($clave)); ?>" aria-hidden="true"></span>
                                        </div>
                                        <div class="vw-item__body">
                                            <div class="vw-item__top">
                                                <span class="vw-item__name"><?php echo esc_html(rutinawp_etiqueta_comprobacion($clave)); ?></span>
                                                <span class="vw-badge vw-badge--<?php echo esc_attr($clase); ?>"><?php echo esc_html(rutinawp_estado_etiqueta($estado)); ?></span>
                                            </div>
                                            <p class="vw-item__msg"><?php echo esc_html($que_pasa); ?></p>
                                            <?php if ('' !== $que_tocar) : ?>
                                                <p class="vw-item__action"><span class="vw-item__action-label"><?php esc_html_e('What to do:', 'rutinawp'); ?></span> <?php echo esc_html($que_tocar); ?></p>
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
                    <a class="button button-secondary" href="<?php echo esc_url($url_resumen); ?>"><?php esc_html_e('Show only the last 3', 'rutinawp'); ?></a>
                <?php else : ?>
                    <a class="button button-secondary" href="<?php echo esc_url($url_historial); ?>"><?php esc_html_e('Show full history', 'rutinawp'); ?></a>
                <?php endif; ?>
            </div>
        </div>

        <div class="vw-card vw-card--full">
            <div class="vw-card__head">
                <h2 class="vw-card__title"><?php esc_html_e('Recent activity', 'rutinawp'); ?></h2>
                <p class="vw-card__desc"><?php esc_html_e('Operational events for backups and restores (not checks).', 'rutinawp'); ?></p>
            </div>
            <?php if (empty($eventos_recientes)) : ?>
                <p class="vw-empty"><?php esc_html_e('No recent activity.', 'rutinawp'); ?></p>
            <?php else : ?>
                <table class="widefat striped vw-table">
                    <thead>
                        <tr>
                            <th scope="col"><?php esc_html_e('Date', 'rutinawp'); ?></th>
                            <th scope="col"><?php esc_html_e('Event', 'rutinawp'); ?></th>
                            <th scope="col"><?php esc_html_e('Status', 'rutinawp'); ?></th>
                            <th scope="col"><?php esc_html_e('Message', 'rutinawp'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($eventos_recientes as $ev) :
                            $ev_estado = isset($ev['estado']) ? (string) $ev['estado'] : 'desconocido';
                            $ev_clase = function_exists('rutinawp_estado_clase') ? rutinawp_estado_clase($ev_estado) : 'vw-status--desconocido';
                            $ev_etiqueta = function_exists('rutinawp_estado_etiqueta') ? rutinawp_estado_etiqueta($ev_estado) : ucfirst($ev_estado);
                            $ev_nombre = isset($ev['comprobacion']) ? rutinawp_etiqueta_comprobacion($ev['comprobacion']) : __('Event', 'rutinawp');
                            ?>
                            <tr>
                                <td><?php echo esc_html(rutinawp_formatear_fecha_local($ev['ejecutado_en'])); ?></td>
                                <td><?php echo esc_html($ev_nombre); ?></td>
                                <td><span class="vw-status-badge <?php echo esc_attr($ev_clase); ?>"><?php echo esc_html($ev_etiqueta); ?></span></td>
                                <td><?php echo esc_html(isset($ev['mensaje']) ? $ev['mensaje'] : ''); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <?php rutinawp_render_backup_section(); ?>
    </div>
    <?php
}function rutinawp_render_backup_section() {
    if (!function_exists('rutinawp_backup_get_opciones')) {
        return;
    }
    $opciones = rutinawp_backup_get_opciones();
    $estado = rutinawp_backup_estado_ultima();
    $lista = rutinawp_backup_listar();
    $externo = !empty($opciones['externo_activo']);
    $msg = isset($_GET['vw_backup_msg']) ? sanitize_key(wp_unslash($_GET['vw_backup_msg'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a status notice key set by our own redirect.
    $restore_file = isset($_GET['vw_restore_file']) ? sanitize_file_name(wp_unslash($_GET['vw_restore_file'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only confirmation filename; the restore action itself checks a nonce.
    $restore_err = isset($_GET['vw_restore_err']) ? sanitize_text_field(wp_unslash($_GET['vw_restore_err'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only error message set by our own redirect.
    $restore_sum = isset($_GET['vw_restore_sum']) ? sanitize_text_field(wp_unslash($_GET['vw_restore_sum'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only summary set by our own redirect.
    $avisos = array(
        'ajustes' => array('success', __('Backup settings saved.', 'rutinawp')),
        'creada'  => array('success', __('Backup created successfully.', 'rutinawp')),
        'error'   => array('error', __('The backup could not be created. Check the log for the cause.', 'rutinawp')),
        'borrada' => array('success', __('Backup deleted.', 'rutinawp')),
        'externo' => array('warning', __('Built-in backups are disabled because you use an external plugin.', 'rutinawp')),
        'restaurada' => array('success', __('Backup restored successfully.', 'rutinawp') . ' ' . ($restore_sum !== '' ? $restore_sum . '.' : __('The database and wp-content were restored to the backup state.', 'rutinawp'))),
        'restaurada_parcial' => array('warning', __('Restore completed with issues. ', 'rutinawp') . ($restore_sum !== '' ? $restore_sum . '.' : '') . ' ' . __('Check the log for details on failed files.', 'rutinawp')),
        'restore_error' => array('error', __('Restore failed: ', 'rutinawp') . ($restore_err !== '' ? $restore_err : __('check the log for details.', 'rutinawp'))),
        'confirmar' => array('warning', __('Confirm the restore: this action will overwrite the current database and files.', 'rutinawp')),
    );

    $ultima_ok = ($estado['registro'] && isset($estado['registro']['estado']) && 'verde' === $estado['registro']['estado']);
    /* translators: %1$s: value; %2$s: value. */
    $ultima_texto = __('No backups registered yet.', 'rutinawp');
    if (!empty($estado['archivo'])) {
        /* translators: %1$s: value; %2$s: value. */
        $ultima_texto = sprintf(__('Last backup: %1$s (%2$s)', 'rutinawp'), rutinawp_formatear_timestamp($estado['archivo']['fecha']), size_format($estado['archivo']['tamano'], 2));
        if ($estado['registro'] && isset($estado['registro']['estado']) && 'verde' !== $estado['registro']['estado']) {
            /* translators: %1$s: value; %2$s: value. */
            $ultima_texto .= ' - ' . __('the last run reported a problem.', 'rutinawp');
        }
    } elseif ($estado['registro']) {
        /* translators: %1$s: value; %2$s: value. */
        $ultima_texto = sprintf(__('Last attempt: %1$s - %2$s', 'rutinawp'), rutinawp_formatear_fecha_local($estado['registro']['ejecutado_en']), rutinawp_mensaje_resumen($estado['registro']['mensaje']));
    }

    $freq_labels = array(
        'desactivado' => __('Disabled', 'rutinawp'),
        'daily'       => __('Daily', 'rutinawp'),
        'weekly'      => __('Weekly', 'rutinawp'),
        'monthly'     => __('Monthly', 'rutinawp'),
        'yearly'      => __('Yearly', 'rutinawp'),
    );
    $prox = wp_next_scheduled('rutinawp_cron_backup');
    $dir_error = is_wp_error(rutinawp_backup_directorio());
    ?>
    <div class="vw-section vw-backup-section" id="vw-copias">
        <div class="vw-section__header">
            <div>
                <h2 class="vw-section__title"><?php esc_html_e('Backups', 'rutinawp'); ?></h2>
                <p class="vw-section__subtitle"><?php esc_html_e('Full backup (database + wp-content). Restoring overwrites the current site.', 'rutinawp'); ?></p>
            </div>
            <div class="vw-section__meta">
                <span class="vw-muted"><?php echo esc_html($ultima_texto); ?></span>
            </div>
        </div>

        <div class="vw-backup-body">
            <?php if (isset($avisos[$msg])) : ?>
                <div class="notice notice-<?php echo esc_attr($avisos[$msg][0]); ?> inline vw-notice"><p><?php echo esc_html($avisos[$msg][1]); ?></p></div>
            <?php endif; ?>
            <?php if ($dir_error) : ?>
                <div class="notice notice-error inline vw-notice"><p><?php esc_html_e('The backups folder could not be created or protected inside wp-content/rutinawp-backups. Backups and restores are unavailable until this is fixed.', 'rutinawp'); ?></p></div>
            <?php endif; ?>

            <div class="vw-backup-grid">
                <div class="vw-backup-card">
                    <h3 class="vw-backup-card__title"><?php esc_html_e('Settings', 'rutinawp'); ?></h3>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="vw-backup-form">
                        <input type="hidden" name="action" value="rutinawp_backup_guardar">
                        <?php wp_nonce_field('rutinawp_backup_ajustes', 'rutinawp_backup_nonce'); ?>

                        <label class="vw-field vw-field--check">
                            <input type="checkbox" name="rutinawp_backup[externo_activo]" value="1" <?php checked($externo, true); ?>>
                            <span><?php esc_html_e('I use another plugin for backups', 'rutinawp'); ?></span>
                        </label>

                        <label class="vw-field">
                            <span class="vw-field__label"><?php esc_html_e('External plugin name (e.g. UpdraftPlus)', 'rutinawp'); ?></span>
                            <input type="text" class="regular-text" name="rutinawp_backup[externo_nombre]" value="<?php echo esc_attr($opciones['externo_nombre']); ?>" placeholder="UpdraftPlus, Akeeba, Duplicator...">
                        </label>

                        <label class="vw-field">
                            <span class="vw-field__label"><?php esc_html_e('Automatic frequency', 'rutinawp'); ?></span>
                            <select name="rutinawp_backup[frecuencia]" <?php disabled($externo); ?>>
                                <?php foreach ($freq_labels as $valor => $etiqueta) : ?>
                                    <option value="<?php echo esc_attr($valor); ?>" <?php selected($opciones['frecuencia'], $valor); ?>><?php echo esc_html($etiqueta); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($externo) : ?>
                                <?php /* translators: %s: value. */ ?>
                                <span class="vw-field__help"><?php esc_html_e('Disabled because you use an external plugin.', 'rutinawp'); ?></span>
                            <?php elseif ($prox) : ?>
                                <?php /* translators: %s: date and time of the next automatic backup. */ ?>
                                <span class="vw-field__help"><?php echo esc_html(sprintf(__('Next automatic backup: %s.', 'rutinawp'), rutinawp_formatear_timestamp($prox))); ?></span>
                            <?php else : ?>
                                <span class="vw-field__help"><?php esc_html_e('Automatic backups are disabled.', 'rutinawp'); ?></span>
                            <?php endif; ?>
                        </label>

                        <label class="vw-field">
                            <span class="vw-field__label"><?php esc_html_e('Backups to keep', 'rutinawp'); ?></span>
                            <input type="number" min="1" max="20" name="rutinawp_backup[retencion]" value="<?php echo esc_attr((string) $opciones['retencion']); ?>" class="small-text">
                            <span class="vw-field__help"><?php esc_html_e('The last N backups are kept and older ones are deleted.', 'rutinawp'); ?></span>
                        </label>

                        <label class="vw-field vw-field--check">
                            <input type="checkbox" name="rutinawp_backup[abandonados_optin]" value="1" <?php checked(!empty($opciones['abandonados_optin']), true); ?>>
                            <span><?php esc_html_e('Send active plugin slugs to wordpress.org', 'rutinawp'); ?></span>
                        </label>
                        <span class="vw-field__help"><?php esc_html_e('Only the folder slugs of active plugins are sent to wordpress.org to check for abandoned plugins (WordPress core also sends standard locale and version parameters, as detailed in the readme). Disabled by default. The daily check runs via WP-Cron whether or not this option is enabled.', 'rutinawp'); ?></span>

                        <p class="vw-backup-actions">
                            <button type="submit" class="button button-primary"><?php esc_html_e('Save settings', 'rutinawp'); ?></button>
                        </p>
                    </form>
                </div>

                <div class="vw-backup-card">
                    <?php /* translators: %s: value. */ ?>
                    <h3 class="vw-backup-card__title"><?php esc_html_e('Manual backup', 'rutinawp'); ?></h3>
                    <?php if ($externo) : ?>
                        <div class="vw-backup-notice vw-backup-notice--info">
                            <?php /* translators: %s: name of the external backup plugin. */ ?>
                            <p><strong><?php echo esc_html(sprintf(__('Backups are managed by %s.', 'rutinawp'), $opciones['externo_nombre'] !== '' ? $opciones['externo_nombre'] : __('another plugin', 'rutinawp'))); ?></strong></p>
                            <p><?php esc_html_e('RutinaWP will not create its own backups while this mode is active. It only checks that the indicated plugin is present.', 'rutinawp'); ?></p>
                        </div>
                    <?php else : ?>
                        <p class="vw-muted"><?php esc_html_e('Create a full backup now (database + wp-content). It may take a while depending on site size.', 'rutinawp'); ?></p>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="rutinawp_backup_crear">
                            <?php wp_nonce_field('rutinawp_backup_crear', 'rutinawp_backup_crear_nonce'); ?>
                            <button type="submit" class="button button-secondary">
                                <span class="dashicons dashicons-database" aria-hidden="true"></span> <?php esc_html_e('Create backup now', 'rutinawp'); ?>
                            </button>
                        </form>
                    <?php endif; ?>

                    <div class="vw-backup-state">
                        <span class="vw-badge <?php echo $ultima_ok ? 'vw-badge--ok' : (!empty($estado['archivo']) ? 'vw-badge--aviso' : 'vw-badge--desconocido'); ?>">
                            <?php echo $ultima_ok ? esc_html__('Last backup OK', 'rutinawp') : (!empty($estado['archivo']) ? esc_html__('Backup available', 'rutinawp') : esc_html__('No backups', 'rutinawp')); ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="vw-backup-list">
                <h3 class="vw-backup-card__title"><?php esc_html_e('Saved backups', 'rutinawp'); ?></h3>
                <p class="vw-restore-warning"><span class="dashicons dashicons-warning" aria-hidden="true"></span> <strong><?php esc_html_e('Restore is intended for test environments.', 'rutinawp'); ?></strong> <?php esc_html_e('It overwrites the current database and files. A rescue backup is created automatically before restoring.', 'rutinawp'); ?></p>
                <?php if (empty($lista)) : ?>
                    <p class="vw-muted"><?php esc_html_e('No backups stored in the RutinaWP folder.', 'rutinawp'); ?></p>
                <?php else : ?>
                    <table class="widefat striped vw-backup-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('File', 'rutinawp'); ?></th>
                                <th><?php esc_html_e('Date', 'rutinawp'); ?></th>
                                <th><?php esc_html_e('Size', 'rutinawp'); ?></th>
                                <th><?php esc_html_e('Actions', 'rutinawp'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($lista as $copia) :
                                $descargar = wp_nonce_url(add_query_arg(array('action' => 'rutinawp_backup_descargar', 'archivo' => $copia['nombre']), admin_url('admin-post.php')), 'rutinawp_backup_descargar_' . $copia['nombre']);
                                $borrar = wp_nonce_url(add_query_arg(array('action' => 'rutinawp_backup_borrar', 'archivo' => $copia['nombre']), admin_url('admin-post.php')), 'rutinawp_backup_borrar_' . $copia['nombre']);
                                $es_confirmar = ($msg === 'confirmar' && $restore_file === $copia['nombre']);
                                ?>
                                <tr>
                                    <td><code><?php echo esc_html($copia['nombre']); ?></code></td>
                                    <td><?php echo esc_html(rutinawp_formatear_timestamp($copia['fecha'])); ?></td>
                                    <td><?php echo esc_html(size_format($copia['tamano'], 2)); ?></td>
                                    <td class="vw-backup-table__actions">
                                        <a class="button button-small" href="<?php echo esc_url($descargar); ?>"><?php esc_html_e('Download', 'rutinawp'); ?></a>
                                        <a class="button button-small button-link-delete" href="<?php echo esc_url($borrar); ?>" data-rutinawp-confirm="<?php echo esc_attr(__('Delete this backup? This action cannot be undone.', 'rutinawp')); ?>"><?php esc_html_e('Delete', 'rutinawp'); ?></a>
                                        <?php if ($es_confirmar) : ?>
                                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="vw-restore-form">
                                                <input type="hidden" name="action" value="rutinawp_backup_restaurar">
                                                <input type="hidden" name="archivo" value="<?php echo esc_attr($copia['nombre']); ?>">
                                                <input type="hidden" name="vw_confirm_restore" value="RESTAURAR">
                                                <?php wp_nonce_field('rutinawp_backup_restaurar_' . $copia['nombre']); ?>
                                                <button type="submit" class="button button-small vw-btn-restore-confirm"><?php esc_html_e('Confirm restore', 'rutinawp'); ?></button>
                                                <a class="button button-small" href="<?php echo esc_url(add_query_arg(array('page' => 'rutinawp'), admin_url('admin.php'))); ?>"><?php esc_html_e('Cancel', 'rutinawp'); ?></a>
                                                <span class="vw-restore-confirm-text"><?php esc_html_e('The database and wp-content will be overwritten. A rescue backup has been/will be created first.', 'rutinawp'); ?></span>
                                            </form>
                                        <?php else : ?>
                                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="vw-restore-form">
                                                <input type="hidden" name="action" value="rutinawp_backup_restaurar">
                                                <input type="hidden" name="archivo" value="<?php echo esc_attr($copia['nombre']); ?>">
                                                <?php wp_nonce_field('rutinawp_backup_restaurar_' . $copia['nombre']); ?>
                                                <button type="submit" class="button button-small vw-btn-restore"><?php esc_html_e('Restore', 'rutinawp'); ?></button>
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