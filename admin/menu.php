<?php

if (!defined('ABSPATH')) {
    exit;
}

function rutinawp_registrar_menu() {
    add_menu_page(
        'RutinaWP',
        'RutinaWP',
        'manage_options',
        'rutinawp',
        'rutinawp_render_pantalla',
        'dashicons-heart',
        80
    );
}
add_action('admin_menu', 'rutinawp_registrar_menu');

function rutinawp_admin_enqueue($hook) {
    if ('toplevel_page_rutinawp' !== $hook) {
        return;
    }

    wp_register_style(
        'rutinawp-admin',
        RUTINAWP_URL . 'admin/css/rutinawp-admin.css',
        array(),
        RUTINAWP_VERSION
    );
    wp_enqueue_style('rutinawp-admin');

    wp_register_script(
        'rutinawp-admin',
        RUTINAWP_URL . 'admin/js/rutinawp-admin.js',
        array(),
        RUTINAWP_VERSION,
        true
    );
    wp_enqueue_script('rutinawp-admin');
}
add_action('admin_enqueue_scripts', 'rutinawp_admin_enqueue');
