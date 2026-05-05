<?php
require_once 'includes/config.php';
require_once 'includes/db.php';

header('Content-Type: application/xml; charset=utf-8');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

// Статичные и основные страницы
$pages = [
    '/' => '1.0',
    '/index.php' => '1.0',
    '/finder.php?type=players' => '0.9',
    '/finder.php?type=teams' => '0.9',
    '/finder.php?type=tournaments' => '0.8',
    '/finder.php?type=partners' => '0.7',
    '/finder.php?type=stats' => '0.8'
];

foreach ($pages as $url => $priority) {
    echo "  <url>\n";
    echo "    <loc>" . htmlspecialchars(SITE_URL . $url) . "</loc>\n";
    echo "    <changefreq>daily</changefreq>\n";
    echo "    <priority>{$priority}</priority>\n";
    echo "  </url>\n";
}

echo '</urlset>';
?>
