<?php
declare(strict_types=1);

function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * IP real do visitante. Confiável aqui porque o container web só escuta em
 * 127.0.0.1 (ver docker-compose.yml) — só o nginx do host consegue falar
 * com ele, então X-Real-IP sempre veio do proxy, nunca de um cliente externo.
 */
function clienteIp(): string
{
    return (string) ($_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

/**
 * URL base do site pra montar links absolutos em e-mails (convite, reset de
 * senha). Prioriza a env APP_URL (fixa, definida no deploy) — nunca confia
 * em Host/X-Forwarded-Proto da requisição pra isso, senão um Host forjado
 * poderia colocar um domínio malicioso no link mandado pro usuário (host
 * header poisoning). Sem APP_URL configurada, cai pro Host da requisição
 * só como fallback de desenvolvimento local.
 */
function baseUrl(): string
{
    $appUrl = getenv('APP_URL');
    if ($appUrl !== false && $appUrl !== '') {
        return rtrim($appUrl, '/');
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    return ($isHttps ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

function flashSet(string $tipo, string $mensagem): void
{
    $_SESSION['flash'] = ['tipo' => $tipo, 'mensagem' => $mensagem];
}

function flashPegar(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function formatarMoeda(float $valor): string
{
    return 'R$ ' . number_format($valor, 2, ',', '.');
}

/**
 * Neutraliza CSV/Formula Injection: Excel, LibreOffice e Google Sheets tratam
 * células que começam com =, +, -, @, tab ou retorno de carro como fórmula —
 * um nome de veículo ou descrição de registro (texto livre do usuário) com
 * esse prefixo executaria a "fórmula" ao abrir o arquivo (ex.: chamando um
 * programa externo via DDE). Prefixar com aspas simples força texto puro.
 */
function sanitizarCelulaCsv(string $valor): string
{
    if ($valor !== '' && str_contains("=+-@\t\r", $valor[0])) {
        return "'" . $valor;
    }
    return $valor;
}

/**
 * Trechos de consumo (km/l) de um veículo, respeitando tanque_cheio.
 *
 * O km/l só é confiável entre dois pontos de TANQUE CHEIO confirmado: é o
 * único jeito de saber quanto combustível foi realmente queimado num
 * intervalo de km. Um abastecimento parcial (tanque_cheio = 0) não fecha
 * trecho sozinho — seus litros ficam "acumulados" até o próximo tanque
 * cheio, quando então o trecho inteiro (km rodado ÷ litros acumulados) é
 * calculado de uma vez. Sem isso, um complemento pequeno logo após rodar
 * muitos km gera um km/l absurdo (ex.: 4,49L depois de 310km → 69 km/l).
 *
 * Sempre restrito aos veículos do usuário informado. Retorna a lista de
 * trechos fechados, ordenados por km_atual crescente.
 *
 * @return array<int, array{data: string, km_atual: int, km_trecho: int, litros: float, consumo: float}>
 */
function calcularTrechosConsumo(PDO $pdo, int $usuarioId, int $veiculoId, ?string $dataInicio = null, ?string $dataFim = null): array
{
    $filtroData = ($dataInicio !== null ? ' AND r.data >= :data_inicio' : '')
        . ($dataFim !== null ? ' AND r.data <= :data_fim' : '');

    $stmt = $pdo->prepare(
        "SELECT r.data, r.km_atual, r.litros, r.tanque_cheio FROM registros r
         INNER JOIN veiculos v ON v.id = r.veiculo_id
         WHERE " . condicaoAcessoVeiculo('v') . " AND v.id = :veiculo_id
           AND r.tipo_registro = 'Abastecimento' AND r.litros IS NOT NULL" . $filtroData . '
         ORDER BY r.km_atual ASC'
    );
    bindAcessoVeiculo($stmt, $usuarioId);
    $stmt->bindValue(':veiculo_id', $veiculoId, PDO::PARAM_INT);
    if ($dataInicio !== null) {
        $stmt->bindValue(':data_inicio', $dataInicio);
    }
    if ($dataFim !== null) {
        $stmt->bindValue(':data_fim', $dataFim);
    }
    $stmt->execute();

    return acumularTrechosConsumo($stmt->fetchAll());
}

/**
 * Lógica pura de fechamento de trechos (extraída de calcularTrechosConsumo
 * pra ser reaproveitada por calcularTrechosConsumoVeiculo(), que consulta
 * SEM o filtro de dono/colaborador — ver o porquê dessa exceção deliberada
 * na doc dela). Mesmo comportamento, ordem e regras, só sem a query embutida.
 *
 * @param array<int, array{data: string, km_atual: int|string, litros: float|string, tanque_cheio: int|string}> $linhas ordenadas por km_atual ASC
 */
function acumularTrechosConsumo(array $linhas): array
{
    $trechos          = [];
    $kmInicioTrecho    = null;
    $litrosAcumulados = 0.0;

    foreach ($linhas as $linha) {
        $kmAtual     = (int) $linha['km_atual'];
        $litros      = (float) $linha['litros'];
        $tanqueCheio = (bool) $linha['tanque_cheio'];

        if ($kmInicioTrecho === null) {
            // Ainda não temos um ponto de partida confiável — só um tanque
            // cheio confirmado pode abrir o primeiro trecho.
            if ($tanqueCheio) {
                $kmInicioTrecho = $kmAtual;
            }
            continue;
        }

        $litrosAcumulados += $litros;

        if ($tanqueCheio) {
            $kmTrecho = $kmAtual - $kmInicioTrecho;
            if ($kmTrecho > 0 && $litrosAcumulados > 0) {
                $trechos[] = [
                    'data'      => (string) $linha['data'],
                    'km_atual'  => $kmAtual,
                    'km_trecho' => $kmTrecho,
                    'litros'    => $litrosAcumulados,
                    'consumo'   => $kmTrecho / $litrosAcumulados,
                ];
            }
            $kmInicioTrecho   = $kmAtual;
            $litrosAcumulados = 0.0;
        }
    }

    return $trechos;
}

/**
 * Igual calcularTrechosConsumo(), mas SEM filtro de dono/colaborador —
 * exceção deliberada, de uso exclusivo do benchmark anônimo
 * (calcularBenchmarkConsumo()), que precisa olhar veículos de QUALQUER
 * conta pra montar a média agregada de "outros veículos parecidos". Nunca
 * expor o retorno desta função (por veículo) diretamente pra nenhum
 * usuário — só o agregado (média/percentil) sai pra fora, em
 * calcularBenchmarkConsumo().
 */
function calcularTrechosConsumoVeiculo(PDO $pdo, int $veiculoId): array
{
    $stmt = $pdo->prepare(
        "SELECT data, km_atual, litros, tanque_cheio FROM registros
         WHERE veiculo_id = :veiculo_id AND tipo_registro = 'Abastecimento' AND litros IS NOT NULL
         ORDER BY km_atual ASC"
    );
    $stmt->bindValue(':veiculo_id', $veiculoId, PDO::PARAM_INT);
    $stmt->execute();

    return acumularTrechosConsumo($stmt->fetchAll());
}

const BENCHMARK_CONSUMO_MIN_AMOSTRA = 5; // k-anonimato: não mostra nada com menos de 5 OUTROS veículos no mesmo segmento

/**
 * "Como você está vs a média": compara o consumo médio do veículo com o de
 * OUTROS veículos do mesmo segmento (mesmo tipo — Moto/Carro/Outro — e
 * mesmo combustível predominante, pra não misturar consumo de gasolina com
 * etanol/diesel/GNV, que não são comparáveis). Sempre agregado — nunca
 * expõe o consumo de nenhum outro veículo/usuário individualmente, e exige
 * uma amostra mínima (BENCHMARK_CONSUMO_MIN_AMOSTRA) de outros veículos
 * antes de mostrar qualquer número, pra não virar, na prática, "o consumo
 * daquele outro veículo específico" quando a amostra é pequena demais.
 *
 * Retorna null se o próprio veículo não tem consumo calculável, ou se não
 * há amostra suficiente de outros veículos no mesmo segmento.
 */
function calcularBenchmarkConsumo(PDO $pdo, int $usuarioId, int $veiculoId): ?array
{
    if (!usuarioTemAcessoVeiculo($pdo, $usuarioId, $veiculoId)) {
        return null;
    }

    $trechosProprios = calcularTrechosConsumoVeiculo($pdo, $veiculoId);
    if (!$trechosProprios) {
        return null;
    }
    $consumosProprios = array_column($trechosProprios, 'consumo');
    $seuConsumo = array_sum($consumosProprios) / count($consumosProprios);

    $veiculoStmt = $pdo->prepare('SELECT tipo FROM veiculos WHERE id = :id');
    $veiculoStmt->execute([':id' => $veiculoId]);
    $tipo = $veiculoStmt->fetchColumn();
    if ($tipo === false) {
        return null;
    }

    // Combustível predominante do próprio veículo: o do abastecimento mais
    // recente (por km) — critério simples, evita ter que calcular moda.
    $combustivelStmt = $pdo->prepare(
        "SELECT combustivel FROM registros
         WHERE veiculo_id = :veiculo_id AND tipo_registro = 'Abastecimento'
         ORDER BY km_atual DESC LIMIT 1"
    );
    $combustivelStmt->execute([':veiculo_id' => $veiculoId]);
    $combustivel = $combustivelStmt->fetchColumn();
    if ($combustivel === false) {
        return null;
    }

    // Outros veículos do mesmo segmento (tipo + combustível predominante),
    // nunca incluindo veículo do próprio usuário (nem outro veículo dele).
    $candidatosStmt = $pdo->prepare(
        "SELECT DISTINCT t.veiculo_id FROM (
            SELECT r.veiculo_id,
                   FIRST_VALUE(r.combustivel) OVER (PARTITION BY r.veiculo_id ORDER BY r.km_atual DESC) AS combustivel_recente
            FROM registros r
            INNER JOIN veiculos v ON v.id = r.veiculo_id
            WHERE v.tipo = :tipo AND r.tipo_registro = 'Abastecimento'
              AND v.usuario_id != :usuario_id
              AND NOT EXISTS (SELECT 1 FROM veiculo_compartilhamentos vc WHERE vc.veiculo_id = v.id AND vc.usuario_id = :usuario_id2)
         ) t
         WHERE t.combustivel_recente = :combustivel
         LIMIT 500"
    );
    $candidatosStmt->bindValue(':tipo', $tipo);
    $candidatosStmt->bindValue(':usuario_id', $usuarioId, PDO::PARAM_INT);
    $candidatosStmt->bindValue(':usuario_id2', $usuarioId, PDO::PARAM_INT);
    $candidatosStmt->bindValue(':combustivel', $combustivel);
    $candidatosStmt->execute();

    $mediasOutros = [];
    foreach ($candidatosStmt->fetchAll(PDO::FETCH_COLUMN) as $outroVeiculoId) {
        $trechos = calcularTrechosConsumoVeiculo($pdo, (int) $outroVeiculoId);
        if ($trechos) {
            $consumos = array_column($trechos, 'consumo');
            $mediasOutros[] = array_sum($consumos) / count($consumos);
        }
    }

    if (count($mediasOutros) < BENCHMARK_CONSUMO_MIN_AMOSTRA) {
        return null;
    }

    $mediaOutros = array_sum($mediasOutros) / count($mediasOutros);
    $piores = count(array_filter($mediasOutros, static fn(float $m): bool => $m <= $seuConsumo));
    $percentil = (int) round(($piores / count($mediasOutros)) * 100);

    return [
        'seu_consumo'             => round($seuConsumo, 1),
        'media_outros'            => round($mediaOutros, 1),
        'diferenca_percentual'    => $mediaOutros > 0 ? (int) round((($seuConsumo - $mediaOutros) / $mediaOutros) * 100) : 0,
        'percentil'               => $percentil,
        'amostra'                 => count($mediasOutros),
        'tipo'                    => $tipo,
        'combustivel'             => $combustivel,
    ];
}

/**
 * KM/L do trecho mais recente (por KM), respeitando tanque_cheio — ver
 * calcularTrechosConsumo(). Sempre restrito aos veículos do usuário informado.
 */
function calcularUltimaMedia(PDO $pdo, int $usuarioId, ?int $veiculoId = null): ?float
{
    if ($veiculoId !== null) {
        $trechos = calcularTrechosConsumo($pdo, $usuarioId, $veiculoId);
        $ultimo  = end($trechos);
        return $ultimo !== false ? round($ultimo['consumo'], 1) : null;
    }

    // Sem veiculo_id: pega o trecho mais recente entre TODOS os veículos
    // acessíveis ao usuário — próprios ou compartilhados (cada um calculado
    // com seu próprio corte tanque-cheio).
    $melhorTrecho = null;
    foreach (array_column(veiculosAcessiveis($pdo, $usuarioId), 'id') as $vid) {
        $trechos = calcularTrechosConsumo($pdo, $usuarioId, (int) $vid);
        $ultimo  = end($trechos);
        if ($ultimo !== false && ($melhorTrecho === null || $ultimo['km_atual'] > $melhorTrecho['km_atual'])) {
            $melhorTrecho = $ultimo;
        }
    }

    return $melhorTrecho !== null ? round($melhorTrecho['consumo'], 1) : null;
}

/**
 * Estimativa de km/l pros dois abastecimentos mais recentes (por KM), SEM
 * exigir tanque cheio em nenhum dos dois — é a mesma conta simples de antes
 * da v1.15.0 (km desde o abastecimento anterior ÷ litros do atual).
 *
 * Só existe pra alimentar um número provisório no dashboard quando
 * calcularUltimaMedia() ainda não tem nenhum trecho fechado (ver
 * calcularTrechosConsumo) — SEMPRE rotulado como estimativa na tela, nunca
 * usado nas estatísticas oficiais (calcularEstatisticasVeiculo) nem na
 * detecção de consumo em queda (detectarAnomaliasRegistro): lá, um valor
 * não confiável geraria alerta falso ou distorceria a comparação entre
 * veículos. Sem garantia de precisão — se nenhum dos dois abastecimentos
 * realmente encheu o tanque, o número pode vir bem torto (é o preço de dar
 * uma resposta imediata em vez de esperar o próximo tanque cheio).
 */
function calcularUltimaMediaEstimativa(PDO $pdo, int $usuarioId, int $veiculoId): ?float
{
    $stmt = $pdo->prepare(
        "SELECT r.km_atual, r.litros FROM registros r
         INNER JOIN veiculos v ON v.id = r.veiculo_id
         WHERE " . condicaoAcessoVeiculo('v') . " AND v.id = :veiculo_id
           AND r.tipo_registro = 'Abastecimento' AND r.litros IS NOT NULL
         ORDER BY r.km_atual DESC LIMIT 2"
    );
    bindAcessoVeiculo($stmt, $usuarioId);
    $stmt->bindValue(':veiculo_id', $veiculoId, PDO::PARAM_INT);
    $stmt->execute();
    $linhas = $stmt->fetchAll();

    if (count($linhas) < 2) {
        return null;
    }

    $kmRodado = (int) $linhas[0]['km_atual'] - (int) $linhas[1]['km_atual'];
    $litros   = (float) $linhas[0]['litros'];

    if ($kmRodado <= 0 || $litros <= 0) {
        return null;
    }

    return round($kmRodado / $litros, 1);
}

/**
 * Estatísticas de um veículo específico (gasto, km rodado, custo por km e
 * consumo médio), respeitando um recorte opcional de período — usado na
 * comparação entre veículos em relatorios.php. Sempre restrito aos veículos
 * do usuário informado (o próprio ID do veículo já garante o filtro).
 */
function calcularEstatisticasVeiculo(PDO $pdo, int $usuarioId, int $veiculoId, ?string $dataInicio, ?string $dataFim): array
{
    $filtroData = ($dataInicio !== null ? ' AND r.data >= :data_inicio' : '')
        . ($dataFim !== null ? ' AND r.data <= :data_fim' : '');

    $bind = function (PDOStatement $stmt) use ($usuarioId, $veiculoId, $dataInicio, $dataFim): void {
        bindAcessoVeiculo($stmt, $usuarioId);
        $stmt->bindValue(':veiculo_id', $veiculoId, PDO::PARAM_INT);
        if ($dataInicio !== null) {
            $stmt->bindValue(':data_inicio', $dataInicio);
        }
        if ($dataFim !== null) {
            $stmt->bindValue(':data_fim', $dataFim);
        }
    };

    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(r.valor_pago), 0) FROM registros r
         INNER JOIN veiculos v ON v.id = r.veiculo_id
         WHERE ' . condicaoAcessoVeiculo('v') . ' AND v.id = :veiculo_id' . $filtroData
    );
    $bind($stmt);
    $stmt->execute();
    $gasto = (float) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(GREATEST(km_atual - km_anterior, 0)), 0) FROM (
            SELECT r.km_atual, LAG(r.km_atual) OVER (ORDER BY r.km_atual) AS km_anterior
            FROM registros r
            INNER JOIN veiculos v ON v.id = r.veiculo_id
            WHERE ' . condicaoAcessoVeiculo('v') . ' AND v.id = :veiculo_id' . $filtroData . '
         ) t WHERE km_anterior IS NOT NULL'
    );
    $bind($stmt);
    $stmt->execute();
    $kmRodado = (int) $stmt->fetchColumn();

    $trechos  = calcularTrechosConsumo($pdo, $usuarioId, $veiculoId, $dataInicio, $dataFim);
    $consumos = array_column($trechos, 'consumo');

    return [
        'gasto'         => $gasto,
        'km_rodado'     => $kmRodado,
        'custo_km'      => $kmRodado > 0 ? $gasto / $kmRodado : null,
        'consumo_medio' => $consumos ? round(array_sum($consumos) / count($consumos), 1) : null,
    ];
}

/**
 * Status de um lembrete de manutenção: 'vencido', 'proximo' ou 'ok'.
 * Lembrete por KM usa o km_atual_veiculo (maior km_atual já registrado pro
 * veículo); sem nenhum registro ainda, considera "ok" (não dá pra saber).
 */
function calcularStatusLembrete(array $lembrete): array
{
    $rotulos = [
        'vencido' => ['Vencido', 'bg-danger'],
        'proximo' => ['Próximo', 'bg-warning text-dark'],
        'ok'      => ['Em dia', 'bg-success'],
    ];

    if ($lembrete['tipo_alvo'] === 'Data') {
        $hoje = new DateTime('today');
        $alvo = new DateTime((string) $lembrete['data_alvo']);
        $dias = (int) $hoje->diff($alvo)->format('%r%a');
        $status = $dias < 0 ? 'vencido' : ($dias <= 15 ? 'proximo' : 'ok');
    } else {
        $atual = $lembrete['km_atual_veiculo'] !== null ? (int) $lembrete['km_atual_veiculo'] : null;
        if ($atual === null) {
            $status = 'ok';
        } else {
            $restante = (int) $lembrete['km_alvo'] - $atual;
            $status = $restante <= 0 ? 'vencido' : ($restante <= 500 ? 'proximo' : 'ok');
        }
    }

    return ['status' => $status, 'rotulo' => $rotulos[$status][0], 'classe' => $rotulos[$status][1]];
}

/**
 * Sequência (streak) de meses consecutivos com pelo menos 1 registro, e um
 * conjunto de conquistas por marco (abastecimentos registrados, consumo em
 * melhora no mês, manutenção em dia). Tudo calculado na hora a partir de
 * registros/lembretes existentes — não guarda estado próprio, então nunca
 * fica desatualizado.
 */
function calcularConquistas(PDO $pdo, int $usuarioId): array
{
    // Sequência de meses: conta pra trás a partir do mês atual (ou do último
    // mês com registro, se o mês corrente ainda estiver zerado — não
    // "quebra" a sequência só porque o mês acabou de começar).
    $mesesStmt = $pdo->prepare(
        "SELECT DISTINCT DATE_FORMAT(r.data, '%Y-%m') AS mes
         FROM registros r INNER JOIN veiculos v ON v.id = r.veiculo_id
         WHERE " . condicaoAcessoVeiculo('v')
    );
    bindAcessoVeiculo($mesesStmt, $usuarioId);
    $mesesStmt->execute();
    $mesesComRegistro = array_column($mesesStmt->fetchAll(), 'mes');

    $sequenciaMeses = 0;
    $cursor = new DateTime('first day of this month');
    if (!in_array($cursor->format('Y-m'), $mesesComRegistro, true)) {
        $cursor->modify('-1 month');
    }
    while (in_array($cursor->format('Y-m'), $mesesComRegistro, true)) {
        $sequenciaMeses++;
        $cursor->modify('-1 month');
    }

    // Total de abastecimentos — base dos marcos de quilometragem percorrida.
    $totalStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM registros r INNER JOIN veiculos v ON v.id = r.veiculo_id
         WHERE " . condicaoAcessoVeiculo('v') . " AND r.tipo_registro = 'Abastecimento'"
    );
    bindAcessoVeiculo($totalStmt, $usuarioId);
    $totalStmt->execute();
    $totalAbastecimentos = (int) $totalStmt->fetchColumn();

    // Consumo médio do mês atual x mês anterior (só entre abastecimentos
    // consecutivos do MESMO veículo) — melhora vira a conquista "Economia do Mês".
    $consumoStmt = $pdo->prepare(
        "SELECT mes, AVG((km_atual - km_anterior) / litros) AS consumo_medio FROM (
            SELECT DATE_FORMAT(r.data, '%Y-%m') AS mes, r.km_atual, r.litros,
                   LAG(r.km_atual) OVER (PARTITION BY r.veiculo_id ORDER BY r.km_atual) AS km_anterior
            FROM registros r INNER JOIN veiculos v ON v.id = r.veiculo_id
            WHERE " . condicaoAcessoVeiculo('v') . "
              AND r.tipo_registro = 'Abastecimento' AND r.litros IS NOT NULL
         ) t
         WHERE km_anterior IS NOT NULL AND km_atual > km_anterior
         GROUP BY mes ORDER BY mes DESC LIMIT 2"
    );
    bindAcessoVeiculo($consumoStmt, $usuarioId);
    $consumoStmt->execute();
    $consumoPorMes = $consumoStmt->fetchAll();
    $mesAtual = (new DateTime('today'))->format('Y-m');
    $economiaMes = count($consumoPorMes) === 2
        && $consumoPorMes[0]['mes'] === $mesAtual
        && (float) $consumoPorMes[0]['consumo_medio'] > (float) $consumoPorMes[1]['consumo_medio'];

    // Manutenção em dia: existe ao menos 1 lembrete ativo e nenhum vencido.
    $lembretesStmt = $pdo->prepare(
        "SELECT l.tipo_alvo, l.km_alvo, l.data_alvo,
                (SELECT MAX(r.km_atual) FROM registros r WHERE r.veiculo_id = l.veiculo_id) AS km_atual_veiculo
         FROM lembretes l INNER JOIN veiculos v ON v.id = l.veiculo_id
         WHERE " . condicaoAcessoVeiculo('v') . " AND l.concluido_em IS NULL"
    );
    bindAcessoVeiculo($lembretesStmt, $usuarioId);
    $lembretesStmt->execute();
    $lembretesAtivos = $lembretesStmt->fetchAll();
    $temLembreteVencido = false;
    foreach ($lembretesAtivos as $l) {
        if (calcularStatusLembrete($l)['status'] === 'vencido') {
            $temLembreteVencido = true;
            break;
        }
    }
    $emDia = count($lembretesAtivos) > 0 && !$temLembreteVencido;

    // Colaborador da comunidade: nº de preços que a conta já reportou (selo a
    // partir de 5 contribuições). Vale 0 pra quem não participa da comunidade.
    $contribuicoesComunidade = contarContribuicoesComunidade($pdo, $usuarioId);

    $marcos = [1 => 'Primeira Carga', 10 => '10 Abastecimentos', 25 => '25 Abastecimentos',
               50 => '50 Abastecimentos', 100 => 'Motorista Veterano'];
    $proximoMarco = null;
    foreach ($marcos as $qtd => $titulo) {
        if ($totalAbastecimentos < $qtd) { $proximoMarco = ['qtd' => $qtd, 'titulo' => $titulo]; break; }
    }

    return [
        'sequenciaMeses' => $sequenciaMeses,
        'proximoMarco' => $proximoMarco,
        'totalAbastecimentos' => $totalAbastecimentos,
        'badges' => [
            ['codigo' => 'primeira_carga', 'titulo' => 'Primeira Carga', 'icone' => 'bi-fuel-pump-fill',
                'conquistada' => $totalAbastecimentos >= 1],
            ['codigo' => 'dez_abastecimentos', 'titulo' => '10 Abastecimentos', 'icone' => 'bi-award-fill',
                'conquistada' => $totalAbastecimentos >= 10],
            ['codigo' => 'cinquenta_abastecimentos', 'titulo' => 'Motorista Veterano', 'icone' => 'bi-trophy-fill',
                'conquistada' => $totalAbastecimentos >= 50],
            ['codigo' => 'economia_mes', 'titulo' => 'Economia do Mês', 'icone' => 'bi-graph-down-arrow',
                'conquistada' => $economiaMes],
            ['codigo' => 'em_dia', 'titulo' => 'Manutenção em Dia', 'icone' => 'bi-patch-check-fill',
                'conquistada' => $emDia],
            ['codigo' => 'colaborador_comunidade', 'titulo' => 'Colaborador da Comunidade', 'icone' => 'bi-people-fill',
                'conquistada' => $contribuicoesComunidade >= 5],
        ],
    ];
}

