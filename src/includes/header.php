<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<meta name="theme-color" content="#ff6b35">
<title><?= h($tituloPagina ?? 'PitStop BR') ?></title>
<?php if (!empty($metaDescription)): ?>
<meta name="description" content="<?= h($metaDescription) ?>">
<meta property="og:title" content="<?= h($tituloPagina ?? 'PitStop BR') ?>">
<meta property="og:description" content="<?= h($metaDescription) ?>">
<meta property="og:type" content="website">
<?php endif; ?>
<?php if (!empty($canonicalUrl)): ?>
<link rel="canonical" href="<?= h($canonicalUrl) ?>">
<?php endif; ?>
<link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32.png">
<link rel="icon" type="image/png" sizes="16x16" href="assets/img/favicon-16.png">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<link rel="manifest" href="manifest.json">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" integrity="sha384-tViUnnbYAV00FLIhhi3v/dWt3Jxw4gZQcNoSCxCIFNJVCx7/D55/wXsrNIRANwdD" crossorigin="anonymous">
<link rel="stylesheet" href="assets/css/brand.css">
</head>
<body<?= empty($telaAuth) ? ' class="tem-bottom-nav"' : '' ?>>

<?php $usuarioLogado = usuarioAtual(); ?>
<?php if (!empty($telaAuth)): ?>
<div class="auth-wrap">
    <div class="auth-card">
        <img src="assets/img/logo-mark.svg" class="auth-logo" alt="PitStop BR">
        <h1 class="h4 text-center text-white mb-4"><?= h($tituloPagina ?? 'PitStop BR') ?></h1>
<?php else: ?>
<header class="header-dark">
    <?php if (!empty($mostrarVoltar)): ?>
    <a href="<?= h($voltarHref ?? 'index.php') ?>" class="voltar"><i class="bi bi-arrow-left"></i></a>
    <?php endif; ?>
    <img src="assets/img/logo-mark.svg" class="brand-logo" alt="">
    <h1 class="h4 mb-0 text-center brand-wordmark">Pit<span class="brand-wordmark-accent">Stop</span> BR</h1>
    <?php if ($usuarioLogado !== null): ?>
    <div class="dropdown sair">
        <a href="#" class="dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Conta">
            <i class="bi bi-person-circle"></i>
        </a>
        <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="conta.php"><i class="bi bi-person me-2"></i>Minha Conta</a></li>
            <li><a class="dropdown-item" href="convidar.php"><i class="bi bi-send me-2"></i>Convidar Pessoas</a></li>
            <li><a class="dropdown-item" href="postos.php"><i class="bi bi-signpost me-2"></i>Meus Postos</a></li>
            <li><a class="dropdown-item" href="manutencao.php"><i class="bi bi-wrench-adjustable me-2"></i>Previsão de Manutenção</a></li>
            <li><a class="dropdown-item" href="comunidade.php"><i class="bi bi-people me-2"></i>Comunidade de Preços</a></li>
            <li><a class="dropdown-item" href="retrospectiva.php"><i class="bi bi-stars me-2"></i>Retrospectiva</a></li>
            <li><a class="dropdown-item" href="importar.php"><i class="bi bi-upload me-2"></i>Importar Histórico</a></li>
            <li><a class="dropdown-item" href="combustivel.php"><i class="bi bi-fuel-pump me-2"></i>Etanol × Gasolina</a></li>
            <li><a class="dropdown-item" href="viagem.php"><i class="bi bi-signpost-2 me-2"></i>Custo de Viagem</a></li>
            <?php if (($usuarioLogado['role'] ?? null) === 'admin'): ?>
            <li><a class="dropdown-item" href="gerenciador.php"><i class="bi bi-speedometer me-2"></i>Painel Administrativo</a></li>
            <?php endif; ?>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item disabled versao-app-item" href="#" tabindex="-1"><i class="bi bi-info-circle me-2"></i>Versão <?= h(APP_VERSION) ?></a></li>
            <li><a class="dropdown-item" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Sair</a></li>
        </ul>
    </div>
    <?php endif; ?>
</header>
<?php endif; ?>

<?php $flash = flashPegar(); ?>
<?php if ($flash): ?>
<div class="container mt-3">
    <div class="alert alert-<?= $flash['tipo'] === 'erro' ? 'danger' : 'success' ?> py-2 mb-3" role="alert">
        <?= h($flash['mensagem']) ?>
    </div>
</div>
<?php endif; ?>

<?php if (empty($telaAuth)): ?>
<div class="app-shell">
<main class="container">
<?php if ($usuarioLogado !== null): ?>
<?php if (!empty($telaPrincipal)): ?>
<div id="aviso-atualizacao" class="d-none"></div>
<?php endif; ?>
<div id="pendencias-offline" class="d-none"></div>
<?php endif; ?>
<?php endif; ?>
