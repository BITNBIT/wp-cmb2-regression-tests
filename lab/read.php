<?php
// CLI only. Read back through the ordinary metadata API without another HTTP endpoint.
if (PHP_SAPI !== 'cli') { exit(1); }
$_SERVER['HTTP_HOST'] = '127.0.0.1';
require '/var/www/html/wp-load.php';
$id = (int) $argv[1];
if (!$id || get_post_type($id) !== 'post') { exit(2); }
echo 'LABRESULT:' . wp_json_encode([
    'wp' => get_bloginfo('version'), 'php' => PHP_VERSION,
    'lab_plain' => get_post_meta($id, 'lab_plain', true),
    'lab_control' => get_post_meta($id, 'lab_control', true),
    'lab_html' => get_post_meta($id, 'lab_html', true),
]);
