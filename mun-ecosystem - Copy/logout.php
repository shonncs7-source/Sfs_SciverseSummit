<?php
require_once __DIR__ . '/config.php';
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();
$root = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/\\');
$root = $root === '' || $root === '/' || $root === '\\' ? '' : $root . '/';
redirect($root . 'index.php');
