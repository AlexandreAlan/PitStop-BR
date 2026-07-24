<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';

$usuario = exigirLogin();
$veiculos = veiculosAcessiveis($pdo, (int) $usuario['id']);

$veiculoId = filter_input(INPUT_GET, 'veiculo', FILTER_VALIDATE_INT);
$idsAcessiveis = array_map('intval', array_column($veiculos, 'id'));
if (!$veiculoId || !in_array($veiculoId, $idsAcessiveis, true)) {
    $veiculoId = $idsAcessiveis[0] ?? null;
}

$veiculoAtual = null;
foreach ($veiculos as $v) {
    if ((int) $v['id'] === $veiculoId) { $veiculoAtual = $v; break; }
}

$p = $veiculoId !== null ? preverManutencao($pdo, (int) $usuario['id'], $veiculoId) : ['acesso' => false];
$sugestoes = $veiculoAtual ? (MANUTENCAO_SUGESTOES[$veiculoAtual['tipo']] ?? MANUTENCAO_SUGESTOES['Outro']) : [];

$tituloPagina = 'Previsão de Manutenção — PitStop BR';
$mostrarVoltar = true;
require __DIR__ . '/includes/header.php';
?>

<div class="px-1">
    <h6 class="text-muted mb-3"><i class="bi bi-wrench-adjustable me-1"></i>Previsão de Manutenção</h6>

    <?php if (!$veiculos): ?>
    <div class="estado-vazio">
        <i class="bi bi-car-front estado-vazio-icone" aria-hidden="true"></i>
        <p class="estado-vazio-titulo">Nenhum veículo cadastrado</p>
        <a href="veiculos.php" class="btn btn-primary mt-2">Cadastrar veículo</a>
    </div>
    <?php else: ?>

    <?php if (count($veiculos) > 1): ?>
    <div class="mb-3">
        <select id="manutencaoVeiculo" class="form-select" data-base="manutencao.php">
            <?php foreach ($veiculos as $v): ?>
            <option value="<?= (int) $v['id'] ?>" <?= (int) $v['id'] === $veiculoId ? 'selected' : '' ?>><?= h($v['nome']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php endif; ?>

    <div class="card card-resumo shadow-sm border-0 mb-3">
        <div class="card-body p-4 text-center">
            <?php if ($p['km_mes'] !== null): ?>
            <div class="fs-3 fw-bold"><?= number_format((float) $p['km_mes'], 0, ',', '.') ?> km/mês</div>
            <div class="text-muted small">seu ritmo médio (últimos 180 dias)<?php if ($p['km_atual'] !== null): ?> · <?= number_format((float) $p['km_atual'], 0, ',', '.') ?> km atuais<?php endif; ?></div>
            <?php else: ?>
            <div class="text-muted small py-2">Ainda não dá pra calcular seu ritmo de uso — registre alguns
            abastecimentos ao longo de algumas semanas pra prevermos as datas de manutenção.</div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($p['previsoes']): ?>
    <h6 class="text-muted small mb-2">Seus lembretes por km, previstos no ritmo atual</h6>
    <?php foreach ($p['previsoes'] as $prev): ?>
    <div class="card shadow-sm mb-2">
        <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
            <div>
                <div class="fw-semibold"><?= h($prev['descricao']) ?></div>
                <div class="text-muted small">aos <?= number_format((float) $prev['km_alvo'], 0, ',', '.') ?> km</div>
            </div>
            <div class="text-end">
                <?php if ($prev['vencido']): ?>
                <span class="badge bg-danger">Vencido</span>
                <?php elseif ($prev['data_prevista'] !== null): ?>
                <div class="fw-semibold"><?= h((new DateTime($prev['data_prevista']))->format('d/m/Y')) ?></div>
                <div class="text-muted small"><?= number_format((float) $prev['km_faltando'], 0, ',', '.') ?> km a rodar</div>
                <?php else: ?>
                <span class="badge bg-secondary">sem ritmo pra prever</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>

    <div class="card shadow-sm border-0 bg-body-tertiary my-3">
        <div class="card-body p-3">
            <h6 class="text-muted small mb-2">Recomendações gerais<?php if ($veiculoAtual): ?> pra <?= h($veiculoAtual['tipo']) ?><?php endif; ?></h6>
            <p class="small text-muted mb-2">Intervalos típicos (aproximados). Toque pra criar um lembrete
            e o app prevê a data no seu ritmo.</p>
            <?php foreach ($sugestoes as $s): ?>
            <div class="d-flex justify-content-between align-items-center small py-1 border-top">
                <span><?= h($s[0]) ?> — a cada <?= number_format((float) $s[1], 0, ',', '.') ?> km</span>
                <a href="lembretes.php" class="btn btn-sm btn-outline-primary py-0 px-2">Criar lembrete</a>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="text-center text-muted small">
        Gasto com manutenção nos últimos 12 meses:
        <strong>R$ <?= number_format((float) $p['manutencao_12m'], 2, ',', '.') ?></strong>
    </div>
    <?php endif; ?>
</div>

<script src="assets/js/manutencao.js"></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
