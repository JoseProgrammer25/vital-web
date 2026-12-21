<?php

if (!defined('ABSPATH')) {
    exit;
}

function vital_web_render_pantalla() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $mensaje = '';

    if (isset($_SERVER['REQUEST_METHOD']) && 'POST' === $_SERVER['REQUEST_METHOD'] && isset($_POST['vital_web_ejecutar_ahora'])) {
        check_admin_referer('vital_web_ejecutar_ahora', 'vital_web_ejecutar_ahora_nonce');

        if (current_user_can('manage_options')) {
            vital_web_ejecutar_comprobaciones();
            $mensaje = __('Comprobaciones ejecutadas y registradas en la bitácora.', 'vital-web');
        }
    }

    $filas = vital_web_bitacora_leer(array('limit' => 20));
    ?>
    <div class="wrap">
        <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
        <?php vital_web_render_comprobaciones(); ?>

        <h2><?php echo esc_html__('Ejecución manual', 'vital-web'); ?></h2>
        <?php if ('' !== $mensaje) : ?>
            <div class="notice notice-success is-dismissible"><p><?php echo esc_html($mensaje); ?></p></div>
        <?php endif; ?>
        <form method="post">
            <?php wp_nonce_field('vital_web_ejecutar_ahora', 'vital_web_ejecutar_ahora_nonce'); ?>
            <p>
                <button type="submit" name="vital_web_ejecutar_ahora" class="button button-primary">
                    <?php echo esc_html__('Revisar ahora', 'vital-web'); ?>
                </button>
            </p>
        </form>

        <h2><?php echo esc_html__('Bitácora reciente', 'vital-web'); ?></h2>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th scope="col"><?php echo esc_html__('Fecha', 'vital-web'); ?></th>
                    <th scope="col"><?php echo esc_html__('Comprobación', 'vital-web'); ?></th>
                    <th scope="col"><?php echo esc_html__('Estado', 'vital-web'); ?></th>
                    <th scope="col"><?php echo esc_html__('Mensaje', 'vital-web'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($filas)) : ?>
                    <tr>
                        <td colspan="4"><?php echo esc_html__('No hay registros todavía.', 'vital-web'); ?></td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($filas as $fila) : ?>
                        <tr>
                            <td><?php echo esc_html((string) $fila['ejecutado_en']); ?></td>
                            <td><?php echo esc_html((string) $fila['comprobacion']); ?></td>
                            <td><?php echo esc_html((string) $fila['estado']); ?></td>
                            <td><?php echo esc_html((string) $fila['mensaje']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}
