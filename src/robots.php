<?php
declare(strict_types=1);
// Servido em /robots.txt (ver Alias em docker/php/security.conf)
require_once __DIR__ . '/includes/functions.php';
header('Content-Type: text/plain; charset=utf-8');
?>
User-agent: *
# Páginas públicas (preços por cidade) são indexáveis; a área logada não tem
# conteúdo público (redireciona pro login), então focamos o rastreamento.
Allow: /precos.php
Allow: /precos_publico.php
Disallow: /api/
Disallow: /gerenciador.php

Sitemap: <?= baseUrl() ?>/sitemap.php
