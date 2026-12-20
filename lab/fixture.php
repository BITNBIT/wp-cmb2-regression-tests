<?php
// Only loaded inside the disposable WordPress container.
defined('ABSPATH') || exit;
require_once WP_PLUGIN_DIR . '/cmb2-lab/init.php';
add_filter('use_block_editor_for_post_type', '__return_false');
add_action('cmb2_admin_init', static function () {
    $box = new_cmb2_box([
        'id' => 'bitnbit_lab', 'title' => 'CMB2 regression lab',
        'object_types' => ['post'], 'context' => 'normal', 'priority' => 'high',
    ]);
    $box->add_field(['id' => 'lab_plain', 'name' => 'Plain', 'type' => 'textarea']);
    $box->add_field(['id' => 'lab_html', 'name' => 'HTML', 'type' => 'wysiwyg',
        'options' => ['media_buttons' => false, 'textarea_rows' => 6]]);
});
