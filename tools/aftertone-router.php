<?php

/*
 * Router for PHP's built-in web server, used by START-AFTERTONE.bat:
 *   (cwd = public)  php -S 127.0.0.1:PORT ..\tools\aftertone-router.php
 *
 * Only plain static assets inside public/ are served directly. Dotfiles,
 * stray PHP files and anything outside public/ are refused; every other
 * request goes through Laravel (public/index.php).
 */

$public = realpath(__DIR__.'/../public');
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));

$deny = static function (): bool {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo 'Not found';

    return true;
};

if ($path !== '' && $path !== '/') {
    // Hidden files/folders (".env", ".git", ".htaccess", "/.well-known/…") and NUL bytes.
    if (str_contains($path, "\0") || preg_match('#(^|/)\.#', $path)) {
        return $deny();
    }

    $file = realpath($public.$path);
    if ($file !== false && is_file($file)) {
        if (! str_starts_with($file, $public.DIRECTORY_SEPARATOR)) {
            return $deny();
        }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $static = ['css', 'js', 'map', 'svg', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'ico', 'mp4', 'webm', 'txt', 'woff', 'woff2', 'json'];
        if (in_array($ext, $static, true)) {
            return false; // let the built-in server send the file
        }
        if ($ext !== 'php' || $file !== $public.DIRECTORY_SEPARATOR.'index.php') {
            return $deny();
        }
    }
}

// PHP's server reports the router itself as the script when a URL ends in its file name,
// which would make Laravel treat "/tools/aftertone-router.php" like "/". Always present
// index.php as the front controller, exactly like Apache/Nginx do.
$_SERVER['SCRIPT_FILENAME'] = $public.DIRECTORY_SEPARATOR.'index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

require $public.DIRECTORY_SEPARATOR.'index.php';
