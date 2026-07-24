<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$usuario = usuarioAtual();
if ($usuario === null) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'erro' => 'Sessão expirada. Entre novamente.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'erro' => 'Método não permitido.']);
    exit;
}

$corpo = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($corpo)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'erro' => 'Corpo da requisição inválido.']);
    exit;
}

if (!csrfValidar($corpo['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'erro' => 'Token CSRF ausente ou expirado.']);
    exit;
}

$estabelecimentoId = filter_var($corpo['estabelecimento_id'] ?? null, FILTER_VALIDATE_INT);
$combustivel = trim((string) ($corpo['combustivel'] ?? ''));
// Aceita vírgula ou ponto decimal (o input do usuário pode vir com vírgula).
$precoStr = str_replace(',', '.', (string) ($corpo['preco'] ?? ''));
$preco = filter_var($precoStr, FILTER_VALIDATE_FLOAT);

if ($estabelecimentoId === false || $estabelecimentoId <= 0 || $combustivel === '' || $preco === false) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'erro' => 'Dados de confirmação inválidos.']);
    exit;
}

$resultado = confirmarPrecoComunidade($pdo, (int) $usuario['id'], (int) $estabelecimentoId, $combustivel, (float) $preco);
if (!$resultado['ok']) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'erro' => $resultado['erro']]);
    exit;
}

echo json_encode(['ok' => true]);
