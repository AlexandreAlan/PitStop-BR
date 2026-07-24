<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';

// Página PÚBLICA (sem login): mostra os preços agregados de uma cidade, pra
// ser encontrada em buscas ("gasolina barata em X") e virar porta de entrada
// pra novos usuários. Read-only por design e alimentada exclusivamente pela
// mesma agregação anônima com k-anonimato da comunidade — nenhum dado
// individual (quem/quando/veículo) é exposto, só a mediana pública por posto.

$slug = strtolower(trim((string) ($_GET['cidade'] ?? '')));
$cidade = $slug !== '' ? buscarCidadePorSlug($pdo, $slug) : null;

if ($cidade === null) {
    http_response_code(404);
    $tituloPagina = 'Cidade não encontrada — PitStop BR';
    $telaAuth = true;
    require __DIR__ . '/includes/header.php';
    ?>
    <div class="card shadow-sm border-0">
        <div class="card-body p-4 text-center">
            <p class="mb-3">Não temos uma página de preços pra essa cidade ainda.</p>
            <a href="precos.php" class="btn btn-primary">Ver cidades disponíveis</a>
        </div>
    </div>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

$combustivel = trim((string) ($_GET['combustivel'] ?? ''));
if ($combustivel === '' || !in_array($combustivel, COMBUSTIVEIS_PERMITIDOS, true)) {
    $combustivel = null;
}

$postos = precosComunidadeProximos(
    $pdo,
    (float) $cidade['lat'],
    (float) $cidade['lng'],
    $combustivel,
    (float) $cidade['raio_km'],
    60
);

$appUrl = rtrim((string) (getenv('APP_URL') ?: ''), '/');
$localLabel = $cidade['nome'] . ' — ' . $cidade['uf'];

$tituloPagina = 'Preços de combustível em ' . $localLabel . ' — PitStop BR';
$metaDescription = 'Veja os postos mais baratos de ' . $localLabel . ' com preços reportados pela '
    . 'comunidade do PitStop BR (média anônima e atualizada). Gasolina, etanol, diesel e GNV.';
if ($appUrl !== '') {
    $canonicalUrl = $appUrl . '/precos_publico.php?cidade=' . rawurlencode($cidade['slug']);
}
$mostrarVoltar = true;
$voltarHref = 'precos.php';
require __DIR__ . '/includes/header.php';

/** "há X dias" a partir de uma data YYYY-MM-DD. */
function frescorTexto(string $dataIso): string
{
    $d = DateTime::createFromFormat('Y-m-d', $dataIso);
    if ($d === false) {
        return '';
    }
    $dias = (int) (new DateTime('today'))->diff($d)->format('%a');
    if ($dias <= 0) { return 'hoje'; }
    if ($dias === 1) { return 'ontem'; }
    return "há {$dias} dias";
}
?>

<div class="px-1">
    <h2 class="h5 mb-1">Preços de combustível em <?= h($localLabel) ?></h2>
    <p class="small text-muted mb-3">Postos mais baratos da região, com o preço mediano reportado pela
    comunidade do PitStop BR. Sempre anônimo e agregado — só aparece com reportes de gente suficiente.</p>

    <div class="d-flex flex-wrap gap-1 mb-3">
        <?php $baseUrl = 'precos_publico.php?cidade=' . rawurlencode($cidade['slug']); ?>
        <a href="<?= h($baseUrl) ?>" class="btn btn-sm <?= $combustivel === null ? 'btn-primary' : 'btn-outline-secondary' ?>">Todos</a>
        <?php foreach (COMBUSTIVEIS_PERMITIDOS as $c): ?>
        <a href="<?= h($baseUrl . '&combustivel=' . rawurlencode($c)) ?>"
           class="btn btn-sm <?= $combustivel === $c ? 'btn-primary' : 'btn-outline-secondary' ?>"><?= h($c) ?></a>
        <?php endforeach; ?>
    </div>

    <?php if (!$postos): ?>
    <div class="estado-vazio">
        <i class="bi bi-fuel-pump estado-vazio-icone" aria-hidden="true"></i>
        <p class="estado-vazio-titulo">Ainda sem preços por aqui</p>
        <p class="estado-vazio-texto">Seja quem começa: registre seus abastecimentos no PitStop BR,
        marque a localização dos seus postos e ajude a comunidade de <?= h($cidade['nome']) ?> a saber
        onde abastecer mais barato.</p>
    </div>
    <?php else: ?>
        <?php foreach ($postos as $p): ?>
        <div class="card shadow-sm mb-2">
            <div class="card-body py-2 px-3">
                <div class="d-flex justify-content-between align-items-start mb-1">
                    <div>
                        <div class="fw-semibold"><?= h($p['nome']) ?></div>
                        <?php if ($p['bandeira']): ?><div class="text-muted small"><?= h($p['bandeira']) ?></div><?php endif; ?>
                    </div>
                    <span class="badge text-bg-light"><i class="bi bi-geo-alt"></i> <?= h(number_format((float) $p['distancia_km'], 1, ',', '.')) ?> km</span>
                </div>
                <?php foreach ($p['combustiveis'] as $c): ?>
                <div class="d-flex justify-content-between align-items-center border-top py-1">
                    <div>
                        <span class="small"><?= h($c['combustivel']) ?></span>
                        <div class="text-muted" style="font-size:.72rem"><?= (int) $c['reportantes'] ?> fontes · <?= h(frescorTexto((string) $c['atualizado_em'])) ?></div>
                    </div>
                    <span class="fw-bold">R$ <?= h(number_format((float) $c['preco_mediano'], 2, ',', '.')) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($usuarioLogado === null): ?>
    <div class="card shadow-sm border-0 bg-body-tertiary mt-3">
        <div class="card-body p-4 text-center">
            <h3 class="h6 mb-2">Ajude a manter esses preços atualizados</h3>
            <p class="small text-muted mb-3">O PitStop BR é grátis: controle seus abastecimentos, veja
            seu consumo (km/l) e gastos, e contribua com o mapa de preços da sua cidade.</p>
            <a href="cadastro.php" class="btn btn-primary w-100 mb-2">Criar conta grátis</a>
            <a href="login.php" class="btn btn-outline-secondary w-100">Já tenho conta</a>
        </div>
    </div>
    <?php else: ?>
    <div class="text-center mt-3">
        <a href="comunidade.php" class="btn btn-outline-primary">Abrir a Comunidade no app</a>
    </div>
    <?php endif; ?>

    <p class="text-center text-muted mt-3" style="font-size:.75rem">
        <a href="precos.php" class="text-muted">Preços em outras cidades</a>
    </p>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