const RETROSPECTIVA_MESES = [
    1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril', 5 => 'Maio', 6 => 'Junho',
    7 => 'Julho', 8 => 'Agosto', 9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro',
];

/**
 * Retrospectiva anual ("Wrapped"): consolida, para um ano, os números de
 * TODOS os veículos que o usuário acessa (dono ou colaborador). Só agrega o
 * que já existe em `registros` — nenhuma tabela nova. Reusa o mesmo escopo de
 * acesso (condicaoAcessoVeiculo) e o cálculo de consumo por trechos
 * (calcularTrechosConsumo) do resto do app, então os números batem com os
 * relatórios. Retorna 'tem_dados' => false quando o ano está vazio.
 */
function calcularRetrospectiva(PDO $pdo, int $usuarioId, int $ano): array
{
    $cond = condicaoAcessoVeiculo('v');

    // Totais do ano: gasto, nº de abastecimentos e litros.
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(r.valor_pago), 0) AS gasto,
                COALESCE(SUM(r.tipo_registro = 'Abastecimento'), 0) AS abastecimentos,
                COALESCE(SUM(r.litros), 0) AS litros
         FROM registros r INNER JOIN veiculos v ON v.id = r.veiculo_id
         WHERE {$cond} AND YEAR(r.data) = :ano"
    );
    bindAcessoVeiculo($stmt, $usuarioId);
    $stmt->bindValue(':ano', $ano, PDO::PARAM_INT);
    $stmt->execute();
    $totais = $stmt->fetch();

    // Gasto do ano anterior, pra comparação.
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(r.valor_pago), 0)
         FROM registros r INNER JOIN veiculos v ON v.id = r.veiculo_id
         WHERE {$cond} AND YEAR(r.data) = :ano"
    );
    bindAcessoVeiculo($stmt, $usuarioId);
    $stmt->bindValue(':ano', $ano - 1, PDO::PARAM_INT);
    $stmt->execute();
    $gastoAnterior = (float) $stmt->fetchColumn();

    // Km rodado (delta de odômetro por veículo, dentro do ano).
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(GREATEST(delta, 0)), 0) FROM (
            SELECT r.km_atual - LAG(r.km_atual) OVER (PARTITION BY r.veiculo_id ORDER BY r.km_atual) AS delta
            FROM registros r INNER JOIN veiculos v ON v.id = r.veiculo_id
            WHERE {$cond} AND YEAR(r.data) = :ano
         ) t WHERE delta IS NOT NULL"
    );
    bindAcessoVeiculo($stmt, $usuarioId);
    $stmt->bindValue(':ano', $ano, PDO::PARAM_INT);
    $stmt->execute();
    $kmRodado = (int) $stmt->fetchColumn();

    // Mês que mais gastou.
    $stmt = $pdo->prepare(
        "SELECT MONTH(r.data) AS mes, SUM(r.valor_pago) AS total
         FROM registros r INNER JOIN veiculos v ON v.id = r.veiculo_id
         WHERE {$cond} AND YEAR(r.data) = :ano
         GROUP BY mes ORDER BY total DESC LIMIT 1"
    );
    bindAcessoVeiculo($stmt, $usuarioId);
    $stmt->bindValue(':ano', $ano, PDO::PARAM_INT);
    $stmt->execute();
    $mesTopRow = $stmt->fetch();
    $mesTop = $mesTopRow ? [
        'label' => RETROSPECTIVA_MESES[(int) $mesTopRow['mes']] ?? '',
        'total' => (float) $mesTopRow['total'],
    ] : null;

    // Gasto por categoria (combustível / manutenção / despesas).
    $stmt = $pdo->prepare(
        "SELECT CASE r.tipo_registro
                    WHEN 'Abastecimento' THEN 'Combustível'
                    WHEN 'Manutencao' THEN 'Manutenção'
                    ELSE 'Despesas' END AS categoria,
                SUM(r.valor_pago) AS total
         FROM registros r INNER JOIN veiculos v ON v.id = r.veiculo_id
         WHERE {$cond} AND YEAR(r.data) = :ano
         GROUP BY categoria ORDER BY total DESC"
    );
    bindAcessoVeiculo($stmt, $usuarioId);
    $stmt->bindValue(':ano', $ano, PDO::PARAM_INT);
    $stmt->execute();
    $porCategoria = $stmt->fetchAll();

    // Consumo médio do ano: junta os trechos de todos os veículos acessíveis.
    $veiculosStmt = $pdo->prepare("SELECT v.id FROM veiculos v WHERE {$cond}");
    bindAcessoVeiculo($veiculosStmt, $usuarioId);
    $veiculosStmt->execute();
    $consumos = [];
    foreach ($veiculosStmt->fetchAll(PDO::FETCH_COLUMN) as $veiculoId) {
        $trechos = calcularTrechosConsumo($pdo, $usuarioId, (int) $veiculoId, "{$ano}-01-01", "{$ano}-12-31");
        foreach ($trechos as $t) {
            $consumos[] = $t['consumo'];
        }
    }
    $consumoMedio = $consumos ? round(array_sum($consumos) / count($consumos), 1) : null;

    $gasto = (float) $totais['gasto'];
    $variacao = $gastoAnterior > 0 ? (int) round((($gasto - $gastoAnterior) / $gastoAnterior) * 100) : null;

    return [
        'ano'              => $ano,
        'tem_dados'        => ((int) $totais['abastecimentos'] > 0 || $gasto > 0),
        'gasto'            => $gasto,
        'gasto_anterior'   => $gastoAnterior,
        'variacao_pct'     => $variacao,
        'km_rodado'        => $kmRodado,
        'abastecimentos'   => (int) $totais['abastecimentos'],
        'litros'           => round((float) $totais['litros'], 2),
        'consumo_medio'    => $consumoMedio,
        'mes_maior_gasto'  => $mesTop,
        'por_categoria'    => $porCategoria,
    ];
}

