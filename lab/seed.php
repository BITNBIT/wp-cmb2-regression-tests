<?php
// CLI only. Simulates a value saved with extra slashes by older code: the database keeps addslashes($value).
if (PHP_SAPI !== 'cli') { exit(1); }
$_SERVER['HTTP_HOST'] = '127.0.0.1';
require '/var/www/html/wp-load.php';
$id = (int) $argv[1];
$value = base64_decode($argv[2] ?? '', true);
if (!$id || get_post_type($id) !== 'post' || !is_string($value)) { exit(2); }
update_post_meta($id, 'lab_legacy', wp_slash(addslashes($value)));
echo 'LABSEED:' . (get_post_meta($id, 'lab_legacy', true) === addslashes($value) ? 'ok' : 'ko');
