<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';

$usuario = exigirLogin();

$anoAtual = (int) date('Y');
$ano = filter_input(INPUT_GET, 'ano', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 2000, 'max_range' => $anoAtual],
]);
if ($ano === false || $ano === null) {
    $ano = $anoAtual;
}

$r = calcularRetrospectiva($pdo, (int) $usuario['id'], $ano);

// Texto pronto pra compartilhar (Web Share / copiar).
$textoShare = "Minha Retrospectiva PitStop {$ano}: "
    . 'R$ ' . number_format($r['gasto'], 2, ',', '.') . ' em '
    . number_format((float) $r['km_rodado'], 0, ',', '.') . ' km'
    . ($r['consumo_medio'] !== null ? ' · ' . number_format((float) $r['consumo_medio'], 1, ',', '.') . ' km/l' : '')
    . '. Controle o seu no PitStop BR!';

$tituloPagina = "Retrospectiva {$ano} — PitStop BR";
$mostrarVoltar = true;
require __DIR__ . '/includes/header.php';
?>

<div class="px-1">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="text-muted mb-0"><i class="bi bi-stars me-1"></i>Sua Retrospectiva</h6>
        <select id="anoRetrospectiva" class="form-select form-select-sm" style="width:auto">
            <?php for ($a = $anoAtual; $a >= $anoAtual - 5; $a--): ?>
            <option value="<?= $a ?>" <?= $a === $ano ? 'selected' : '' ?>><?= $a ?></option>
            <?php endfor; ?>
        </select>
    </div>

    <?php if (!$r['tem_dados']): ?>
    <div class="estado-vazio">
        <i class="bi bi-calendar-x estado-vazio-icone" aria-hidden="true"></i>
        <p class="estado-vazio-titulo">Nada registrado em <?= $ano ?></p>
        <p class="estado-vazio-texto">Registre seus abastecimentos e despesas ao longo do ano pra
        montar sua retrospectiva. Comece agora!</p>
        <a href="adicionar.php" class="btn btn-primary mt-2">Novo registro</a>
    </div>
    <?php else: ?>

    <div class="card card-resumo shadow-sm border-0 mb-3" id="cartaoRetrospectiva">
        <div class="card-body p-4 text-center">
            <div class="display-6 fw-bold brand-wordmark-accent"><?= $ano ?></div>
            <p class="text-muted small mb-4">em números, somando todos os seus veículos</p>

            <div class="row g-3 text-center">
                <div class="col-6">
                    <div class="fs-4 fw-bold">R$ <?= number_format($r['gasto'], 2, ',', '.') ?></div>
                    <div class="text-muted small">gasto no ano
                        <?php if ($r['variacao_pct'] !== null): ?>
                        <span class="<?= $r['variacao_pct'] > 0 ? 'text-danger' : 'text-success' ?>">
                            (<?= $r['variacao_pct'] > 0 ? '+' : '' ?><?= $r['variacao_pct'] ?>% vs <?= $ano - 1 ?>)
                        </span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-6">
                    <div class="fs-4 fw-bold"><?= number_format((float) $r['km_rodado'], 0, ',', '.') ?> km</div>
                    <div class="text-muted small">rodados</div>
                </div>
                <div class="col-6">
                    <div class="fs-4 fw-bold"><?= $r['abastecimentos'] ?></div>
                    <div class="text-muted small">abastecimentos</div>
                </div>
                <div class="col-6">
                    <div class="fs-4 fw-bold"><?= number_format($r['litros'], 0, ',', '.') ?> L</div>
                    <div class="text-muted small">de combustível</div>
                </div>
                <?php if ($r['consumo_medio'] !== null): ?>
                <div class="col-6">
                    <div class="fs-4 fw-bold"><?= number_format((float) $r['consumo_medio'], 1, ',', '.') ?> km/l</div>
                    <div class="text-muted small">consumo médio</div>
                </div>
                <?php endif; ?>
                <?php if ($r['mes_maior_gasto'] !== null): ?>
                <div class="col-6">
                    <div class="fs-4 fw-bold"><?= h($r['mes_maior_gasto']['label']) ?></div>
                    <div class="text-muted small">mês que mais gastou</div>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($r['por_categoria']): ?>
            <hr class="my-4">
            <p class="text-muted small mb-2">Para onde foi o dinheiro</p>
            <?php foreach ($r['por_categoria'] as $cat): ?>
            <?php $pct = $r['gasto'] > 0 ? round(((float) $cat['total'] / $r['gasto']) * 100) : 0; ?>
            <div class="d-flex justify-content-between small mb-1">
                <span><?= h($cat['categoria']) ?></span>
                <span class="text-muted">R$ <?= number_format((float) $cat['total'], 2, ',', '.') ?> (<?= $pct ?>%)</span>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <button type="button" id="btnCompartilharRetro" class="btn btn-primary w-100"
        data-texto="<?= h($textoShare) ?>">
        <i class="bi bi-share me-1"></i>Compartilhar minha retrospectiva
    </button>
    <?php endif; ?>
</div>

<script src="assets/js/retrospectiva.js"></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