// --- Compartilhamento de veículo entre contas -------------------------------
// Um veículo continua tendo um único dono (veiculos.usuario_id) — quem pode
// editar/excluir o veículo, gerenciar o passaporte (link público) e
// convidar/remover colaboradores. veiculo_compartilhamentos é a lista de
// contas ADICIONAIS que passam a poder registrar/ver abastecimentos,
// manutenções, despesas e lembretes desse veículo (ver
// db/migrations/0008_veiculo_compartilhamento.sql).
//
// DECISÃO DE PRODUTO: o colaborador convidado enxerga o HISTÓRICO COMPLETO
// do veículo, não só os registros a partir do convite. Dois motivos: (1) é
// o mesmo veículo físico — esconder parte do histórico fragmentaria as
// contas de km/l e gasto total, que dependem de uma sequência contínua de
// odômetro; (2) o caso de uso ("casal dividindo carro") pressupõe
// transparência mútua sobre o veículo compartilhado. Quem quiser manter um
// histórico privado antes de compartilhar deve cadastrar um veículo novo.

/**
 * Condição SQL (a incluir num WHERE/ON já filtrado por $alias.id) que
 * verifica se o usuário é o DONO do veículo OU um colaborador convidado.
 * Usa dois placeholders nomeados distintos (não o mesmo nome duas vezes)
 * porque o driver MySQL do PDO, com EMULATE_PREPARES desligado (ver
 * conexao.php), não aceita reaproveitar um placeholder nomeado repetido na
 * mesma query — bindAcessoVeiculo() cobre os dois com o mesmo valor.
 */
function condicaoAcessoVeiculo(string $alias = 'v'): string
{
    return "({$alias}.usuario_id = :acesso_usuario_id OR EXISTS (
        SELECT 1 FROM veiculo_compartilhamentos vc
        WHERE vc.veiculo_id = {$alias}.id AND vc.usuario_id = :acesso_usuario_id_vc
    ))";
}

/** Faz o bind dos dois placeholders usados por condicaoAcessoVeiculo(). */
function bindAcessoVeiculo(PDOStatement $stmt, int $usuarioId): void
{
    $stmt->bindValue(':acesso_usuario_id', $usuarioId, PDO::PARAM_INT);
    $stmt->bindValue(':acesso_usuario_id_vc', $usuarioId, PDO::PARAM_INT);
}

/** Versão booleana pontual (um veículo específico), pra checagens simples. */
function usuarioTemAcessoVeiculo(PDO $pdo, int $usuarioId, int $veiculoId): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM veiculos v WHERE v.id = :veiculo_id AND ' . condicaoAcessoVeiculo('v')
    );
    $stmt->bindValue(':veiculo_id', $veiculoId, PDO::PARAM_INT);
    bindAcessoVeiculo($stmt, $usuarioId);
    $stmt->execute();

    return (bool) $stmt->fetchColumn();
}

/**
 * Todos os veículos que o usuário pode ver/usar: os próprios e os
 * compartilhados com ele. 'compartilhado' distingue os dois na tela (ex.:
 * "Moto do João (compartilhado)"), sem misturar dados de outros usuários —
 * cada linha continua sendo só metadado do próprio veículo.
 */
function veiculosAcessiveis(PDO $pdo, int $usuarioId): array
{
    $stmt = $pdo->prepare(
        'SELECT v.id, v.nome, v.tipo, v.cor, v.placa, v.tanque_litros, v.peso_kg,
                (v.usuario_id = :usuario_id) AS e_dono
         FROM veiculos v
         WHERE ' . condicaoAcessoVeiculo('v') . '
         ORDER BY v.nome'
    );
    $stmt->bindValue(':usuario_id', $usuarioId, PDO::PARAM_INT);
    bindAcessoVeiculo($stmt, $usuarioId);
    $stmt->execute();

    return array_map(static function (array $v): array {
        $v['e_dono'] = (bool) $v['e_dono'];
        return $v;
    }, $stmt->fetchAll());
}

/**
 * Convida (por e-mail) uma conta a colaborar num veículo — mesmo padrão do
 * convite de conta (convidar.php): token de 32 bytes, só o hash fica no
 * banco, validade de 7 dias. Só o DONO do veículo pode convidar; retorna
 * null se $usuarioId não for dono, sem criar nada.
 */
function criarConviteVeiculo(PDO $pdo, int $usuarioId, int $veiculoId, string $email): ?string
{
    $dono = $pdo->prepare('SELECT 1 FROM veiculos WHERE id = :id AND usuario_id = :usuario_id');
    $dono->execute([':id' => $veiculoId, ':usuario_id' => $usuarioId]);
    if (!$dono->fetchColumn()) {
        return null;
    }

    $token     = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $expiraEm  = (new DateTime())->modify('+7 days')->format('Y-m-d H:i:s');

    $stmt = $pdo->prepare(
        'INSERT INTO veiculo_convites (veiculo_id, email, token_hash, criado_por, expira_em)
         VALUES (:veiculo_id, :email, :token_hash, :criado_por, :expira_em)'
    );
    $stmt->execute([
        ':veiculo_id' => $veiculoId,
        ':email'      => $email,
        ':token_hash' => $tokenHash,
        ':criado_por' => $usuarioId,
        ':expira_em'  => $expiraEm,
    ]);

    return $token;
}

/**
 * Aceita um convite de veículo: cria o compartilhamento pro usuário logado
 * e marca o convite como usado. Trava a linha (FOR UPDATE) pra garantir uso
 * único mesmo com duas requisições simultâneas, mesmo padrão de convite.php.
 * Retorna o veiculo_id em caso de sucesso, ou null se o token for
 * inválido/expirado/já usado.
 */
function aceitarConviteVeiculo(PDO $pdo, string $token, int $usuarioId): ?int
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $tokenHash = hash('sha256', $token);

    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare(
            'SELECT id, veiculo_id FROM veiculo_convites
             WHERE token_hash = :token_hash AND usado_em IS NULL AND expira_em > NOW() FOR UPDATE'
        );
        $lock->execute([':token_hash' => $tokenHash]);
        $convite = $lock->fetch();

        if (!$convite) {
            $pdo->rollBack();
            return null;
        }

        $pdo->prepare(
            'INSERT IGNORE INTO veiculo_compartilhamentos (veiculo_id, usuario_id) VALUES (:veiculo_id, :usuario_id)'
        )->execute([':veiculo_id' => $convite['veiculo_id'], ':usuario_id' => $usuarioId]);

        $pdo->prepare('UPDATE veiculo_convites SET usado_em = NOW() WHERE id = :id')
            ->execute([':id' => $convite['id']]);

        $pdo->commit();
        return (int) $convite['veiculo_id'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Remove um compartilhamento. $quemRemove pode ser o DONO do veículo
 * (removendo qualquer colaborador) ou o próprio colaborador (saindo por
 * conta própria) — nunca um terceiro sem relação com o veículo. Retorna
 * true se algo foi removido.
 */
function removerCompartilhamentoVeiculo(PDO $pdo, int $quemRemove, int $veiculoId, int $usuarioIdRemovido): bool
{
    $ehDono = $pdo->prepare('SELECT 1 FROM veiculos WHERE id = :id AND usuario_id = :usuario_id');
    $ehDono->execute([':id' => $veiculoId, ':usuario_id' => $quemRemove]);
    $autorizado = (bool) $ehDono->fetchColumn() || $quemRemove === $usuarioIdRemovido;
    if (!$autorizado) {
        return false;
    }

    $stmt = $pdo->prepare(
        'DELETE FROM veiculo_compartilhamentos WHERE veiculo_id = :veiculo_id AND usuario_id = :usuario_id'
    );
    $stmt->execute([':veiculo_id' => $veiculoId, ':usuario_id' => $usuarioIdRemovido]);

    return $stmt->rowCount() > 0;
}

/** Colaboradores atuais de um veículo (pra tela de gerenciamento do dono). */
function colaboradoresVeiculo(PDO $pdo, int $veiculoId): array
{
    $stmt = $pdo->prepare(
        'SELECT u.id, u.nome, u.email, vc.criado_em
         FROM veiculo_compartilhamentos vc
         INNER JOIN usuarios u ON u.id = vc.usuario_id
         WHERE vc.veiculo_id = :veiculo_id
         ORDER BY vc.criado_em'
    );
    $stmt->execute([':veiculo_id' => $veiculoId]);
    return $stmt->fetchAll();
}

// --- Postos de combustível ----------------------------------------------------
// Lista pessoal (por conta) de postos, com localização opcional e marcação
// de favorito — usada no registro de abastecimento (posto_id opcional) e
// pra comparar preço médio por posto em relatorios.php. Não é
// compartilhada entre contas que dividem um veículo (ver
// veiculo_compartilhamentos): cada colaborador mantém a própria lista.

function listarPostos(PDO $pdo, int $usuarioId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, nome, localizacao, favorito, estabelecimento_id FROM postos
         WHERE usuario_id = :usuario_id ORDER BY favorito DESC, nome'
    );
    $stmt->execute([':usuario_id' => $usuarioId]);
    return $stmt->fetchAll();
}

