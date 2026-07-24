<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';

$usuario = exigirLogin();
$participa = usuarioParticipaComunidade($pdo, (int) $usuario['id']);

$tituloPagina = 'Comunidade — PitStop BR';
$mostrarVoltar = true;
require __DIR__ . '/includes/header.php';
?>

<div class="px-1">
    <h6 class="text-muted mb-2">Postos mais baratos perto de você</h6>
    <p class="small text-muted mb-3">Preços reportados pela comunidade — sempre a
    <strong>mediana anônima</strong> dos últimos dias, mostrada só quando há reportes de
    contas diferentes o bastante pra proteger a privacidade de todos.
    <a href="precos.php">Ver por cidade</a> (página pública, compartilhável).</p>

    <?php if (!$participa): ?>
    <div class="alert alert-warning py-2 small">
        <i class="bi bi-info-circle me-1"></i>Você ainda não participa da comunidade. Você pode
        consultar os preços, mas pra <strong>contribuir</strong> (e ajudar todo mundo), ative em
        <a href="conta.php" class="alert-link">Minha Conta</a> e geolocalize seus postos.
    </div>
    <?php endif; ?>

    <div class="row g-2 mb-3">
        <div class="col-7">
            <select id="filtroCombustivel" class="form-select">
                <option value="">Todos os combustíveis</option>
                <?php foreach (COMBUSTIVEIS_PERMITIDOS as $c): ?>
                <option value="<?= h($c) ?>"><?= h($c) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-5">
            <button id="btnLocalizar" class="btn btn-primary w-100">
                <i class="bi bi-crosshair me-1"></i>Perto de mim
            </button>
        </div>
    </div>

    <div id="statusComunidade" class="text-center text-muted small py-4">
        <i class="bi bi-geo-alt fs-2 d-block mb-2"></i>
        Toque em <strong>“Perto de mim”</strong> pra ver os preços na sua região.
    </div>

    <div id="listaComunidade" class="lista-veiculos"
        data-csrf="<?= h(csrfToken()) ?>"
        data-participa="<?= $participa ? '1' : '0' ?>"></div>
</div>

<script src="assets/js/comunidade.js"></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
