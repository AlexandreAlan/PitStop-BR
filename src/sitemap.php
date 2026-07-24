<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';

// Sitemap público das páginas indexáveis (o hub de preços e cada cidade),
// pra os buscadores acharem as landing pages da comunidade. Só URLs públicas
// entram aqui — nada de páginas autenticadas.

header('Content-Type: application/xml; charset=utf-8');

// Base absoluta: prioriza APP_URL (fixa, imune a Host forjado); só cai pro
// Host da requisição em desenvolvimento, quando APP_URL não está definida.
$base = rtrim((string) (getenv('APP_URL') ?: ''), '/');
if ($base === '') {
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $base = 'https://' . $host;
}

$urls = [$base . '/precos.php'];
foreach (listarCidades($pdo) as $c) {
    $urls[] = $base . '/precos_publico.php?cidade=' . rawurlencode($c['slug']);
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    echo '  <url><loc>' . htmlspecialchars($u, ENT_XML1, 'UTF-8') . "</loc><changefreq>daily</changefreq></url>\n";
}
echo '</urlset>' . "\n";