function criarPosto(PDO $pdo, int $usuarioId, string $nome, ?string $localizacao): array
{
    $nome = trim($nome);
    if ($nome === '' || mb_strlen($nome) > 100) {
        return ['ok' => false, 'erro' => 'Nome do posto inválido (máx. 100 caracteres).'];
    }
    $localizacao = $localizacao !== null ? trim($localizacao) : null;
    if ($localizacao !== null && mb_strlen($localizacao) > 255) {
        return ['ok' => false, 'erro' => 'Localização muito longa (máx. 255 caracteres).'];
    }

    $stmt = $pdo->prepare('INSERT INTO postos (usuario_id, nome, localizacao) VALUES (:usuario_id, :nome, :localizacao)');
    $stmt->execute([
        ':usuario_id'  => $usuarioId,
        ':nome'        => $nome,
        ':localizacao' => $localizacao !== '' ? $localizacao : null,
    ]);

    return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
}

/** Alterna favorito/nome/localização de um posto, escopado ao dono. */
function atualizarPosto(PDO $pdo, int $usuarioId, int $postoId, string $nome, ?string $localizacao): array
{
    $nome = trim($nome);
    if ($nome === '' || mb_strlen($nome) > 100) {
        return ['ok' => false, 'erro' => 'Nome do posto inválido (máx. 100 caracteres).'];
    }
    $localizacao = $localizacao !== null ? trim($localizacao) : null;

    $stmt = $pdo->prepare(
        'UPDATE postos SET nome = :nome, localizacao = :localizacao
         WHERE id = :id AND usuario_id = :usuario_id'
    );
    $stmt->execute([
        ':nome'        => $nome,
        ':localizacao' => $localizacao !== '' ? $localizacao : null,
        ':id'          => $postoId,
        ':usuario_id'  => $usuarioId,
    ]);

    return ['ok' => $stmt->rowCount() > 0];
}

function alternarFavoritoPosto(PDO $pdo, int $usuarioId, int $postoId): void
{
    $stmt = $pdo->prepare(
        'UPDATE postos SET favorito = NOT favorito WHERE id = :id AND usuario_id = :usuario_id'
    );
    $stmt->execute([':id' => $postoId, ':usuario_id' => $usuarioId]);
}

/** Exclui um posto do usuário — registros que apontavam pra ele ficam com posto_id NULL (FK ON DELETE SET NULL). */
function excluirPosto(PDO $pdo, int $usuarioId, int $postoId): bool
{
    $stmt = $pdo->prepare('DELETE FROM postos WHERE id = :id AND usuario_id = :usuario_id');
    $stmt->execute([':id' => $postoId, ':usuario_id' => $usuarioId]);

    return $stmt->rowCount() > 0;
}

/**
 * Preço médio por litro pago em cada posto, dentro do recorte de
 * veículo/período já usado no resto de relatorios.php — só considera
 * abastecimentos com posto informado (os sem posto não entram em nenhuma
 * linha da comparação). Sempre restrito aos veículos acessíveis ao usuário.
 */
function precoMedioPorPosto(PDO $pdo, int $usuarioId, ?int $veiculoId, ?string $dataInicio, ?string $dataFim): array
{
    $filtro = ($veiculoId !== null ? ' AND r.veiculo_id = :veiculo_id' : '')
        . ($dataInicio !== null ? ' AND r.data >= :data_inicio' : '')
        . ($dataFim !== null ? ' AND r.data <= :data_fim' : '');

    $stmt = $pdo->prepare(
        "SELECT p.id, p.nome, p.favorito,
                COUNT(*) AS total_abastecimentos,
                SUM(r.valor_pago) / SUM(r.litros) AS preco_medio_litro,
                MAX(r.data) AS ultimo_abastecimento
         FROM registros r
         INNER JOIN veiculos v ON v.id = r.veiculo_id
         INNER JOIN postos p ON p.id = r.posto_id
         WHERE " . condicaoAcessoVeiculo('v') . "
           AND p.usuario_id = :usuario_id_posto
           AND r.tipo_registro = 'Abastecimento' AND r.litros IS NOT NULL AND r.litros > 0" . $filtro . '
         GROUP BY p.id, p.nome, p.favorito
         ORDER BY preco_medio_litro ASC'
    );
    bindAcessoVeiculo($stmt, $usuarioId);
    $stmt->bindValue(':usuario_id_posto', $usuarioId, PDO::PARAM_INT);
    if ($veiculoId !== null) {
        $stmt->bindValue(':veiculo_id', $veiculoId, PDO::PARAM_INT);
    }
    if ($dataInicio !== null) {
        $stmt->bindValue(':data_inicio', $dataInicio);
    }
    if ($dataFim !== null) {
        $stmt->bindValue(':data_fim', $dataFim);
    }
    $stmt->execute();

    return $stmt->fetchAll();
}

// ---------------------------------------------------------------------------
// Comunidade de preços (mapa colaborativo, entrega "lista primeiro")
// ---------------------------------------------------------------------------
// Transforma abastecimentos reais (preço = valor_pago / litros) de usuários
// OPT-IN num dado coletivo: "postos mais baratos perto de você". Tudo que sai
// pra fora é agregado (mediana) e passa pelo mesmo k-anonimato do benchmark
// de consumo — nunca revela QUEM reportou, QUANDO por quem, nem liga o preço
// a um veículo/conta. Ver db/migrations/0011_comunidade.sql.

const COMUNIDADE_MIN_REPORTANTES = 3;   // k-anonimato: nº mínimo de CONTAS distintas por posto+combustível antes de exibir qualquer preço
const COMUNIDADE_JANELA_DIAS      = 45;  // só preços reportados nos últimos N dias entram no agregado (frescor)
const COMUNIDADE_DEDUP_METROS     = 60;  // dois postos a menos disso, com o mesmo nome normalizado, são o MESMO estabelecimento
const COMUNIDADE_RAIO_PADRAO_KM   = 15;  // raio de busca padrão da lista "perto de você"
const COMUNIDADE_PRECO_MIN        = 0.50; // R$/L — guarda de sanidade na entrada (rejeita lixo)
const COMUNIDADE_PRECO_MAX        = 30.0; // R$/L
const COMUNIDADE_CONFIRMACAO_MAX_HORA = 30; // teto de confirmações de preço por conta por hora (anti-abuso)

/** Normaliza o nome de um posto pra dedup: minúsculo, sem acento, espaços colapsados. */
function normalizarNomePosto(string $nome): string
{
    $nome = mb_strtolower(trim($nome), 'UTF-8');
    $semAcento = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nome);
    if ($semAcento !== false) {
        $nome = $semAcento;
    }
    $nome = preg_replace('/[^a-z0-9 ]+/', ' ', $nome) ?? $nome;
    $nome = preg_replace('/\s+/', ' ', $nome) ?? $nome;
    return trim($nome);
}

