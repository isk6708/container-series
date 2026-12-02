<?php

/*
 | Router for PHP's built-in web server (local development only):
 |
 |   php -S localhost:8126 -t public dev-router.php
 |
 | Real files under public/ (favicon, robots.txt, css...) are served as-is;
 | every other request goes to Laravel's front controller.
 */
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/');

if ($uri !== '/' && is_file(__DIR__.'/public'.$uri)) {
    return false;
}

require_once __DIR__.'/public/index.php';
