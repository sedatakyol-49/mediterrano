<?php
declare(strict_types=1);

// Entry point for every page, /sitemap.xml and /llms.txt (see .htaccess).
// Falls back to the plain Angular shell if anything on the server fails.
// MEDITERRANO_INDEX lets local tests supply a built index.html.
$template = @file_get_contents(getenv('MEDITERRANO_INDEX') ?: __DIR__ . '/index.html');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = '/' . trim(rawurldecode($path), '/');
if ($path !== '/' && str_ends_with(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '', '/')) {
    header('Location: ' . $path, true, 301);
    exit;
}

try {
    require dirname(__DIR__) . '/backend/bootstrap.php';
    require dirname(__DIR__) . '/backend/content.php';
    require dirname(__DIR__) . '/backend/seo.php';
    $content = publicContent(document('published')['content']);
    if ($path === '/sitemap.xml') {
        header('Content-Type: application/xml; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        echo seoSitemap($content);
        exit;
    }
    if ($path === '/llms.txt') {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        echo seoLlms($content);
        exit;
    }
    if ($template === false) throw new RuntimeException('index.html is missing.');
    [$status, $html] = seoRender($template, $content, $path, ($_GET['preview'] ?? '') === '1');
    if ($status === 302) {
        header('Location: /', true, 302);
        exit;
    }
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-cache');
    echo $html;
} catch (Throwable $exception) {
    error_log('Mediterrano SEO: ' . $exception->getMessage());
    if ($template === false) {
        http_response_code(503);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    echo $template;
}