/** Distância em km entre duas coordenadas (Haversine). Puro, testável. */
function distanciaKm(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $r = 6371.0; // raio médio da Terra em km
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2
        + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

/** Mediana de uma lista de números. Puro, testável. Assume lista não vazia. */
function medianaFloat(array $valores): float
{
    sort($valores, SORT_NUMERIC);
    $n = count($valores);
    $meio = intdiv($n, 2);
    if ($n % 2 === 1) {
        return (float) $valores[$meio];
    }
    return ((float) $valores[$meio - 1] + (float) $valores[$meio]) / 2;
}

/** Coordenada plausível (não é (0,0) nem fora do globo). */
function coordenadaValida(float $lat, float $lng): bool
{
    if ($lat === 0.0 && $lng === 0.0) {
        return false;
    }
    return $lat >= -90.0 && $lat <= 90.0 && $lng >= -180.0 && $lng <= 180.0;
}

/**
 * Resolve (ou cria) o estabelecimento canônico pra um posto geolocalizado:
 * procura um já existente a até COMUNIDADE_DEDUP_METROS com o mesmo nome
 * normalizado; se achar, reusa (funde os "3 postos iguais" num só); senão,
 * cria. Conservador de propósito — nomes diferentes no mesmo ponto viram
 * estabelecimentos separados (melhor duplicar que fundir postos distintos).
 */
function resolverEstabelecimento(PDO $pdo, float $lat, float $lng, string $nome): int
{
    $normalizado = normalizarNomePosto($nome);
    $nomeExibicao = mb_substr(trim($nome), 0, 100, 'UTF-8');

    // Bounding box de ~60 m só pra pré-filtrar pelo índice de latitude; a
    // distância real é conferida com Haversine abaixo.
    $dGraus = (COMUNIDADE_DEDUP_METROS / 1000.0) / 111.0;
    $stmt = $pdo->prepare(
        'SELECT id, lat, lng FROM estabelecimentos
         WHERE nome_normalizado = :norm
           AND lat BETWEEN :lat_min AND :lat_max
           AND lng BETWEEN :lng_min AND :lng_max'
    );
    $stmt->execute([
        ':norm'    => $normalizado,
        ':lat_min' => $lat - $dGraus,
        ':lat_max' => $lat + $dGraus,
        ':lng_min' => $lng - $dGraus,
        ':lng_max' => $lng + $dGraus,
    ]);

    foreach ($stmt->fetchAll() as $cand) {
        $dist = distanciaKm($lat, $lng, (float) $cand['lat'], (float) $cand['lng']);
        if ($dist * 1000.0 <= COMUNIDADE_DEDUP_METROS) {
            return (int) $cand['id'];
        }
    }

    $insere = $pdo->prepare(
        'INSERT INTO estabelecimentos (nome_normalizado, nome_exibicao, lat, lng)
         VALUES (:norm, :exib, :lat, :lng)'
    );
    $insere->execute([
        ':norm' => $normalizado,
        ':exib' => $nomeExibicao,
        ':lat'  => $lat,
        ':lng'  => $lng,
    ]);
    return (int) $pdo->lastInsertId();
}

/** True se a conta optou por participar da comunidade de preços. */
function usuarioParticipaComunidade(PDO $pdo, int $usuarioId): bool
{
    $stmt = $pdo->prepare('SELECT participa_comunidade FROM usuarios WHERE id = :id');
    $stmt->execute([':id' => $usuarioId]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Importa (backfill) pra comunidade os abastecimentos recentes do usuário
 * feitos em postos já geolocalizados, pra o mapa não começar do zero. Sem
 * $postoId, varre todos os postos do usuário; com ele, só o posto dado.
 * Delega a registrarPrecoComunidadePorRegistro(), que já checa opt-in,
 * sanidade e idempotência — então chamar isto sem opt-in é inócuo.
 */
function backfillPrecosComunidade(PDO $pdo, int $usuarioId, ?int $postoId = null): void
{
    $sql = "SELECT r.id FROM registros r
            INNER JOIN postos p ON p.id = r.posto_id
                AND p.usuario_id = :usuario_id AND p.estabelecimento_id IS NOT NULL
            WHERE r.tipo_registro = 'Abastecimento'
              AND r.data >= DATE_SUB(CURDATE(), INTERVAL :dias DAY)"
        . ($postoId !== null ? ' AND r.posto_id = :posto_id' : '');

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':usuario_id', $usuarioId, PDO::PARAM_INT);
    $stmt->bindValue(':dias', COMUNIDADE_JANELA_DIAS, PDO::PARAM_INT);
    if ($postoId !== null) {
        $stmt->bindValue(':posto_id', $postoId, PDO::PARAM_INT);
    }
    $stmt->execute();

    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $registroId) {
        registrarPrecoComunidadePorRegistro($pdo, $usuarioId, (int) $registroId);
    }
}

/**
 * Liga/desliga a participação na comunidade. Ao LIGAR, registra o
 * consentimento (comunidade_aceite_em) pra trilha LGPD e faz backfill dos
 * abastecimentos recentes em postos já geolocalizados (assim quem geolocalizou
 * ANTES de ativar não entra com o mapa vazio). Ao DESLIGAR, apaga TODOS os
 * reportes de preço da conta (direito de revogar o compartilhamento).
 */
function definirParticipacaoComunidade(PDO $pdo, int $usuarioId, bool $participar): void
{
    if ($participar) {
        $stmt = $pdo->prepare(
            'UPDATE usuarios SET participa_comunidade = 1, comunidade_aceite_em = NOW() WHERE id = :id'
        );
        $stmt->execute([':id' => $usuarioId]);
        backfillPrecosComunidade($pdo, $usuarioId);
        return;
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM precos_comunidade WHERE usuario_id = :id')
            ->execute([':id' => $usuarioId]);
        $pdo->prepare('UPDATE usuarios SET participa_comunidade = 0, comunidade_aceite_em = NULL WHERE id = :id')
            ->execute([':id' => $usuarioId]);
        $pdo->commit();
    } catch (\Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Registra o preço de UM abastecimento na comunidade, se aplicável. Só age
 * quando: a conta é opt-in; o registro é um Abastecimento com litros/valor/
 * combustível; o posto usado é DESTE usuário e está geolocalizado (tem
 * estabelecimento_id); e o preço passa na guarda de sanidade. Idempotente por
 * registro_id (INSERT IGNORE) — replay da fila offline nunca duplica.
 */
function registrarPrecoComunidadePorRegistro(PDO $pdo, int $usuarioId, int $registroId): void
{
    if (!usuarioParticipaComunidade($pdo, $usuarioId)) {
        return;
    }

    $stmt = $pdo->prepare(
        "SELECT r.id, r.combustivel, r.litros, r.valor_pago, r.data, p.estabelecimento_id
         FROM registros r
         INNER JOIN postos p ON p.id = r.posto_id AND p.usuario_id = :usuario_id
         WHERE r.id = :registro_id
           AND r.tipo_registro = 'Abastecimento'
           AND r.litros IS NOT NULL AND r.litros > 0
           AND r.combustivel IS NOT NULL
           AND p.estabelecimento_id IS NOT NULL"
    );
    $stmt->execute([':usuario_id' => $usuarioId, ':registro_id' => $registroId]);
    $reg = $stmt->fetch();
    if (!$reg) {
        return;
    }

    $preco = round((float) $reg['valor_pago'] / (float) $reg['litros'], 3);
    if ($preco < COMUNIDADE_PRECO_MIN || $preco > COMUNIDADE_PRECO_MAX) {
        return; // guarda de sanidade: preço/L absurdo não entra no agregado
    }

    $insere = $pdo->prepare(
        'INSERT IGNORE INTO precos_comunidade
             (estabelecimento_id, usuario_id, combustivel, preco, registro_id, reportado_em)
         VALUES (:estab, :usuario, :combustivel, :preco, :registro, :data)'
    );
    $insere->execute([
        ':estab'       => (int) $reg['estabelecimento_id'],
        ':usuario'     => $usuarioId,
        ':combustivel' => $reg['combustivel'],
        ':preco'       => $preco,
        ':registro'    => (int) $reg['id'],
        ':data'        => $reg['data'],
    ]);
}

/**
 * Geolocaliza um posto do usuário ("usar minha localização"): grava lat/lng,
 * resolve/cria o estabelecimento canônico e vincula. Se a conta for opt-in,
 * faz backfill dos abastecimentos recentes desse posto (últimos
 * COMUNIDADE_JANELA_DIAS dias) na comunidade, pra não começar do zero.
 */
function geolocalizarPosto(PDO $pdo, int $usuarioId, int $postoId, float $lat, float $lng): array
{
    if (!coordenadaValida($lat, $lng)) {
        return ['ok' => false, 'erro' => 'Coordenada inválida.'];
    }

    $stmt = $pdo->prepare('SELECT id, nome FROM postos WHERE id = :id AND usuario_id = :usuario_id');
    $stmt->execute([':id' => $postoId, ':usuario_id' => $usuarioId]);
    $posto = $stmt->fetch();
    if (!$posto) {
        return ['ok' => false, 'erro' => 'Posto não encontrado.'];
    }

    $estabelecimentoId = resolverEstabelecimento($pdo, $lat, $lng, (string) $posto['nome']);

    $upd = $pdo->prepare(
        'UPDATE postos SET lat = :lat, lng = :lng, estabelecimento_id = :estab
         WHERE id = :id AND usuario_id = :usuario_id'
    );
    $upd->execute([
        ':lat'        => $lat,
        ':lng'        => $lng,
        ':estab'      => $estabelecimentoId,
        ':id'         => $postoId,
        ':usuario_id' => $usuarioId,
    ]);

    // Backfill dos abastecimentos recentes DESTE posto (inócuo se não for opt-in).
    backfillPrecosComunidade($pdo, $usuarioId, $postoId);

    return ['ok' => true, 'estabelecimento_id' => $estabelecimentoId];
}

/**
 * Lista os postos com preço agregado perto de uma coordenada. Sempre
 * agregado (mediana) e com k-anonimato: um par posto+combustível só aparece
 * com pelo menos COMUNIDADE_MIN_REPORTANTES contas DISTINTAS reportando nos
 * últimos COMUNIDADE_JANELA_DIAS dias — senão a "mediana" viraria, na
 * prática, o preço de uma pessoa só. Nunca expõe usuario_id nem data por
 * pessoa. Ordena por combustível pedido (mais barato) ou por distância.
 */
function precosComunidadeProximos(
    PDO $pdo,
    float $lat,
    float $lng,
    ?string $combustivel = null,
    float $raioKm = COMUNIDADE_RAIO_PADRAO_KM,
    int $limite = 30
): array {
    if (!coordenadaValida($lat, $lng)) {
        return [];
    }

    // Bounding box (retângulo) pra pré-filtrar pelo índice; o raio circular
    // real é aplicado depois via Haversine.
    $dLat = $raioKm / 111.0;
    $cosLat = cos(deg2rad($lat));
    $dLng = $raioKm / (111.0 * ($cosLat != 0.0 ? abs($cosLat) : 1e-6));

    $stmt = $pdo->prepare(
        'SELECT pc.estabelecimento_id, e.nome_exibicao, e.bandeira, e.lat, e.lng,
                pc.combustivel, pc.preco, pc.usuario_id, pc.reportado_em
         FROM precos_comunidade pc
         INNER JOIN estabelecimentos e ON e.id = pc.estabelecimento_id
         WHERE e.lat BETWEEN :lat_min AND :lat_max
           AND e.lng BETWEEN :lng_min AND :lng_max
           AND pc.reportado_em >= DATE_SUB(CURDATE(), INTERVAL :dias DAY)'
    );
    $stmt->bindValue(':lat_min', $lat - $dLat);
    $stmt->bindValue(':lat_max', $lat + $dLat);
    $stmt->bindValue(':lng_min', $lng - $dLng);
    $stmt->bindValue(':lng_max', $lng + $dLng);
    $stmt->bindValue(':dias', COMUNIDADE_JANELA_DIAS, PDO::PARAM_INT);
    $stmt->execute();

    // Agrupa em memória por estabelecimento -> combustível.
    $grupos = [];
    foreach ($stmt->fetchAll() as $linha) {
        $eid = (int) $linha['estabelecimento_id'];
        $comb = (string) $linha['combustivel'];
        if (!isset($grupos[$eid])) {
            $grupos[$eid] = [
                'nome'      => $linha['nome_exibicao'],
                'bandeira'  => $linha['bandeira'],
                'lat'       => (float) $linha['lat'],
                'lng'       => (float) $linha['lng'],
                'combs'     => [],
            ];
        }
        $grupos[$eid]['combs'][$comb][] = [
            'preco'    => (float) $linha['preco'],
            'usuario'  => (int) $linha['usuario_id'],
            'data'     => (string) $linha['reportado_em'],
        ];
    }

    $resultado = [];
    foreach ($grupos as $eid => $g) {
        $dist = distanciaKm($lat, $lng, $g['lat'], $g['lng']);
        if ($dist > $raioKm) {
            continue; // fora do raio circular real
        }

        $combustiveis = [];
        foreach ($g['combs'] as $comb => $reportes) {
            $contasDistintas = count(array_unique(array_column($reportes, 'usuario')));
            if ($contasDistintas < COMUNIDADE_MIN_REPORTANTES) {
                continue; // k-anonimato: amostra pequena demais, não expõe
            }
            $combustiveis[] = [
                'combustivel'   => $comb,
                'preco_mediano' => round(medianaFloat(array_column($reportes, 'preco')), 3),
                'reportantes'   => $contasDistintas,
                'atualizado_em' => max(array_column($reportes, 'data')),
            ];
        }

        if (!$combustiveis) {
            continue;
        }

        // Filtro por combustível pedido: só mantém postos que o têm.
        if ($combustivel !== null) {
            $combustiveis = array_values(array_filter(
                $combustiveis,
                static fn(array $c): bool => $c['combustivel'] === $combustivel
            ));
            if (!$combustiveis) {
                continue;
            }
        }

        $resultado[] = [
            'estabelecimento_id' => $eid,
            'nome'               => $g['nome'],
            'bandeira'           => $g['bandeira'],
            'distancia_km'       => round($dist, 1),
            'combustiveis'       => $combustiveis,
        ];
    }

    // Ordena: se pediu um combustível, do mais barato pro mais caro; senão,
    // do mais perto pro mais longe.
    if ($combustivel !== null) {
        usort($resultado, static fn(array $a, array $b): int
            => $a['combustiveis'][0]['preco_mediano'] <=> $b['combustiveis'][0]['preco_mediano']);
    } else {
        usort($resultado, static fn(array $a, array $b): int
            => $a['distancia_km'] <=> $b['distancia_km']);
    }

    return array_slice($resultado, 0, $limite);
}

/**
 * Confirma o preço atual de um posto em 1 toque (sem lançar abastecimento),
 * pra manter o mapa fresco. Exige opt-in, estabelecimento existente,
 * combustível válido e preço na faixa de sanidade; aplica rate-limit por hora
 * e deduplica: uma confirmação por conta/posto/combustível/dia (a mais recente
 * vence), o que também torna um replay da fila offline naturalmente idempotente.
 */
function confirmarPrecoComunidade(PDO $pdo, int $usuarioId, int $estabelecimentoId, string $combustivel, float $preco): array
{
    if (!usuarioParticipaComunidade($pdo, $usuarioId)) {
        return ['ok' => false, 'erro' => 'Ative a participação na comunidade em Minha Conta pra confirmar preços.'];
    }
    if (!in_array($combustivel, COMBUSTIVEIS_PERMITIDOS, true)) {
        return ['ok' => false, 'erro' => 'Combustível inválido.'];
    }
    if ($preco < COMUNIDADE_PRECO_MIN || $preco > COMUNIDADE_PRECO_MAX) {
        return ['ok' => false, 'erro' => 'Preço fora da faixa plausível (R$ 0,50 a R$ 30,00 por litro).'];
    }

    $existe = $pdo->prepare('SELECT 1 FROM estabelecimentos WHERE id = :id');
    $existe->execute([':id' => $estabelecimentoId]);
    if (!$existe->fetchColumn()) {
        return ['ok' => false, 'erro' => 'Posto não encontrado.'];
    }

    // Rate-limit: nº de confirmações da conta na última hora.
    $rl = $pdo->prepare(
        "SELECT COUNT(*) FROM precos_comunidade
         WHERE usuario_id = :id AND origem = 'confirmacao' AND criado_em >= (NOW() - INTERVAL 1 HOUR)"
    );
    $rl->execute([':id' => $usuarioId]);
    if ((int) $rl->fetchColumn() >= COMUNIDADE_CONFIRMACAO_MAX_HORA) {
        return ['ok' => false, 'erro' => 'Muitas confirmações em pouco tempo. Tente de novo mais tarde.'];
    }

    $pdo->beginTransaction();
    try {
        // "A mais recente vence": remove a confirmação anterior da mesma conta
        // pro mesmo posto/combustível hoje antes de inserir a nova.
        $pdo->prepare(
            "DELETE FROM precos_comunidade
             WHERE usuario_id = :id AND estabelecimento_id = :estab AND combustivel = :comb
               AND origem = 'confirmacao' AND reportado_em = CURDATE()"
        )->execute([':id' => $usuarioId, ':estab' => $estabelecimentoId, ':comb' => $combustivel]);

        $pdo->prepare(
            "INSERT INTO precos_comunidade
                 (estabelecimento_id, usuario_id, combustivel, preco, origem, registro_id, reportado_em)
             VALUES (:estab, :id, :comb, :preco, 'confirmacao', NULL, CURDATE())"
        )->execute([
            ':estab' => $estabelecimentoId,
            ':id'    => $usuarioId,
            ':comb'  => $combustivel,
            ':preco' => round($preco, 3),
        ]);
        $pdo->commit();
    } catch (\Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    return ['ok' => true];
}

/** Nº de reportes de preço que a conta já contribuiu (abastecimento + confirmação) — base do selo de gamificação. */
function contarContribuicoesComunidade(PDO $pdo, int $usuarioId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM precos_comunidade WHERE usuario_id = :id');
    $stmt->execute([':id' => $usuarioId]);
    return (int) $stmt->fetchColumn();
}

/**
 * Preço médio por litro que o usuário pagou (todos os abastecimentos dos
 * veículos que ele acessa) — usado só como valor PADRÃO editável na
 * calculadora de viagem. Null quando não há abastecimento com litros.
 */
function mediaPrecoLitroUsuario(PDO $pdo, int $usuarioId): ?float
{
    $stmt = $pdo->prepare(
        "SELECT AVG(r.valor_pago / r.litros)
         FROM registros r INNER JOIN veiculos v ON v.id = r.veiculo_id
         WHERE " . condicaoAcessoVeiculo('v') . "
           AND r.tipo_registro = 'Abastecimento' AND r.litros IS NOT NULL AND r.litros > 0"
    );
    bindAcessoVeiculo($stmt, $usuarioId);
    $stmt->execute();
    $media = $stmt->fetchColumn();
    return $media !== null ? round((float) $media, 3) : null;
}

/** Cidades do catálogo com coordenadas — pra calcular distância entre elas na viagem. */
function listarCidadesCoord(PDO $pdo): array
{
    return $pdo->query('SELECT nome, uf, lat, lng FROM cidades ORDER BY nome')->fetchAll();
}

// Sugestões de intervalo de manutenção por tipo de veículo (km) — valores
// aproximados/informativos, ponto de partida pro usuário criar um lembrete.
const MANUTENCAO_SUGESTOES = [
    'Moto'  => [['Troca de óleo', 3000], ['Filtro de ar', 12000], ['Relação/corrente', 15000], ['Pastilha de freio', 10000]],
    'Carro' => [['Troca de óleo', 10000], ['Filtro de ar', 15000], ['Filtro de combustível', 20000], ['Pastilha de freio', 30000], ['Correia dentada', 50000]],
    'Outro' => [['Troca de óleo', 8000], ['Revisão geral', 10000]],
];

/**
 * Previsão de manutenção de um veículo: calcula o RITMO de uso (km/dia e
 * km/mês) a partir dos registros dos últimos 180 dias e, com ele, prevê a
 * DATA em que cada lembrete por KM vai ser atingido. Também soma o gasto de
 * manutenção dos últimos 12 meses. Só usa dados que já existem — nenhuma
 * tabela nova. Retorna ['acesso' => false] se o veículo não é do usuário.
 */
function preverManutencao(PDO $pdo, int $usuarioId, int $veiculoId): array
{
    if (!usuarioTemAcessoVeiculo($pdo, $usuarioId, $veiculoId)) {
        return ['acesso' => false];
    }
    $cond = condicaoAcessoVeiculo('v');

    // Ritmo: km rodados por dia nos últimos 180 dias.
    $stmt = $pdo->prepare(
        "SELECT MIN(r.km_atual) AS mn, MAX(r.km_atual) AS mx,
                DATEDIFF(MAX(r.data), MIN(r.data)) AS dias, COUNT(*) AS c
         FROM registros r INNER JOIN veiculos v ON v.id = r.veiculo_id
         WHERE {$cond} AND v.id = :vid AND r.data >= DATE_SUB(CURDATE(), INTERVAL 180 DAY)"
    );
    bindAcessoVeiculo($stmt, $usuarioId);
    $stmt->bindValue(':vid', $veiculoId, PDO::PARAM_INT);
    $stmt->execute();
    $j = $stmt->fetch();

    $kmDia = null;
    if ((int) $j['c'] >= 2 && (int) $j['dias'] > 0 && (int) $j['mx'] > (int) $j['mn']) {
        $kmDia = ((int) $j['mx'] - (int) $j['mn']) / (int) $j['dias'];
    }

    // Km atual do veículo (maior odômetro já registrado).
    $stmt = $pdo->prepare('SELECT MAX(km_atual) FROM registros WHERE veiculo_id = :vid');
    $stmt->bindValue(':vid', $veiculoId, PDO::PARAM_INT);
    $stmt->execute();
    $kmAtual = $stmt->fetchColumn();
    $kmAtual = $kmAtual !== null ? (int) $kmAtual : null;

    // Lembretes por KM ainda ativos → previsão de data no ritmo atual.
    $stmt = $pdo->prepare(
        "SELECT l.descricao, l.km_alvo
         FROM lembretes l INNER JOIN veiculos v ON v.id = l.veiculo_id
         WHERE {$cond} AND v.id = :vid AND l.tipo_alvo = 'KM' AND l.concluido_em IS NULL
         ORDER BY l.km_alvo ASC"
    );
    bindAcessoVeiculo($stmt, $usuarioId);
    $stmt->bindValue(':vid', $veiculoId, PDO::PARAM_INT);
    $stmt->execute();

    $previsoes = [];
    foreach ($stmt->fetchAll() as $l) {
        $kmFaltando = $kmAtual !== null ? (int) $l['km_alvo'] - $kmAtual : null;
        $dataPrevista = null;
        $vencido = ($kmFaltando !== null && $kmFaltando <= 0);
        if (!$vencido && $kmFaltando !== null && $kmDia !== null && $kmDia > 0) {
            $dias = (int) ceil($kmFaltando / $kmDia);
            $dataPrevista = (new DateTime('today'))->modify("+{$dias} days")->format('Y-m-d');
        }
        $previsoes[] = [
            'descricao'     => $l['descricao'],
            'km_alvo'       => (int) $l['km_alvo'],
            'km_faltando'   => $kmFaltando,
            'vencido'       => $vencido,
            'data_prevista' => $dataPrevista,
        ];
    }

    // Gasto de manutenção nos últimos 12 meses.
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(r.valor_pago), 0)
         FROM registros r INNER JOIN veiculos v ON v.id = r.veiculo_id
         WHERE {$cond} AND v.id = :vid AND r.tipo_registro = 'Manutencao'
           AND r.data >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)"
    );
    bindAcessoVeiculo($stmt, $usuarioId);
    $stmt->bindValue(':vid', $veiculoId, PDO::PARAM_INT);
    $stmt->execute();
    $custo12m = (float) $stmt->fetchColumn();

    return [
        'acesso'         => true,
        'km_atual'       => $kmAtual,
        'km_dia'         => $kmDia !== null ? round($kmDia, 1) : null,
        'km_mes'         => $kmDia !== null ? (int) round($kmDia * 30) : null,
        'previsoes'      => $previsoes,
        'manutencao_12m' => $custo12m,
    ];
}

/** Resolve uma cidade do catálogo pelo slug (ex.: "sao-paulo-sp"). Null se não existe. */
function buscarCidadePorSlug(PDO $pdo, string $slug): ?array
{
    $stmt = $pdo->prepare('SELECT id, slug, nome, uf, lat, lng, raio_km FROM cidades WHERE slug = :slug');
    $stmt->execute([':slug' => $slug]);
    $cidade = $stmt->fetch();
    return $cidade === false ? null : $cidade;
}

/** Todas as cidades do catálogo, ordenadas por nome — diretório das páginas públicas. */
function listarCidades(PDO $pdo): array
{
    return $pdo->query('SELECT slug, nome, uf FROM cidades ORDER BY nome')->fetchAll();
}

const COMBUSTIVEIS_PERMITIDOS = ['Gasolina Comum', 'Gasolina Aditivada', 'Etanol', 'Diesel', 'GNV', 'Outro'];
const CATEGORIAS_DESPESA_PERMITIDAS = ['Seguro', 'IPVA', 'Estacionamento', 'Pedagio', 'Multa', 'Lavagem', 'Outro'];

/**
 * Valida e normaliza os dados de um registro (usado tanto pelo formulário
 * clássico em adicionar.php quanto pela API usada pela fila offline).
 * Retorna ['ok' => bool, 'erros' => [...], 'valores' => [...prontos pro INSERT...]].
 */
function validarRegistro(PDO $pdo, int $usuarioId, array $dados): array
{
    $erros = [];

    $veiculoId        = filter_var($dados['veiculo_id'] ?? '', FILTER_VALIDATE_INT);
    $dataStr          = (string) ($dados['data'] ?? '');
    $kmAtual          = filter_var($dados['km_atual'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $tipoRegistro     = in_array($dados['tipo_registro'] ?? '', ['Abastecimento', 'Manutencao', 'Despesa'], true) ? $dados['tipo_registro'] : null;
    $valorPago        = filter_var($dados['valor_pago'] ?? '', FILTER_VALIDATE_FLOAT, ['options' => ['min_range' => 0]]);
    $litrosStr        = (string) ($dados['litros'] ?? '');
    $litros           = $litrosStr === '' ? null : filter_var($litrosStr, FILTER_VALIDATE_FLOAT, ['options' => ['min_range' => 0.01]]);
    $combustivel      = in_array($dados['combustivel'] ?? '', COMBUSTIVEIS_PERMITIDOS, true) ? $dados['combustivel'] : null;
    $categoriaDespesa = in_array($dados['categoria_despesa'] ?? '', CATEGORIAS_DESPESA_PERMITIDAS, true) ? $dados['categoria_despesa'] : null;
    $postoIdStr       = (string) ($dados['posto_id'] ?? '');
    $postoId          = $postoIdStr === '' ? null : filter_var($postoIdStr, FILTER_VALIDATE_INT);
    // Ausente = assume tanque cheio (clientes antigos, ainda sem o campo,
    // mantêm o comportamento anterior à migração 0002). Formulários HTML
    // sempre mandam '1' ou '0' explicitamente (ver adicionar.php).
    $tanqueCheio      = filter_var($dados['tanque_cheio'] ?? '1', FILTER_VALIDATE_BOOLEAN);
    $descricao        = trim((string) ($dados['descricao'] ?? ''));
    $dataRegistro     = DateTime::createFromFormat('Y-m-d', $dataStr);

    if (!$veiculoId) {
        $erros[] = 'Selecione um veículo válido.';
    } elseif (!usuarioTemAcessoVeiculo($pdo, $usuarioId, $veiculoId)) {
        $erros[] = 'Veículo não encontrado.';
    }
    if (!$dataRegistro || $dataRegistro->format('Y-m-d') !== $dataStr) {
        $erros[] = 'Data inválida.';
    }
    if ($kmAtual === false || $kmAtual === null) {
        $erros[] = 'KM atual inválido.';
    }
    if (!$tipoRegistro) {
        $erros[] = 'Tipo de registro inválido.';
    }
    if ($valorPago === false || $valorPago === null) {
        $erros[] = 'Valor pago inválido.';
    }
    if ($tipoRegistro === 'Abastecimento' && !$litros) {
        $erros[] = 'Informe os litros abastecidos.';
    }
    if ($tipoRegistro === 'Abastecimento' && !$combustivel) {
        $erros[] = 'Selecione o combustível.';
    }
    if ($tipoRegistro === 'Despesa' && !$categoriaDespesa) {
        $erros[] = 'Selecione a categoria da despesa.';
    }
    if (mb_strlen($descricao) > 255) {
        $erros[] = 'Descrição muito longa (máx. 255 caracteres).';
    }
    if ($postoId !== null) {
        if ($postoId === false || $postoId <= 0) {
            $erros[] = 'Posto inválido.';
        } else {
            $existePosto = $pdo->prepare('SELECT 1 FROM postos WHERE id = :id AND usuario_id = :usuario_id');
            $existePosto->execute([':id' => $postoId, ':usuario_id' => $usuarioId]);
            if (!$existePosto->fetchColumn()) {
                $erros[] = 'Posto não encontrado.';
            }
        }
    }

    if ($erros) {
        return ['ok' => false, 'erros' => $erros, 'valores' => $dados];
    }

    return [
        'ok'      => true,
        'erros'   => [],
        'valores' => [
            'veiculo_id'        => $veiculoId,
            'data'              => $dataRegistro->format('Y-m-d'),
            'km_atual'          => $kmAtual,
            'tipo_registro'     => $tipoRegistro,
            'combustivel'       => $tipoRegistro === 'Abastecimento' ? $combustivel : null,
            'posto_id'          => $tipoRegistro === 'Abastecimento' ? $postoId : null,
            'litros'            => $tipoRegistro === 'Abastecimento' ? $litros : null,
            'tanque_cheio'      => $tipoRegistro === 'Abastecimento' ? $tanqueCheio : true,
            'categoria_despesa' => $tipoRegistro === 'Despesa' ? $categoriaDespesa : null,
            'valor_pago'        => $valorPago,
            'descricao'         => $descricao !== '' ? $descricao : null,
        ],
    ];
}

/**
 * Insere um registro já validado (ver validarRegistro). $clientUuid, quando
 * informado, torna a inserção idempotente — reenvios da fila offline com o
 * mesmo uuid não duplicam a linha (ver UNIQUE KEY uq_registros_client_uuid).
 * Retorna ['id' => int, 'novo' => bool] — 'novo' distingue uma inserção real
 * de um replay idempotente, pra quem chama (ex.: detectarAnomaliasRegistro)
 * não reprocessar o mesmo registro a cada reenvio da fila offline.
 */
function inserirRegistro(PDO $pdo, array $valores, ?string $clientUuid = null): array
{
    if ($clientUuid !== null) {
        // Escopado por veiculo_id — bate com a UNIQUE KEY composta
        // (veiculo_id, client_uuid), ver migração 0006.
        $existente = $pdo->prepare('SELECT id FROM registros WHERE client_uuid = :uuid AND veiculo_id = :veiculo_id');
        $existente->execute([':uuid' => $clientUuid, ':veiculo_id' => $valores['veiculo_id']]);
        $id = $existente->fetchColumn();
        if ($id !== false) {
            return ['id' => (int) $id, 'novo' => false];
        }
    }

    $stmt = $pdo->prepare(
        'INSERT INTO registros (veiculo_id, data, km_atual, tipo_registro, combustivel, posto_id, litros, tanque_cheio, categoria_despesa, valor_pago, descricao, client_uuid)
         VALUES (:veiculo_id, :data, :km_atual, :tipo_registro, :combustivel, :posto_id, :litros, :tanque_cheio, :categoria_despesa, :valor_pago, :descricao, :client_uuid)'
    );
    $stmt->execute([
        ':veiculo_id'        => $valores['veiculo_id'],
        ':data'              => $valores['data'],
        ':km_atual'          => $valores['km_atual'],
        ':tipo_registro'     => $valores['tipo_registro'],
        ':combustivel'       => $valores['combustivel'],
        // Ausente (chamadores antigos/testes que montam o array na mão) = sem posto.
        ':posto_id'          => $valores['posto_id'] ?? null,
        ':litros'            => $valores['litros'],
        // Ausente (chamadores antigos/testes que montam o array na mão) =
        // assume cheio, preservando o comportamento anterior à migração 0002.
        ':tanque_cheio'      => ($valores['tanque_cheio'] ?? true) ? 1 : 0,
        ':categoria_despesa' => $valores['categoria_despesa'],
        ':valor_pago'        => $valores['valor_pago'],
        ':descricao'         => $valores['descricao'],
        ':client_uuid'       => $clientUuid,
    ]);

    return ['id' => (int) $pdo->lastInsertId(), 'novo' => true];
}

const LIMIAR_QUEDA_CONSUMO = 0.20; // 20% pior que a média histórica do veículo
const LIMIAR_ALTA_PRECO    = 0.15; // 15% acima do preço/L médio histórico do veículo

/**
 * Insere um alerta pro usuário. Uso interno de detectarAnomaliasRegistro().
 */
function inserirAlerta(PDO $pdo, int $usuarioId, int $veiculoId, ?int $registroId, string $tipo, string $severidade, string $titulo, string $mensagem): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO alertas (usuario_id, veiculo_id, tipo, severidade, titulo, mensagem, registro_id)
         VALUES (:usuario_id, :veiculo_id, :tipo, :severidade, :titulo, :mensagem, :registro_id)'
    );
    $stmt->execute([
        ':usuario_id'  => $usuarioId,
        ':veiculo_id'  => $veiculoId,
        ':tipo'        => $tipo,
        ':severidade'  => $severidade,
        ':titulo'      => $titulo,
        ':mensagem'    => $mensagem,
        ':registro_id' => $registroId,
    ]);
}

/**
 * Detecta anomalias no registro recém-inserido (odômetro fora de ordem,
 * consumo em queda, preço acima do normal) e grava um alerta pra cada uma
 * encontrada. Chamar logo depois de inserirRegistro(). Nunca lança exceção:
 * é uma verificação best-effort e um erro aqui não pode impedir o registro
 * em si — só loga e segue.
 */
function detectarAnomaliasRegistro(PDO $pdo, int $usuarioId, array $valores, int $registroId): void
{
    try {
        $veiculoId = (int) $valores['veiculo_id'];
        $kmAtual   = (int) $valores['km_atual'];

        // Odômetro fora de ordem: km menor ou igual ao maior já registrado
        // pro veículo (em qualquer tipo de registro) — sugere erro de
        // digitação ou lançamento fora de ordem.
        $stmt = $pdo->prepare(
            'SELECT MAX(km_atual) FROM registros WHERE veiculo_id = :veiculo_id AND id != :registro_id'
        );
        $stmt->execute([':veiculo_id' => $veiculoId, ':registro_id' => $registroId]);
        $kmAnteriorMax = $stmt->fetchColumn();
        if ($kmAnteriorMax !== false && $kmAnteriorMax !== null && $kmAtual <= (int) $kmAnteriorMax) {
            inserirAlerta(
                $pdo, $usuarioId, $veiculoId, $registroId, 'odometro_inconsistente', 'atencao',
                'Odômetro fora de ordem',
                "KM {$kmAtual} informado é menor ou igual ao último já registrado ({$kmAnteriorMax}). Confira o valor."
            );
        }

        if ($valores['tipo_registro'] !== 'Abastecimento' || !$valores['litros']) {
            return;
        }

        $litros    = (float) $valores['litros'];
        $valorPago = (float) $valores['valor_pago'];

        // Consumo em queda: compara o km/l do trecho recém-fechado (o mais
        // recente, por km_atual) com a média dos trechos anteriores do
        // mesmo veículo. Exige pelo menos 3 trechos no total pra ter uma
        // linha de base minimamente confiável antes de comparar.
        $trechos = array_column(calcularTrechosConsumo($pdo, $usuarioId, $veiculoId), 'consumo');
        if (count($trechos) >= 3) {
            $trechoAtual   = array_pop($trechos);
            $mediaAnterior = array_sum($trechos) / count($trechos);
            if ($mediaAnterior > 0 && $trechoAtual < $mediaAnterior * (1 - LIMIAR_QUEDA_CONSUMO)) {
                $percentual = (int) round((1 - $trechoAtual / $mediaAnterior) * 100);
                inserirAlerta(
                    $pdo, $usuarioId, $veiculoId, $registroId, 'consumo_baixo', 'atencao',
                    'Consumo abaixo do normal',
                    "Este abastecimento rendeu {$percentual}% menos que a média do veículo. Pode valer uma revisão."
                );
            }
        }

        // Preço acima do normal: compara o preço/L pago com a média dos
        // outros abastecimentos do mesmo veículo. Exige pelo menos 2
        // abastecimentos anteriores pra ter uma média minimamente estável.
        $stmt = $pdo->prepare(
            "SELECT valor_pago, litros FROM registros
             WHERE veiculo_id = :veiculo_id AND tipo_registro = 'Abastecimento' AND litros IS NOT NULL
               AND id != :registro_id"
        );
        $stmt->execute([':veiculo_id' => $veiculoId, ':registro_id' => $registroId]);
        $precos = [];
        foreach ($stmt->fetchAll() as $linha) {
            $l = (float) $linha['litros'];
            if ($l > 0) {
                $precos[] = (float) $linha['valor_pago'] / $l;
            }
        }
        if (count($precos) >= 2) {
            $precoAtual = $valorPago / $litros;
            $precoMedio = array_sum($precos) / count($precos);
            if ($precoMedio > 0 && $precoAtual > $precoMedio * (1 + LIMIAR_ALTA_PRECO)) {
                $percentual = (int) round(($precoAtual / $precoMedio - 1) * 100);
                inserirAlerta(
                    $pdo, $usuarioId, $veiculoId, $registroId, 'preco_alto', 'info',
                    'Preço acima da média',
                    "Preço pago {$percentual}% acima da média histórica desse veículo (" . formatarMoeda($precoAtual) . "/L)."
                );
            }
        }
    } catch (Throwable $e) {
        error_log('detectarAnomaliasRegistro: ' . $e->getMessage());
    }
}

/**
 * Valida e normaliza os dados de um lembrete (formulário clássico e API offline).
 */
function validarLembrete(PDO $pdo, int $usuarioId, array $dados): array
{
    $erros = [];

    $veiculoId  = filter_var($dados['veiculo_id'] ?? '', FILTER_VALIDATE_INT);
    $descricao  = trim((string) ($dados['descricao'] ?? ''));
    $tipoAlvo   = in_array($dados['tipo_alvo'] ?? '', ['KM', 'Data'], true) ? $dados['tipo_alvo'] : null;
    $kmAlvoStr  = (string) ($dados['km_alvo'] ?? '');
    $kmAlvo     = $kmAlvoStr === '' ? null : filter_var($kmAlvoStr, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $dataAlvoStr = (string) ($dados['data_alvo'] ?? '');
    $dataAlvo   = $dataAlvoStr === '' ? null : DateTime::createFromFormat('Y-m-d', $dataAlvoStr);

    if (!$veiculoId) {
        $erros[] = 'Selecione um veículo válido.';
    } elseif (!usuarioTemAcessoVeiculo($pdo, $usuarioId, $veiculoId)) {
        $erros[] = 'Veículo não encontrado.';
    }
    if ($descricao === '' || mb_strlen($descricao) > 150) {
        $erros[] = 'Descrição inválida (máx. 150 caracteres).';
    }
    if (!$tipoAlvo) {
        $erros[] = 'Selecione se o lembrete é por km ou por data.';
    }
    if ($tipoAlvo === 'KM' && !$kmAlvo) {
        $erros[] = 'Informe o km alvo do lembrete.';
    }
    if ($tipoAlvo === 'Data' && (!$dataAlvo || $dataAlvo->format('Y-m-d') !== $dataAlvoStr)) {
        $erros[] = 'Informe uma data alvo válida.';
    }

    if ($erros) {
        return ['ok' => false, 'erros' => $erros, 'valores' => $dados];
    }

    return [
        'ok'      => true,
        'erros'   => [],
        'valores' => [
            'veiculo_id' => $veiculoId,
            'descricao'  => $descricao,
            'tipo_alvo'  => $tipoAlvo,
            'km_alvo'    => $tipoAlvo === 'KM' ? $kmAlvo : null,
            'data_alvo'  => $tipoAlvo === 'Data' ? $dataAlvo->format('Y-m-d') : null,
        ],
    ];
}

// --- Importação de histórico via CSV -----------------------------------------
// Caminho inverso da exportação CSV de relatorios.php (mesmas 9 colunas,
// mesmo delimitador ';', mesma formatação de data/número). Todas as linhas
// importadas vão pro MESMO veículo escolhido na tela (importar.php) — a
// coluna "Veiculo" do CSV é só informativa aqui, não é usada pra rotear
// automaticamente entre veículos: decisão deliberada, casar nomes de
// veículo por texto é frágil (duplicidade, apelido diferente) e um alvo
// único e explícito é mais seguro (nunca insere num veículo que o usuário
// não escolheu na hora).

const CSV_IMPORTACAO_CABECALHO = ['Data', 'Veiculo', 'Tipo', 'Combustivel/Categoria', 'Litros', 'Km', 'TanqueCheio', 'Valor (R$)', 'Descricao'];
const CSV_IMPORTACAO_MAX_LINHAS = 2000;

/**
 * Quebra o texto CSV em linhas de colunas (delimitador ';', mesmo da
 * exportação), removendo BOM/cabeçalho. Não valida conteúdo — só a forma.
 *
 * @return array{ok: bool, erro?: string, linhas?: array<int, array<int, string>>}
 */
function analisarCsvImportacao(string $conteudo): array
{
    $conteudo = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo) ?? $conteudo; // remove BOM, se vier
    $conteudo = str_replace("\r\n", "\n", $conteudo);
    $linhasBrutas = array_values(array_filter(explode("\n", $conteudo), static fn(string $l): bool => trim($l) !== ''));

    if (!$linhasBrutas) {
        return ['ok' => false, 'erro' => 'Arquivo vazio.'];
    }
    if (count($linhasBrutas) - 1 > CSV_IMPORTACAO_MAX_LINHAS) {
        return ['ok' => false, 'erro' => 'Arquivo com mais de ' . CSV_IMPORTACAO_MAX_LINHAS . ' linhas de dados — divida em arquivos menores.'];
    }

    $linhas = array_map(static fn(string $l): array => str_getcsv($l, ';'), $linhasBrutas);

    $cabecalho = array_map('trim', $linhas[0]);
    if ($cabecalho !== CSV_IMPORTACAO_CABECALHO) {
        return ['ok' => false, 'erro' => 'Cabeçalho do CSV não bate com o esperado (exporte de novo em Relatórios pra garantir o formato certo).'];
    }

    return ['ok' => true, 'linhas' => array_slice($linhas, 1)];
}

/**
 * Valida (e, se pedido, converte pros valores prontos de inserirRegistro())
 * uma linha de dados do CSV de importação. Reaproveita validarRegistro()
 * pra whitelist/limites — mesma regra de negócio do formulário/API, sem
 * duplicar validação.
 *
 * @param array<int, string> $colunas
 * @return array{ok: bool, erro?: string, valores?: array}
 */
function validarLinhaCsvImportacao(PDO $pdo, int $usuarioId, int $veiculoId, array $colunas): array
{
    if (count($colunas) !== count(CSV_IMPORTACAO_CABECALHO)) {
        return ['ok' => false, 'erro' => 'Número de colunas inválido (esperado ' . count(CSV_IMPORTACAO_CABECALHO) . ').'];
    }

    [$dataBr, , $tipo, $combustivelOuCategoria, $litrosBr, $kmBr, $tanqueCheioTexto, $valorBr, $descricao] = $colunas;

    $data = DateTime::createFromFormat('d/m/Y', trim($dataBr));
    if (!$data) {
        return ['ok' => false, 'erro' => 'Data inválida (esperado dd/mm/aaaa).'];
    }

    $paraFloat = static function (string $valor): ?float {
        $valor = trim($valor);
        if ($valor === '') {
            return null;
        }
        $normalizado = str_replace(['.', ','], ['', '.'], $valor);
        return is_numeric($normalizado) ? (float) $normalizado : null;
    };

    $tipoNormalizado = trim($tipo);
    $tanqueCheioTexto = mb_strtolower(trim($tanqueCheioTexto));

    $dados = [
        'veiculo_id'        => (string) $veiculoId,
        'data'              => $data->format('Y-m-d'),
        'km_atual'          => trim($kmBr),
        'tipo_registro'     => $tipoNormalizado,
        'combustivel'       => $tipoNormalizado === 'Abastecimento' ? trim($combustivelOuCategoria) : '',
        'litros'            => $tipoNormalizado === 'Abastecimento' ? (string) ($paraFloat($litrosBr) ?? '') : '',
        'tanque_cheio'      => in_array($tanqueCheioTexto, ['parcial', '0', 'nao', 'não'], true) ? '0' : '1',
        'categoria_despesa' => $tipoNormalizado === 'Despesa' ? trim($combustivelOuCategoria) : '',
        'valor_pago'        => (string) ($paraFloat($valorBr) ?? ''),
        'descricao'         => trim($descricao),
    ];

    $resultado = validarRegistro($pdo, $usuarioId, $dados);
    if (!$resultado['ok']) {
        return ['ok' => false, 'erro' => implode(' ', $resultado['erros'])];
    }

    return ['ok' => true, 'valores' => $resultado['valores']];
}

// --- Foto de comprovante -----------------------------------------------------
// Anexo opcional (nota fiscal/recibo) num registro, guardado como BLOB no
// MySQL — ver db/migrations/0009_registro_fotos.sql pro porquê de não ser
// arquivo em disco. Precisa funcionar offline: o cliente compacta a imagem
// (assets/js/adicionar.js) e manda como data URL num campo de formulário
// comum (foto_base64) — não é upload de arquivo de verdade (file_uploads
// continua Off, ver docker/php/php.ini), então passa pela MESMA fila
// offline (IndexedDB) e pelo MESMO endpoint JSON (api/registro.php) que já
// existem pros outros campos do registro, sem precisar de um passo de
// upload à parte que pudesse falhar sozinho.

const FOTO_REGISTRO_MAX_BYTES = 900000; // ~900KB decodificado — folga sobre o alvo de compressão do cliente (~300KB)
const FOTO_REGISTRO_MIME_PERMITIDOS = ['image/jpeg', 'image/png', 'image/webp'];

/**
 * Decodifica, valida (tamanho + mime real via finfo, nunca confiando no que
 * o cliente alega) e grava a foto de um registro — substitui a anterior, se
 * já existir. Sempre escopado ao usuário informado (dono ou colaborador do
 * veículo do registro, ver condicaoAcessoVeiculo) — nunca aceita anexar
 * foto num registro que esse usuário não pode ver/editar.
 *
 * Aceita tanto uma data URL completa ("data:image/jpeg;base64,...") quanto
 * só o base64 cru, pra funcionar igual vindo do formulário quanto da fila
 * offline (que guarda e reenvia o mesmo valor do campo do formulário).
 */
function salvarFotoRegistro(PDO $pdo, int $usuarioId, int $registroId, string $dataUrlOuBase64): array
{
    $base64 = $dataUrlOuBase64;
    if (preg_match('#^data:[a-zA-Z0-9/+.-]+;base64,(.+)$#', $dataUrlOuBase64, $m)) {
        $base64 = $m[1];
    }

    $binario = base64_decode($base64, true);
    if ($binario === false || $binario === '') {
        return ['ok' => false, 'erro' => 'Foto inválida.'];
    }
    if (strlen($binario) > FOTO_REGISTRO_MAX_BYTES) {
        return ['ok' => false, 'erro' => 'Foto muito grande (máx. ~900KB depois de compactada).'];
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($binario);
    if (!in_array($mime, FOTO_REGISTRO_MIME_PERMITIDOS, true)) {
        return ['ok' => false, 'erro' => 'Formato de imagem não suportado (use JPEG, PNG ou WEBP).'];
    }

    $existe = $pdo->prepare(
        'SELECT 1 FROM registros r INNER JOIN veiculos v ON v.id = r.veiculo_id
         WHERE r.id = :registro_id AND ' . condicaoAcessoVeiculo('v')
    );
    $existe->bindValue(':registro_id', $registroId, PDO::PARAM_INT);
    bindAcessoVeiculo($existe, $usuarioId);
    $existe->execute();
    if (!$existe->fetchColumn()) {
        return ['ok' => false, 'erro' => 'Registro não encontrado.'];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO registro_fotos (registro_id, mime_type, tamanho_bytes, dados)
         VALUES (:registro_id, :mime_type, :tamanho_bytes, :dados)
         ON DUPLICATE KEY UPDATE mime_type = VALUES(mime_type), tamanho_bytes = VALUES(tamanho_bytes), dados = VALUES(dados)'
    );
    $stmt->bindValue(':registro_id', $registroId, PDO::PARAM_INT);
    $stmt->bindValue(':mime_type', $mime);
    $stmt->bindValue(':tamanho_bytes', strlen($binario), PDO::PARAM_INT);
    $stmt->bindValue(':dados', $binario, PDO::PARAM_LOB);
    $stmt->execute();

    return ['ok' => true];
}

/** Remove a foto de um registro, escopado ao dono/colaborador do veículo. */
function removerFotoRegistro(PDO $pdo, int $usuarioId, int $registroId): void
{
    $stmt = $pdo->prepare(
        'DELETE rf FROM registro_fotos rf
         INNER JOIN registros r ON r.id = rf.registro_id
         INNER JOIN veiculos v ON v.id = r.veiculo_id
         WHERE rf.registro_id = :registro_id AND ' . condicaoAcessoVeiculo('v')
    );
    $stmt->bindValue(':registro_id', $registroId, PDO::PARAM_INT);
    bindAcessoVeiculo($stmt, $usuarioId);
    $stmt->execute();
}

/**
 * Só checa se o registro tem foto (sem carregar o BLOB) — usada nas telas de
 * listagem/edição pra decidir se mostra o ícone/prévia, sem o custo de
 * carregar a imagem inteira na memória do PHP à toa.
 */
function temFotoRegistro(PDO $pdo, int $usuarioId, int $registroId): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM registro_fotos rf
         INNER JOIN registros r ON r.id = rf.registro_id
         INNER JOIN veiculos v ON v.id = r.veiculo_id
         WHERE rf.registro_id = :registro_id AND ' . condicaoAcessoVeiculo('v')
    );
    $stmt->bindValue(':registro_id', $registroId, PDO::PARAM_INT);
    bindAcessoVeiculo($stmt, $usuarioId);
    $stmt->execute();

    return (bool) $stmt->fetchColumn();
}

