-- Este arquivo roda uma vez só, quando o volume do MySQL é criado do zero
-- (docker-entrypoint-initdb.d) — não é reaplicado num banco que já existe.
-- `role`/`email_verificado_em` (usuarios), `client_uuid` (registros/lembretes)
-- e a tabela `verificacoes_email`/`cadastro_rate_limit` foram reconciliados
-- aqui nesta versão: já estavam em uso pelo código e aplicados em produção
-- por fora deste arquivo (drift histórico), mas faltavam aqui — uma
-- instalação nova a partir deste arquivo não subia o cadastro/login
-- corretamente até essa correção.

-- Garante que os dados de seed com acento (ex.: nomes de cidade em `cidades`)
-- sejam interpretados como UTF-8 na carga, independentemente do charset
-- padrão do cliente mysql (que em alguns ambientes é latin1 e duplo-codifica).
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    email VARCHAR(190) NOT NULL,
    senha_hash VARCHAR(255) NOT NULL,
    role ENUM('user', 'admin') NOT NULL DEFAULT 'user',
    tentativas_falhas TINYINT UNSIGNED NOT NULL DEFAULT 0,
    bloqueado_ate DATETIME NULL,
    aceite_privacidade_em DATETIME NULL,
    -- NULL até o cadastro público (com verificação por código de 6 dígitos)
    -- confirmar o e-mail; contas criadas por convite já entram confirmadas.
    email_verificado_em DATETIME NULL,
    meta_mensal DECIMAL(10,2) NULL,
    -- Comunidade de preços (ver db/migrations/0011_comunidade.sql): opt-in
    -- explícito (default 0 = fora) e a data do consentimento, pra trilha LGPD.
    participa_comunidade TINYINT(1) NOT NULL DEFAULT 0,
    comunidade_aceite_em DATETIME NULL,
    -- Sessões com $_SESSION['sessao_emitida_em'] anterior a este timestamp
    -- são derrubadas no próximo request (ver bootstrap.php) — setado em
    -- redefinirSenhaComToken() pra fechar sessões antigas (ex.: aparelho
    -- roubado) quando o dono troca a senha. NULL = nunca trocou a senha
    -- desde que esse controle existe, nenhuma sessão é invalidada por isso.
    sessao_valida_apos TIMESTAMP NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_usuarios_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS modelos_veiculos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo VARCHAR(50) NOT NULL,
    marca VARCHAR(60) NOT NULL,
    modelo VARCHAR(80) NOT NULL,
    ano_inicio SMALLINT UNSIGNED NOT NULL,
    ano_fim SMALLINT UNSIGNED NULL,
    tanque_litros DECIMAL(5,2) NULL,
    peso_kg SMALLINT UNSIGNED NULL,
    consumo_cidade_kml DECIMAL(4,1) NULL,
    consumo_estrada_kml DECIMAL(4,1) NULL,
    INDEX idx_modelos_busca (marca, modelo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS veiculos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    nome VARCHAR(100) NOT NULL,
    tipo VARCHAR(50) NOT NULL,
    cor VARCHAR(30) NULL,
    placa VARCHAR(8) NULL,
    modelo_veiculo_id INT UNSIGNED NULL,
    tanque_litros DECIMAL(5,2) NULL,
    peso_kg SMALLINT UNSIGNED NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_veiculos_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_veiculos_modelo
        FOREIGN KEY (modelo_veiculo_id) REFERENCES modelos_veiculos(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    INDEX idx_veiculos_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS convites (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    criado_por INT UNSIGNED NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expira_em DATETIME NOT NULL,
    usado_em DATETIME NULL,
    CONSTRAINT fk_convites_criado_por
        FOREIGN KEY (criado_por) REFERENCES usuarios(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    UNIQUE KEY uq_convites_token_hash (token_hash),
    INDEX idx_convites_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS redefinicoes_senha (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expira_em DATETIME NOT NULL,
    usado_em DATETIME NULL,
    CONSTRAINT fk_redefinicoes_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    UNIQUE KEY uq_redefinicoes_token_hash (token_hash),
    INDEX idx_redefinicoes_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS redefinicao_rate_limit (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip_hash CHAR(64) NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_redefinicao_rate_limit_ip (ip_hash, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- O bloqueio em usuarios.tentativas_falhas protege só UMA conta por vez;
-- sem isso, um IP conseguiria tentar senhas contra centenas de contas
-- diferentes sem nunca ser freado (credential stuffing).
CREATE TABLE IF NOT EXISTS login_rate_limit (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip_hash CHAR(64) NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_rate_limit_ip (ip_hash, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cadastro_rate_limit (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip_hash CHAR(64) NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cadastro_rate_limit_ip (ip_hash, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Limita quantos convites uma conta pode enviar por hora — mesmo objetivo
-- de login_rate_limit/cadastro_rate_limit (evitar abuso em volume), mas
-- por usuario_id em vez de IP, já que o endpoint exige login.
CREATE TABLE IF NOT EXISTS convite_rate_limit (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_convite_rate_limit_usuario (usuario_id, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Código de 6 dígitos (só o hash é guardado) pra confirmar e-mail no
-- cadastro público — prova de titularidade exigida pela LGPD antes de
-- considerar a conta ativa (ver usuarios.email_verificado_em).
CREATE TABLE IF NOT EXISTS verificacoes_email (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    -- password_hash() (bcrypt), mesmo padrão de usuarios.senha_hash — daí
    -- o VARCHAR(255) em vez de um hash de tamanho fixo.
    codigo_hash VARCHAR(255) NOT NULL,
    tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expira_em DATETIME NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_verificacoes_email_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    INDEX idx_verificacoes_email_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Estabelecimento canônico: o posto físico REAL, compartilhado entre contas
-- (resolve "o mesmo posto cadastrado por 3 pessoas = 3 linhas em `postos`").
-- Cada posto pessoal geolocalizado aponta pra um estabelecimento daqui — é a
-- única entidade cujo dado (localização + preço agregado) vira público na
-- comunidade de preços. Ver db/migrations/0011_comunidade.sql.
CREATE TABLE IF NOT EXISTS estabelecimentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome_normalizado VARCHAR(120) NOT NULL,
    nome_exibicao VARCHAR(100) NOT NULL,
    bandeira VARCHAR(60) NULL,
    lat DECIMAL(9,6) NOT NULL,
    lng DECIMAL(9,6) NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_estabelecimentos_lat (lat),
    INDEX idx_estabelecimentos_nome (nome_normalizado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Postos de combustível: lista pessoal (por conta) de "onde eu costumo
-- abastecer", com localização opcional e marcação de favorito. Não é
-- compartilhado entre contas que dividem um veículo (ver
-- veiculo_compartilhamentos) — cada colaborador mantém a própria lista,
-- mesmo registrando no mesmo veículo. Ver db/migrations/0010_postos.sql.
-- lat/lng/estabelecimento_id (0011) são opcionais: preenchidos quando o dono
-- geolocaliza o posto ("usar minha localização"), ligando-o ao canônico.
CREATE TABLE IF NOT EXISTS postos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    nome VARCHAR(100) NOT NULL,
    localizacao VARCHAR(255) NULL,
    lat DECIMAL(9,6) NULL,
    lng DECIMAL(9,6) NULL,
    estabelecimento_id INT UNSIGNED NULL,
    favorito TINYINT(1) NOT NULL DEFAULT 0,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_postos_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_postos_estabelecimento
        FOREIGN KEY (estabelecimento_id) REFERENCES estabelecimentos(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    INDEX idx_postos_usuario (usuario_id),
    INDEX idx_postos_estabelecimento (estabelecimento_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registros (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    veiculo_id INT UNSIGNED NOT NULL,
    data DATE NOT NULL,
    km_atual INT UNSIGNED NOT NULL,
    tipo_registro ENUM('Abastecimento', 'Manutencao', 'Despesa') NOT NULL,
    combustivel ENUM('Gasolina Comum', 'Gasolina Aditivada', 'Etanol', 'Diesel', 'GNV', 'Outro') NULL,
    -- Posto onde o abastecimento foi feito (opcional) — ver
    -- db/migrations/0010_postos.sql. NULL em qualquer tipo de registro que
    -- não seja Abastecimento, ou quando o posto não foi informado.
    posto_id INT UNSIGNED NULL,
    litros DECIMAL(6,2) NULL,
    -- Só relevante p/ Abastecimento: encheu o tanque (1) ou foi complemento
    -- parcial (0). Ver db/migrations/0002_tanque_cheio.sql.
    tanque_cheio TINYINT(1) NOT NULL DEFAULT 1,
    categoria_despesa ENUM('Seguro', 'IPVA', 'Estacionamento', 'Pedagio', 'Multa', 'Lavagem', 'Outro') NULL,
    valor_pago DECIMAL(10,2) NOT NULL,
    descricao VARCHAR(255) NULL,
    -- UUID gerado no cliente pela fila offline (IndexedDB): reenviar o
    -- mesmo registro depois de reconectar não duplica a linha (ver
    -- inserirRegistro() em functions.php). NULL nos registros feitos
    -- direto pelo formulário (sempre online, sem necessidade de dedupe).
    client_uuid CHAR(36) NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_registros_veiculo
        FOREIGN KEY (veiculo_id) REFERENCES veiculos(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_registros_posto
        FOREIGN KEY (posto_id) REFERENCES postos(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    -- Composta com veiculo_id (não só client_uuid sozinho): um client_uuid
    -- só precisa ser único DENTRO do mesmo veículo — é o que garante que um
    -- reenvio da fila offline não duplica a linha (ver inserirRegistro()
    -- em functions.php). Não precisa ser único entre veículos diferentes.
    UNIQUE KEY uq_registros_client_uuid (veiculo_id, client_uuid),
    INDEX idx_registros_veiculo_km (veiculo_id, km_atual),
    INDEX idx_registros_tipo (tipo_registro),
    INDEX idx_registros_posto (posto_id),
    CONSTRAINT chk_litros_abastecimento
        CHECK (tipo_registro <> 'Abastecimento' OR litros IS NOT NULL),
    CONSTRAINT chk_combustivel_abastecimento
        CHECK (tipo_registro <> 'Abastecimento' OR combustivel IS NOT NULL),
    CONSTRAINT chk_categoria_despesa
        CHECK (tipo_registro <> 'Despesa' OR categoria_despesa IS NOT NULL),
    CONSTRAINT chk_valores_positivos
        CHECK (valor_pago >= 0 AND (litros IS NULL OR litros > 0) AND km_atual >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lembretes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    veiculo_id INT UNSIGNED NOT NULL,
    descricao VARCHAR(150) NOT NULL,
    tipo_alvo ENUM('KM', 'Data') NOT NULL,
    km_alvo INT UNSIGNED NULL,
    data_alvo DATE NULL,
    concluido_em TIMESTAMP NULL,
    -- Marca quando o push de "vencido/próximo" já foi mandado pra esse lembrete,
    -- pra rotina de envio (cron/enviar_lembretes_push.php) não notificar de novo
    -- a cada execução. NULL = ainda não notificado.
    push_notificado_em TIMESTAMP NULL,
    -- Mesma idempotência de registros.client_uuid, pra lembretes criados
    -- offline (ver inserirLembrete() em functions.php).
    client_uuid CHAR(36) NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_lembretes_veiculo
        FOREIGN KEY (veiculo_id) REFERENCES veiculos(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    -- Mesmo raciocínio de uq_registros_client_uuid — composta com veiculo_id.
    UNIQUE KEY uq_lembretes_client_uuid (veiculo_id, client_uuid),
    INDEX idx_lembretes_veiculo (veiculo_id),
    CONSTRAINT chk_lembrete_alvo
        CHECK (
            (tipo_alvo = 'KM' AND km_alvo IS NOT NULL AND data_alvo IS NULL) OR
            (tipo_alvo = 'Data' AND data_alvo IS NOT NULL AND km_alvo IS NULL)
        )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Alertas inteligentes: anomalias detectadas automaticamente a partir do
-- histórico de registros (queda de consumo, preço acima do normal, odômetro
-- inconsistente). Ver db/migrations/0001_alertas.sql.
CREATE TABLE IF NOT EXISTS alertas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    veiculo_id INT UNSIGNED NOT NULL,
    tipo ENUM('consumo_baixo', 'preco_alto', 'odometro_inconsistente') NOT NULL,
    severidade ENUM('info', 'atencao', 'critico') NOT NULL,
    titulo VARCHAR(150) NOT NULL,
    mensagem VARCHAR(255) NOT NULL,
    registro_id INT UNSIGNED NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    lido_em TIMESTAMP NULL,
    push_notificado_em TIMESTAMP NULL,
    CONSTRAINT fk_alertas_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_alertas_veiculo
        FOREIGN KEY (veiculo_id) REFERENCES veiculos(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_alertas_registro
        FOREIGN KEY (registro_id) REFERENCES registros(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    INDEX idx_alertas_usuario_nao_lidos (usuario_id, lido_em),
    INDEX idx_alertas_push_pendente (push_notificado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Inscrições de Web Push (uma por navegador/aparelho instalado) — permite
-- notificar o usuário sobre lembretes vencendo mesmo com o app fechado.
-- endpoint pode passar de 500 bytes com utf8mb4 (estoura o limite de índice
-- do InnoDB), então a deduplicação é pelo hash, não pelo valor cru.
CREATE TABLE IF NOT EXISTS push_inscricoes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    endpoint VARCHAR(500) NOT NULL,
    endpoint_hash CHAR(64) NOT NULL,
    p256dh VARCHAR(255) NOT NULL,
    auth VARCHAR(255) NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_push_inscricoes_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    UNIQUE KEY uq_push_inscricoes_endpoint_hash (endpoint_hash),
    INDEX idx_push_inscricoes_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Compartilhamento de veículo entre contas (ex.: casal dividindo o mesmo
-- carro) — ver db/migrations/0008_veiculo_compartilhamento.sql.
CREATE TABLE IF NOT EXISTS veiculo_compartilhamentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    veiculo_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_veiculo_compartilhamentos_veiculo
        FOREIGN KEY (veiculo_id) REFERENCES veiculos(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_veiculo_compartilhamentos_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    UNIQUE KEY uq_veiculo_compartilhamentos (veiculo_id, usuario_id),
    INDEX idx_veiculo_compartilhamentos_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS veiculo_convites (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    veiculo_id INT UNSIGNED NOT NULL,
    email VARCHAR(190) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    criado_por INT UNSIGNED NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expira_em DATETIME NOT NULL,
    usado_em DATETIME NULL,
    CONSTRAINT fk_veiculo_convites_veiculo
        FOREIGN KEY (veiculo_id) REFERENCES veiculos(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_veiculo_convites_criado_por
        FOREIGN KEY (criado_por) REFERENCES usuarios(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    UNIQUE KEY uq_veiculo_convites_token_hash (token_hash),
    INDEX idx_veiculo_convites_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Foto de comprovante anexada a um registro — ver
-- db/migrations/0009_registro_fotos.sql (BLOB no MySQL, não em disco: o
-- container web roda read_only sem volume gravável).
CREATE TABLE IF NOT EXISTS registro_fotos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    registro_id INT UNSIGNED NOT NULL,
    mime_type VARCHAR(30) NOT NULL,
    tamanho_bytes INT UNSIGNED NOT NULL,
    dados MEDIUMBLOB NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_registro_fotos_registro
        FOREIGN KEY (registro_id) REFERENCES registros(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    UNIQUE KEY uq_registro_fotos_registro (registro_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Passaporte do veículo": link público (sem login), read-only, com o
-- histórico completo de um veículo — ver db/migrations/0007_veiculo_passaportes.sql.
CREATE TABLE IF NOT EXISTS veiculo_passaportes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    veiculo_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    criado_por INT UNSIGNED NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_veiculo_passaportes_veiculo
        FOREIGN KEY (veiculo_id) REFERENCES veiculos(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_veiculo_passaportes_criado_por
        FOREIGN KEY (criado_por) REFERENCES usuarios(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    UNIQUE KEY uq_veiculo_passaportes_veiculo (veiculo_id),
    UNIQUE KEY uq_veiculo_passaportes_token_hash (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reportes de preço da comunidade: cada linha vem de um abastecimento REAL
-- (preço = valor_pago / litros) de um usuário opt-in, nunca de input solto.
-- usuario_id existe só pro k-anonimato (contar reportantes DISTINTOS) e
-- anti-abuso — NUNCA sai no agregado. UNIQUE(registro_id) dá idempotência
-- (replay da fila offline não duplica). Ver db/migrations/0011_comunidade.sql.
CREATE TABLE IF NOT EXISTS precos_comunidade (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    estabelecimento_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    combustivel ENUM('Gasolina Comum', 'Gasolina Aditivada', 'Etanol', 'Diesel', 'GNV', 'Outro') NOT NULL,
    preco DECIMAL(6,3) NOT NULL,
    -- Origem do reporte (ver db/migrations/0012): 'abastecimento' = derivado de
    -- um abastecimento real; 'confirmacao' = preço confirmado em 1 toque.
    origem ENUM('abastecimento', 'confirmacao') NOT NULL DEFAULT 'abastecimento',
    registro_id INT UNSIGNED NULL,
    reportado_em DATE NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_preco_estabelecimento
        FOREIGN KEY (estabelecimento_id) REFERENCES estabelecimentos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_preco_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_preco_registro
        FOREIGN KEY (registro_id) REFERENCES registros(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    UNIQUE KEY uq_preco_registro (registro_id),
    INDEX idx_preco_estab_comb (estabelecimento_id, combustivel, reportado_em),
    INDEX idx_preco_origem_usuario (usuario_id, origem, criado_em),
    CONSTRAINT chk_preco_positivo CHECK (preco > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catálogo de modelos pra autopreencher tanque/peso/consumo de fábrica ao
-- cadastrar um veículo. Ponto de partida com os modelos mais comuns no
-- Brasil — cresce aos poucos por INSERT direto (não tem tela de admin
-- pra isso ainda), valores aproximados de ficha técnica do fabricante.
INSERT INTO modelos_veiculos (tipo, marca, modelo, ano_inicio, ano_fim, tanque_litros, peso_kg, consumo_cidade_kml, consumo_estrada_kml) VALUES
('Moto', 'Honda', 'CG 160 Fan/Start/Titan', 2016, 2023, 16.0, 148, 30.0, 35.0),
('Moto', 'Honda', 'CG 160', 2024, NULL, 16.0, 150, 31.0, 36.0),
('Moto', 'Honda', 'NXR 160 Bros', 2016, 2020, 14.0, 152, 28.0, 32.0),
('Moto', 'Honda', 'NXR 160 Bros', 2021, NULL, 14.0, 154, 29.0, 33.0),
('Moto', 'Honda', 'Biz 125', 2019, NULL, 5.3, 104, 42.0, 48.0),
('Moto', 'Honda', 'PCX 150', 2019, NULL, 8.0, 131, 33.0, 38.0),
('Moto', 'Yamaha', 'Factor 150', 2019, NULL, 16.0, 137, 35.0, 40.0),
('Moto', 'Yamaha', 'Fazer 250', 2019, NULL, 16.0, 157, 28.0, 32.0),
('Moto', 'Yamaha', 'XTZ 150 Crosser', 2019, NULL, 16.0, 138, 30.0, 35.0),
('Carro', 'Volkswagen', 'Gol 1.0', 2017, 2023, 55.0, 1023, 10.5, 13.5),
('Carro', 'Volkswagen', 'Polo 1.0', 2018, NULL, 52.0, 1090, 11.0, 14.5),
('Carro', 'Volkswagen', 'Saveiro 1.6', 2018, NULL, 55.0, 1210, 9.0, 12.0),
('Carro', 'Fiat', 'Mobi 1.0', 2017, NULL, 47.0, 940, 12.0, 15.5),
('Carro', 'Fiat', 'Uno 1.0', 2015, 2021, 48.0, 995, 11.5, 14.8),
('Carro', 'Fiat', 'Strada 1.4', 2018, 2020, 60.0, 1160, 10.0, 13.0),
('Carro', 'Chevrolet', 'Onix 1.0', 2020, NULL, 44.0, 1043, 12.5, 15.8),
('Carro', 'Chevrolet', 'Onix Plus 1.0', 2020, NULL, 44.0, 1060, 12.5, 15.8),
('Carro', 'Renault', 'Kwid 1.0', 2018, NULL, 39.0, 897, 13.0, 16.5),
('Carro', 'Hyundai', 'HB20 1.0', 2020, NULL, 50.0, 1040, 12.0, 15.5),
('Carro', 'Toyota', 'Corolla 2.0', 2020, NULL, 50.0, 1330, 10.0, 13.5),
('Carro', 'Honda', 'Civic 2.0', 2017, 2021, 47.0, 1340, 9.5, 13.0);

-- Catálogo curado de cidades (centro + raio) pras páginas públicas de preço
-- por cidade — ver db/migrations/0013_cidades.sql. Seed estático, sem geocoder.
CREATE TABLE IF NOT EXISTS cidades (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(80) NOT NULL,
    nome VARCHAR(80) NOT NULL,
    uf CHAR(2) NOT NULL,
    lat DECIMAL(9,6) NOT NULL,
    lng DECIMAL(9,6) NOT NULL,
    raio_km SMALLINT UNSIGNED NOT NULL DEFAULT 25,
    UNIQUE KEY uq_cidades_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO cidades (slug, nome, uf, lat, lng, raio_km) VALUES
('sao-paulo-sp', 'São Paulo', 'SP', -23.550500, -46.633300, 35),
('rio-de-janeiro-rj', 'Rio de Janeiro', 'RJ', -22.906800, -43.172900, 35),
('brasilia-df', 'Brasília', 'DF', -15.793900, -47.882800, 30),
('salvador-ba', 'Salvador', 'BA', -12.977700, -38.501600, 30),
('fortaleza-ce', 'Fortaleza', 'CE', -3.731900, -38.526700, 30),
('belo-horizonte-mg', 'Belo Horizonte', 'MG', -19.916700, -43.934500, 30),
('manaus-am', 'Manaus', 'AM', -3.119000, -60.021700, 25),
('curitiba-pr', 'Curitiba', 'PR', -25.428400, -49.273300, 30),
('recife-pe', 'Recife', 'PE', -8.047600, -34.877000, 30),
('goiania-go', 'Goiânia', 'GO', -16.686900, -49.264800, 30),
('belem-pa', 'Belém', 'PA', -1.455800, -48.490200, 25),
('porto-alegre-rs', 'Porto Alegre', 'RS', -30.034600, -51.217700, 30),
('guarulhos-sp', 'Guarulhos', 'SP', -23.454300, -46.533700, 20),
('campinas-sp', 'Campinas', 'SP', -22.909900, -47.062600, 25),
('sao-luis-ma', 'São Luís', 'MA', -2.530700, -44.306800, 25),
('maceio-al', 'Maceió', 'AL', -9.649800, -35.708900, 25),
('natal-rn', 'Natal', 'RN', -5.794500, -35.211000, 25),
('campo-grande-ms', 'Campo Grande', 'MS', -20.469700, -54.620100, 25),
('teresina-pi', 'Teresina', 'PI', -5.089200, -42.801600, 25),
('joao-pessoa-pb', 'João Pessoa', 'PB', -7.119500, -34.845000, 25),
('florianopolis-sc', 'Florianópolis', 'SC', -27.594900, -48.548200, 25),
('vitoria-es', 'Vitória', 'ES', -20.315500, -40.312800, 25),
('cuiaba-mt', 'Cuiabá', 'MT', -15.601400, -56.097900, 25),
('aracaju-se', 'Aracaju', 'SE', -10.947200, -37.073100, 25),
('porto-velho-ro', 'Porto Velho', 'RO', -8.761900, -63.903900, 25),
('uberlandia-mg', 'Uberlândia', 'MG', -18.918600, -48.277200, 25),
('ribeirao-preto-sp', 'Ribeirão Preto', 'SP', -21.177500, -47.810300, 25),
('sorocaba-sp', 'Sorocaba', 'SP', -23.501500, -47.452600, 25),
('juiz-de-fora-mg', 'Juiz de Fora', 'MG', -21.764200, -43.349600, 25),
('londrina-pr', 'Londrina', 'PR', -23.310300, -51.162800, 25);
