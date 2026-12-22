<?php
/** Generates fresh random keys for local development. Used by zz_setup.bat: php jana_kunci.php <file> */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$f = $argv[1] ?? '';
if (!is_file($f)) { fwrite(STDERR, "File not found: $f\n"); exit(1); }
$s = preg_replace_callback('~__B64__~', fn() => base64_encode(random_bytes(32)), file_get_contents($f));
$s = preg_replace_callback('~__HEX32__~', fn() => bin2hex(random_bytes(32)), $s);
file_put_contents($f, $s);
