<?php
declare(strict_types=1);
// Aggregate only fixed page names and counters. No client identifiers are read.
require __DIR__ . '/lib.php';
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');
$root = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
if (!$root || $root === '/') { http_response_code(503); exit; }
$dir = dirname($root) . '/glaire-analytics-private';
if (PHP_SAPI === 'cli-server' && getenv('GLAIRE_TEST_DIR')) $dir = getenv('GLAIRE_TEST_DIR');
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Readiness check does not create an analytics event.
    $ready = analytics_directory($dir) && function_exists('curl_init') && PHP_VERSION_ID >= 70100;
    http_response_code($ready ? 200 : 503);
    echo json_encode(['ready' => $ready]);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' ||
    ($_SERVER['HTTP_ORIGIN'] ?? '') !== 'https://glaire.ru') {
    http_response_code(403); exit;
}
$body = file_get_contents('php://input', false, null, 0, 513);
$input = is_string($body) && strlen($body) <= 512 ? json_decode($body, true) : null;
$metric = $input['metric'] ?? '';
$path = $input['path'] ?? '';
if (!is_string($metric) || !is_string($path) ||
    !in_array($metric, ['pageview', 'booking'], true) || !isset(ANALYTICS_PAGES[$path])) {
    http_response_code(400); exit;
}
if (!analytics_directory($dir) || !analytics_increment($dir, gmdate('Y-m-d'), $metric, ANALYTICS_PAGES[$path])) {
    http_response_code(503); exit;
}
http_response_code(204);
// Work happens on an asynchronous browser request. Flush only completed UTC days.
analytics_flush($dir, gmdate('Y-m-d'));
