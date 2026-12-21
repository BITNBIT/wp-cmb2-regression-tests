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
    $box->add_field(['id' => 'lab_control', 'name' => 'Control (synthetic only)', 'type' => 'wysiwyg',
        'options' => ['media_buttons' => false, 'textarea_rows' => 6]]);
    $box->add_field(['id' => 'lab_html', 'name' => 'HTML', 'type' => 'wysiwyg',
        'options' => ['media_buttons' => false, 'textarea_rows' => 6]]);
    $box->add_field(['id' => 'lab_legacy', 'name' => 'Legacy (pre-slashed)', 'type' => 'wysiwyg',
        'options' => ['media_buttons' => false, 'textarea_rows' => 6]]);
});

// Diagnostic twin. Never installed on a real site. Only the exact synthetic
// path is protected during rendering. Storage and sanitization are unchanged.
add_filter('cmb2_types_esc_wysiwyg', static function ($override, $value, $args) {
    $id = $args['id'] ?? '';
    if (!in_array($id, ['lab_html', 'lab_control'], true) || !is_string($value) || $override !== null) {
        return $override;
    }
    $path = 'C:\\Documenti\\Scuola';
    $GLOBALS['bitnbit_observed'][$id] = [
        'incoming' => strpos($value, $path) !== false,
        'simulation' => strpos(stripslashes($value), $path) !== false,
    ];
    if ($id === 'lab_control' && strpos($value, $path) !== false) {
        return stripslashes(str_replace($path, addslashes($path), $value));
    }
    return $override;
}, 99, 3);

add_action('admin_footer', static function () {
    echo '<div hidden id="bitnbit-observed" data-trace="' .
        esc_attr(wp_json_encode($GLOBALS['bitnbit_observed'] ?? [])) . '"></div>';
});
