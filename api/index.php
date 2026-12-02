<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (PHP_SAPI === 'cli-server' && in_array($path, ['/style.css','/Tennis.png','/images/analyse-video.webp',
    '/images/arbitrage.webp','/images/court.webp','/images/outils-analyse.webp'], true)) { return false; }
$pages = ['index','actualites','tournois','admin','compte','espace-membre'];
$page = $_GET['page_club'] ?? ($path === '/' ? 'index' : preg_replace('~^/([^/]+?)(?:\.php)?$~', '$1', $path));
$aliases = ['calendrier'=>['tournois','calendrier'],'connexion'=>['compte','connexion'],
    'inscription'=>['compte','inscription'],'rejoindre'=>['compte','rejoindre']];
if (is_string($page) && isset($aliases[$page])) { [$page, $_GET['vue']] = $aliases[$page]; }
if (!in_array($page, $pages, true)) { http_response_code(404); exit('Page introuvable.'); }
$_SERVER['SCRIPT_NAME'] = '/' . $page . '.php';
require_once dirname(__DIR__) . '/app/commun.php';
require dirname(__DIR__) . '/app/' . $page . '.php';
