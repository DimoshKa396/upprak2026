<?php
// Динамическая XML-карта сайта: главная страница и страницы мероприятий.
header('Content-Type: application/xml; charset=utf-8');
header('X-Robots-Tag: noindex');

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? null) == 443);
$base = rtrim(($isHttps ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost'), '/');
$path = strtok($_SERVER['SCRIPT_NAME'] ?? '/sitemap.php', '?');
$indexUrl = $base . preg_replace('~/sitemap\.php$~', '/index.php', $path);

try {
    $pdo = new PDO(
        'mysql:host=MySQL-8.4;dbname=events_calendar;charset=utf8mb4',
        'root',
        '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $events = $pdo->query("SELECT id, updated_at FROM events ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    http_response_code(503);
    echo '<?xml version="1.0" encoding="UTF-8"?><error>Sitemap temporarily unavailable</error>';
    exit;
}

$escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
};

$items = [];
$items[] = '<url><loc>' . $escape($indexUrl) . '</loc><changefreq>daily</changefreq><priority>1.0</priority></url>';
foreach ($events as $event) {
    $loc = $indexUrl . '?id=' . (int)$event['id'];
    $lastmod = '';
    if (!empty($event['updated_at'])) {
        $lastmod = '<lastmod>' . $escape(date('c', strtotime($event['updated_at']))) . '</lastmod>';
    }
    $items[] = '<url><loc>' . $escape($loc) . '</loc>' . $lastmod . '<changefreq>weekly</changefreq><priority>0.7</priority></url>';
}

echo '<?xml version="1.0" encoding="UTF-8"?>';
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
echo implode('', $items);
echo '</urlset>';