/**
 * Foto de um registro (mime + bytes), escopado ao dono/colaborador do
 * veículo — usada por foto.php pra servir a imagem sem vazar a de outro
 * usuário (IDOR).
 */
function buscarFotoRegistro(PDO $pdo, int $usuarioId, int $registroId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT rf.mime_type, rf.dados FROM registro_fotos rf
         INNER JOIN registros r ON r.id = rf.registro_id
         INNER JOIN veiculos v ON v.id = r.veiculo_id
         WHERE rf.registro_id = :registro_id AND ' . condicaoAcessoVeiculo('v')
    );
    $stmt->bindValue(':registro_id', $registroId, PDO::PARAM_INT);
    bindAcessoVeiculo($stmt, $usuarioId);
    $stmt->execute();
    $linha = $stmt->fetch();

    return $linha === false ? null : $linha;
}

// --- Passaporte do veículo -------------------------------------------------
// Link público (sem login), read-only, com o histórico completo de um
// veículo — pra o dono provar procedência na hora de vender (ver
// db/migrations/0007_veiculo_passaportes.sql). Só o hash SHA-256 do token
// fica no banco (mesmo padrão de convites/redefinição de senha); o token
// puro só existe uma vez, no momento em que é gerado, pra ser copiado/
// compartilhado pelo dono — nunca fica recuperável depois.

