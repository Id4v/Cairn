<?php

/*
 * PHP built-in server router for the accessibility audit: serves the assets built into
 * var/a11y/build under /build/, static files from public/, everything else through Symfony.
 */

$root = dirname(__DIR__, 2);
$path = (string) parse_url($_SERVER['REQUEST_URI'], \PHP_URL_PATH);

if (str_starts_with($path, '/build/')) {
    $file = realpath($root.'/var/a11y/build/'.substr($path, \strlen('/build/')));
    if ($file === false || !str_starts_with($file, $root.'/var/a11y/build/') || !is_file($file)) {
        http_response_code(404);

        return true;
    }

    $types = ['js' => 'text/javascript', 'css' => 'text/css', 'woff2' => 'font/woff2', 'svg' => 'image/svg+xml', 'json' => 'application/json'];
    header('Content-Type: '.($types[pathinfo($file, \PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    readfile($file);

    return true;
}

if ($path !== '/' && is_file($root.'/public'.$path)) {
    return false;
}

$_SERVER['SCRIPT_FILENAME'] = $root.'/public/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';

require $root.'/public/index.php';
