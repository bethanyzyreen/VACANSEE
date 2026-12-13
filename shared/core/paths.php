<?php
if (!defined('PAGE_PATH')) {
    $root = str_replace('\\', '/', realpath(__DIR__ . '/../..'));
    $script = str_replace('\\', '/', realpath($_SERVER['SCRIPT_FILENAME']));
    define('PAGE_PATH', ltrim(substr($script, strlen($root)), '/')); 
    define('BASE_URL', substr_count(PAGE_PATH, '/') ? str_repeat('../', substr_count(PAGE_PATH, '/')) : './');
    unset($root, $script);
}