/**
 * Gera (ou substitui, se já existir) o link público do veículo. Sempre
 * escopado ao dono do veículo — retorna null sem tocar em nada se o veículo
 * não existir ou não pertencer a esse usuário, prevenindo IDOR. Retorna o
 * token em texto puro (só existe aqui, uma vez — o banco guarda só o hash).
 */
function criarOuRotacionarPassaporte(PDO $pdo, int $usuarioId, int $veiculoId): ?string
{
    $existe = $pdo->prepare('SELECT 1 FROM veiculos WHERE id = :id AND usuario_id = :usuario_id');
    $existe->execute([':id' => $veiculoId, ':usuario_id' => $usuarioId]);
    if (!$existe->fetchColumn()) {
        return null;
    }

    $token     = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);

    $stmt = $pdo->prepare(
        'INSERT INTO veiculo_passaportes (veiculo_id, token_hash, criado_por)
         VALUES (:veiculo_id, :token_hash, :criado_por)
         ON DUPLICATE KEY UPDATE token_hash = VALUES(token_hash), criado_por = VALUES(criado_por)'
    );
    $stmt->execute([
        ':veiculo_id' => $veiculoId,
        ':token_hash' => $tokenHash,
        ':criado_por' => $usuarioId,
    ]);

    return $token;
}

