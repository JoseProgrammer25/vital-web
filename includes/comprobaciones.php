<?php

if (!defined('ABSPATH')) {
    exit;
}

function vital_web_get_update_counts() {
    if (!function_exists('get_core_updates')) {
        require_once ABSPATH . 'wp-admin/includes/update.php';
    }

    $core_counts = 0;
    $plugin_counts = 0;
    $theme_counts = 0;

    $core_updates = get_core_updates();
    if (is_array($core_updates)) {
        foreach ($core_updates as $update) {
            $response = isset($update->response) ? $update->response : '';
            if ('latest' !== $response) {
                $core_counts++;
            }
        }
    }

    $plugin_updates = get_plugin_updates();
    if (is_array($plugin_updates)) {
        foreach ($plugin_updates as $update) {
            $response = isset($update->response) ? $update->response : '';
            if ('latest' !== $response) {
                $plugin_counts++;
            }
        }
    }

    $theme_updates = get_theme_updates();
    if (is_array($theme_updates)) {
        foreach ($theme_updates as $update) {
            $response = isset($update['response']) ? $update['response'] : '';
            if ('latest' !== $response) {
                $theme_counts++;
            }
        }
    }

    return array(
        'core'    => $core_counts,
        'plugins' => $plugin_counts,
        'themes'  => $theme_counts,
    );
}

function vital_web_render_comprobaciones() {
    $counts = vital_web_get_update_counts();
    $rows = array(
        array(
            'label' => __('Núcleo de WordPress', 'vital-web'),
            'count' => $counts['core'],
        ),
        array(
            'label' => __('Plugins', 'vital-web'),
            'count' => $counts['plugins'],
        ),
        array(
            'label' => __('Temas', 'vital-web'),
            'count' => $counts['themes'],
        ),
    );

    ?>
    <h2><?php echo esc_html__('Comprobaciones', 'vital-web'); ?></h2>
    <table class="widefat striped">
        <thead>
            <tr>
                <th scope="col"><?php echo esc_html__('Elemento', 'vital-web'); ?></th>
                <th scope="col"><?php echo esc_html__('Pendientes', 'vital-web'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $row) : ?>
                <tr>
                    <td><?php echo esc_html((string) $row['label']); ?></td>
                    <td><?php echo esc_html((string) $row['count']); ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php
}
