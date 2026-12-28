<?php
declare(strict_types=1);

// Página pública (sem login) mostrada na raiz do site pra quem ainda não
// tem conta — vitrine do app com screenshots e CTA pra cadastro/instalação,
// pensada pra quem chega por um link de divulgação (ex.: Instagram).

$tituloPagina = 'PitStop BR — Controle de abastecimento e manutenção do seu veículo';
$metaDescription = 'Registre abastecimentos e manutenções, acompanhe consumo (km/l) e gastos — '
    . 'grátis, funciona até sem internet. Crie sua conta em segundos.';
require __DIR__ . '/header.php';
?>

<div class="text-center py-4">
    <img src="assets/img/logo-mark.svg" alt="" style="width:72px;height:72px;" class="mb-3">
    <h1 class="h3 mb-2">Pit<span style="color:var(--ps-primary)">Stop</span> BR</h1>
    <p class="text-muted mb-4">
        Controle de abastecimento e manutenção do seu veículo — grátis, e funciona até sem internet.
    </p>
    <div class="d-grid gap-2 d-sm-flex justify-content-sm-center mb-2">
        <a href="downloads/pitstop-br.apk" download class="btn btn-primary btn-lg px-4"><i class="bi bi-download me-1"></i>Baixar para Android</a>
        <a href="cadastro.php" class="btn btn-outline-secondary btn-lg px-4">Criar conta pelo navegador</a>
    </div>
    <a href="login.php" class="small">Já tenho conta</a>
</div>

<div class="row row-cols-2 row-cols-md-3 g-2 mb-4">
    <div class="col"><img src="assets/img/screenshots/dashboard.png" class="img-fluid rounded shadow-sm" alt="Painel principal com alertas e meta do mês"></div>
    <div class="col"><img src="assets/img/screenshots/relatorios.png" class="img-fluid rounded shadow-sm" alt="Relatórios com gráficos de gasto e consumo"></div>
    <div class="col"><img src="assets/img/screenshots/combustivel.png" class="img-fluid rounded shadow-sm" alt="Calculadora Etanol x Gasolina"></div>
    <div class="col"><img src="assets/img/screenshots/lembretes.png" class="img-fluid rounded shadow-sm" alt="Lembretes de manutenção"></div>
    <div class="col d-none d-md-block"><img src="assets/img/screenshots/login.png" class="img-fluid rounded shadow-sm" alt="Tela de login"></div>
</div>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-body p-3 p-md-4">
        <h2 class="h6 text-muted mb-3">O que o app faz</h2>
        <div class="row row-cols-1 row-cols-md-2 g-3 small">
            <div class="col"><i class="bi bi-fuel-pump me-2 text-primary"></i>Abastecimentos, manutenções e despesas num só lugar</div>
            <div class="col"><i class="bi bi-graph-up me-2 text-primary"></i>Consumo (km/l), gasto do mês e relatórios com gráficos</div>
            <div class="col"><i class="bi bi-bell me-2 text-primary"></i>Lembretes de manutenção por km ou data, com notificação</div>
            <div class="col"><i class="bi bi-wifi-off me-2 text-primary"></i>Funciona offline, sincroniza sozinho depois</div>
            <div class="col"><i class="bi bi-people me-2 text-primary"></i>Compartilha um veículo com outra conta (ex.: casal)</div>
            <div class="col"><i class="bi bi-qr-code me-2 text-primary"></i>Passaporte do veículo: histórico público na hora de vender</div>
        </div>
    </div>
</div>

<p class="text-center text-muted small mb-4">
    É grátis. Seus dados são só seus — veja a <a href="privacidade.php">política de privacidade</a>.
</p>

<?php require __DIR__ . '/footer.php'; ?>
