<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

// Só logado — o agregado é público entre usuários do app, mas não fica
// aberto sem sessão (a página pública por cidade é uma fase posterior).
$usuario = usuarioAtual();
if ($usuario === null) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'erro' => 'Sessão expirada.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'erro' => 'Método não permitido.']);
    exit;
}

$lat = filter_input(INPUT_GET, 'lat', FILTER_VALIDATE_FLOAT);
$lng = filter_input(INPUT_GET, 'lng', FILTER_VALIDATE_FLOAT);
if ($lat === false || $lat === null || $lng === false || $lng === null) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'erro' => 'Coordenada ausente ou inválida.']);
    exit;
}

$combustivel = trim((string) filter_input(INPUT_GET, 'combustivel', FILTER_DEFAULT));
if ($combustivel === '' || !in_array($combustivel, COMBUSTIVEIS_PERMITIDOS, true)) {
    $combustivel = null; // sem filtro: ordena por distância
}

$postos = precosComunidadeProximos($pdo, (float) $lat, (float) $lng, $combustivel);

echo json_encode([
    'ok'            => true,
    'combustivel'   => $combustivel,
    'min_reportantes' => COMUNIDADE_MIN_REPORTANTES,
    'postos'        => $postos,
]);
