<?php

if (!defined('ABSPATH')) {
    exit;
}

function vital_web_registrar_menu() {
    $hook = add_menu_page(
        'Vital Web',
        'Vital Web',
        'manage_options',
        'vital-web',
        'vital_web_render_pantalla',
        'dashicons-clipboard',
        80
    );

    add_action('load-' . $hook, 'vital_web_cargar_pantalla');
}
add_action('admin_menu', 'vital_web_registrar_menu');

function vital_web_cargar_pantalla() {
    add_action('admin_enqueue_scripts', 'vital_web_admin_enqueue');
}

function vital_web_admin_enqueue($hook) {
    if ('toplevel_page_vital-web' !== $hook) {
        return;
    }

    wp_enqueue_style(
        'vital-web-admin',
        VITALWEB_URL . 'admin/css/vital-web-admin.css',
        array(),
        VITALWEB_VERSION
    );
}
