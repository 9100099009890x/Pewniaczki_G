<?php
declare(strict_types=1);
$path=rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
if (str_starts_with($path,'/api/')) { require dirname(__DIR__).'/private/api.php'; return true; }
if ($path === '/api') { require dirname(__DIR__).'/private/api.php';return true; }
if (strpos($path,'..')!==false || preg_match('~^/(?:private|tools|database)/~',$path)) {http_response_code(404);return true;}
$file=__DIR__.$path;
if ($path!=='/' && is_file($file)) return false;
header('Content-Type: text/html; charset=utf-8');
readfile(__DIR__.'/index.html');
return true;
