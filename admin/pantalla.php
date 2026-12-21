<?php

if (!defined('ABSPATH')) {
    exit;
}

function vital_web_render_pantalla() {
    if (!current_user_can('manage_options')) {
        return;
    }
    
    ?>
    <div class="wrap">
        <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
        <?php vital_web_render_comprobaciones(); ?>
    </div>
    <?php
}
