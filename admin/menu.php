<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', function () {
    add_menu_page(
        'Vital Web',
        'Vital Web',
        'manage_options',
        'vital-web',
        'vital_web_render_pantalla',
        'dashicons-clipboard',
        80
    );
});