/** Revoga (apaga) o link público do veículo, escopado ao dono. */
function revogarPassaporte(PDO $pdo, int $usuarioId, int $veiculoId): bool
{
    $stmt = $pdo->prepare(
        'DELETE p FROM veiculo_passaportes p
         INNER JOIN veiculos v ON v.id = p.veiculo_id
         WHERE p.veiculo_id = :veiculo_id AND v.usuario_id = :usuario_id'
    );
    $stmt->execute([':veiculo_id' => $veiculoId, ':usuario_id' => $usuarioId]);

    return $stmt->rowCount() > 0;
}

/** Estado atual do link público do veículo (existe ou não), escopado ao dono. */
function passaporteAtivo(PDO $pdo, int $usuarioId, int $veiculoId): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1 FROM veiculo_passaportes p
         INNER JOIN veiculos v ON v.id = p.veiculo_id
         WHERE p.veiculo_id = :veiculo_id AND v.usuario_id = :usuario_id'
    );
    $stmt->execute([':veiculo_id' => $veiculoId, ':usuario_id' => $usuarioId]);

    return (bool) $stmt->fetchColumn();
}

/**
 * Resolve um token de passaporte público pro veículo/dono correspondentes,
 * ou null se o token for inválido/inexistente. Usado pela página pública
 * (sem autenticação) — a partir daqui, todo dado exibido é sempre filtrado
 * por esse veiculo_id + usuario_id (dono), nunca por dado solto, o que
 * impede o link de um veículo vazar dados de outro veículo ou de outra
 * conta.
 *
 * @return array{veiculo_id: int, usuario_id: int}|null
 */
function buscarVeiculoPorTokenPassaporte(PDO $pdo, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $tokenHash = hash('sha256', $token);

    $stmt = $pdo->prepare(
        'SELECT p.veiculo_id, v.usuario_id
         FROM veiculo_passaportes p
         INNER JOIN veiculos v ON v.id = p.veiculo_id
         WHERE p.token_hash = :token_hash'
    );
    $stmt->execute([':token_hash' => $tokenHash]);
    $linha = $stmt->fetch();

    return $linha === false ? null : ['veiculo_id' => (int) $linha['veiculo_id'], 'usuario_id' => (int) $linha['usuario_id']];
}

/** Insere um lembrete já validado (ver validarLembrete); idempotente via client_uuid. */
function inserirLembrete(PDO $pdo, array $valores, ?string $clientUuid = null): int
{
    if ($clientUuid !== null) {
        // Mesmo raciocínio de inserirRegistro(): escopado por veiculo_id,
        // não global — bate com a UNIQUE KEY composta (migração 0006).
        $existente = $pdo->prepare('SELECT id FROM lembretes WHERE client_uuid = :uuid AND veiculo_id = :veiculo_id');
        $existente->execute([':uuid' => $clientUuid, ':veiculo_id' => $valores['veiculo_id']]);
        $id = $existente->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }
    }

    $stmt = $pdo->prepare(
        'INSERT INTO lembretes (veiculo_id, descricao, tipo_alvo, km_alvo, data_alvo, client_uuid)
         VALUES (:veiculo_id, :descricao, :tipo_alvo, :km_alvo, :data_alvo, :client_uuid)'
    );
    $stmt->execute([
        ':veiculo_id' => $valores['veiculo_id'],
        ':descricao'  => $valores['descricao'],
        ':tipo_alvo'  => $valores['tipo_alvo'],
        ':km_alvo'    => $valores['km_alvo'],
        ':data_alvo'  => $valores['data_alvo'],
        ':client_uuid' => $clientUuid,
    ]);

    return (int) $pdo->lastInsertId();
}
