<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';

$usuario = exigirLogin();

$veiculos = veiculosAcessiveis($pdo, (int) $usuario['id']);
// Cada veículo com sua última média (km/l) e tanque, pra prefixar os campos.
$veiculosJs = [];
foreach ($veiculos as $v) {
    $veiculosJs[] = [
        'id'      => (int) $v['id'],
        'nome'    => $v['nome'],
        'consumo' => calcularUltimaMedia($pdo, (int) $usuario['id'], (int) $v['id']),
        'tanque'  => $v['tanque_litros'] !== null ? (float) $v['tanque_litros'] : null,
    ];
}

$precoPadrao = mediaPrecoLitroUsuario($pdo, (int) $usuario['id']);
$cidades = listarCidadesCoord($pdo);

$tituloPagina = 'Custo de Viagem — PitStop BR';
$mostrarVoltar = true;
require __DIR__ . '/includes/header.php';
?>

<div class="px-1"
     id="viagemDados"
     data-veiculos='<?= h(json_encode($veiculosJs, JSON_UNESCAPED_UNICODE)) ?>'
     data-cidades='<?= h(json_encode($cidades, JSON_UNESCAPED_UNICODE)) ?>'
     data-preco='<?= $precoPadrao !== null ? h((string) $precoPadrao) : '' ?>'>

    <h6 class="text-muted mb-3"><i class="bi bi-signpost-2 me-1"></i>Quanto vou gastar na viagem</h6>

    <?php if ($veiculos): ?>
    <div class="mb-3">
        <label class="form-label">Veículo</label>
        <select id="viagemVeiculo" class="form-select form-select-lg">
            <?php foreach ($veiculos as $v): ?>
            <option value="<?= (int) $v['id'] ?>"><?= h($v['nome']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php endif; ?>

    <div class="mb-2">
        <label class="form-label">Distância (km)</label>
        <input type="text" inputmode="decimal" id="viagemDistancia" class="form-control form-control-lg" placeholder="Ex: 430">
    </div>
    <div class="form-check form-switch mb-3">
        <input class="form-check-input" type="checkbox" role="switch" id="viagemUsarCidades">
        <label class="form-check-label small" for="viagemUsarCidades">Calcular pela distância entre duas cidades</label>
    </div>

    <div id="viagemCidades" class="row g-2 mb-3 d-none">
        <div class="col-6">
            <label class="form-label small">Origem</label>
            <select id="viagemOrigem" class="form-select"></select>
        </div>
        <div class="col-6">
            <label class="form-label small">Destino</label>
            <select id="viagemDestino" class="form-select"></select>
        </div>
        <div class="col-12"><div class="form-text">Distância aproximada em linha reta entre os centros das cidades.</div></div>
    </div>

    <div class="row g-2 mb-3">
        <div class="col-6">
            <label class="form-label">Consumo (km/l)</label>
            <input type="text" inputmode="decimal" id="viagemConsumo" class="form-control" placeholder="Ex: 12,5">
        </div>
        <div class="col-6">
            <label class="form-label">Preço (R$/l)</label>
            <input type="text" inputmode="decimal" id="viagemPreco" class="form-control" placeholder="Ex: 5,89">
        </div>
    </div>

    <div class="card card-resumo shadow-sm border-0" id="viagemResultado">
        <div class="card-body p-4 text-center">
            <div class="row g-3">
                <div class="col-6">
                    <div class="fs-4 fw-bold" id="viagemLitros">—</div>
                    <div class="text-muted small">litros necessários</div>
                </div>
                <div class="col-6">
                    <div class="fs-4 fw-bold brand-wordmark-accent" id="viagemCusto">—</div>
                    <div class="text-muted small">custo estimado</div>
                </div>
            </div>
            <div class="text-muted small mt-3 d-none" id="viagemTanques"></div>
        </div>
    </div>

    <p class="text-muted small mt-3 mb-0">Estimativa com base no seu consumo médio e num preço por
    litro que você pode ajustar. Trânsito, ar-condicionado e estilo de direção mudam o resultado real.</p>
</div>

<script src="assets/js/viagem.js"></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
