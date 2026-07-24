<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';

// Página PÚBLICA (sem login): diretório das cidades com página de preços —
// o hub que lista as cidades e leva pra cada página pública. Read-only.

$cidades = listarCidades($pdo);

$appUrl = rtrim((string) (getenv('APP_URL') ?: ''), '/');
$tituloPagina = 'Preços de combustível por cidade — PitStop BR';
$metaDescription = 'Encontre os postos mais baratos da sua cidade com preços reportados pela '
    . 'comunidade do PitStop BR: gasolina, etanol, diesel e GNV, sempre de forma anônima e agregada.';
if ($appUrl !== '') {
    $canonicalUrl = $appUrl . '/precos.php';
}
require __DIR__ . '/includes/header.php';
?>

<div class="px-1">
    <h2 class="h5 mb-1">Preços de combustível por cidade</h2>
    <p class="small text-muted mb-3">Escolha sua cidade pra ver os postos mais baratos, com preços
    reportados pela comunidade do PitStop BR — sempre anônimo e agregado.</p>

    <div class="lista-veiculos">
        <?php foreach ($cidades as $c): ?>
        <a href="precos_publico.php?cidade=<?= h(rawurlencode($c['slug'])) ?>"
           class="card shadow-sm mb-2 text-decoration-none text-body">
            <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                <span><i class="bi bi-geo-alt-fill text-muted me-2"></i><?= h($c['nome']) ?> — <?= h($c['uf']) ?></span>
                <i class="bi bi-chevron-right text-muted"></i>
            </div>
        </a>
        <?php endforeach; ?>
    </div>

    <?php if ($usuarioLogado === null): ?>
    <div class="card shadow-sm border-0 bg-body-tertiary mt-3">
        <div class="card-body p-4 text-center">
            <h3 class="h6 mb-2">Não achou sua cidade?</h3>
            <p class="small text-muted mb-3">Crie sua conta grátis, registre seus abastecimentos e
            comece a comunidade de preços da sua região.</p>
            <a href="cadastro.php" class="btn btn-primary w-100">Criar conta grátis</a>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
