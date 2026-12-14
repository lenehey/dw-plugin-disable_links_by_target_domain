<?php
/** Private autoloader for the bundled MIT HTML5 parser; no Composer installation needed. */
if (!defined('DOKU_INC')) die();
require_once __DIR__ . '/html5-entities.php';
spl_autoload_register(static function (string $class): void {
    $prefix = 'DlbtdVendor\\Masterminds\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) return;
    $file = __DIR__ . '/html5/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) require_once $file;
});
