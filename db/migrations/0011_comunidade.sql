-- Migração 0011: Comunidade de preços de combustível (mapa colaborativo,
-- entrega "lista primeiro" — sem tiles/geocoder externo).
--
-- Transforma o dado que já entra no sistema (abastecimento com posto +
-- valor/litros) numa utilidade coletiva: "postos mais baratos perto de
-- você". O compartilhamento é OPT-IN explícito (default DESLIGADO) e o que
-- sai pra fora é SEMPRE agregado (mediana), com k-anonimato — nunca revela
-- QUEM reportou, QUANDO por quem, nem liga um preço a um veículo/conta.
-- Mesmo padrão de privacidade já provado no benchmark anônimo de consumo
-- (calcularBenchmarkConsumo() em includes/functions.php).
--
-- Este projeto ainda não tem um runner de migrações — aplique manualmente:
--   docker compose exec -T db mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" < db/migrations/0011_comunidade.sql
--
-- As mesmas alterações também foram refletidas em db/init.sql.

-- 1) Consentimento por conta: participar (ou não) da comunidade de preços.
--    NULL/0 = fora (default). comunidade_aceite_em registra o consentimento
--    (mesmo rigor do aceite_privacidade_em), pra trilha de auditoria LGPD.
ALTER TABLE usuarios
    ADD COLUMN participa_comunidade TINYINT(1) NOT NULL DEFAULT 0 AFTER meta_mensal,
    ADD COLUMN comunidade_aceite_em DATETIME NULL AFTER participa_comunidade;

-- 2) Estabelecimento canônico: o posto físico REAL, compartilhado entre
--    contas. Resolve o problema de "o mesmo posto cadastrado por 3 pessoas
--    são 3 linhas em `postos`" — cada posto pessoal geolocalizado aponta
--    pra um estabelecimento aqui. É a única entidade cujo dado (localização
--    + preço agregado) é público.
CREATE TABLE IF NOT EXISTS estabelecimentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- nome já normalizado (minúsculo, sem acento, espaços colapsados) —
    -- usado junto da proximidade pra deduplicar o mesmo posto físico.
    nome_normalizado VARCHAR(120) NOT NULL,
    nome_exibicao VARCHAR(100) NOT NULL,
    bandeira VARCHAR(60) NULL,
    -- Coordenadas do primeiro posto que criou o estabelecimento. 6 casas
    -- decimais ~ 0,11 m de resolução, mais que suficiente.
    lat DECIMAL(9,6) NOT NULL,
    lng DECIMAL(9,6) NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- Índice por faixa de latitude: a resolução por bounding box
    -- (lat entre X±d) usa a coluna à esquerda; lng é filtrada em memória.
    INDEX idx_estabelecimentos_lat (lat),
    INDEX idx_estabelecimentos_nome (nome_normalizado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3) `postos` (pessoal) ganha geolocalização opcional e o vínculo com o
--    estabelecimento canônico. Aditivo: postos antigos ficam sem coordenada
--    e sem vínculo até o dono geolocalizar ("usar minha localização").
ALTER TABLE postos
    ADD COLUMN lat DECIMAL(9,6) NULL AFTER localizacao,
    ADD COLUMN lng DECIMAL(9,6) NULL AFTER lat,
    ADD COLUMN estabelecimento_id INT UNSIGNED NULL AFTER lng,
    ADD CONSTRAINT fk_postos_estabelecimento
        FOREIGN KEY (estabelecimento_id) REFERENCES estabelecimentos(id)
        ON DELETE SET NULL
        ON UPDATE CASCADE,
    ADD INDEX idx_postos_estabelecimento (estabelecimento_id);

-- 4) Reportes de preço agregáveis. Cada linha é derivada de um abastecimento
--    REAL de um usuário opt-in (preço = valor_pago / litros), nunca de input
--    solto. `usuario_id` fica só pro k-anonimato (contar reportantes
--    DISTINTOS) e anti-abuso — NUNCA sai no agregado. UNIQUE(registro_id)
--    garante idempotência: replay da fila offline não duplica o reporte.
CREATE TABLE IF NOT EXISTS precos_comunidade (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    estabelecimento_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    combustivel ENUM('Gasolina Comum', 'Gasolina Aditivada', 'Etanol', 'Diesel', 'GNV', 'Outro') NOT NULL,
    preco DECIMAL(6,3) NOT NULL,
    registro_id INT UNSIGNED NULL,
    reportado_em DATE NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_preco_estabelecimento
        FOREIGN KEY (estabelecimento_id) REFERENCES estabelecimentos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_preco_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    -- Se o abastecimento de origem for apagado/editado, o reporte some junto
    -- (higiene do dado agregado). NULL para reportes sem registro vinculado.
    CONSTRAINT fk_preco_registro
        FOREIGN KEY (registro_id) REFERENCES registros(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    UNIQUE KEY uq_preco_registro (registro_id),
    INDEX idx_preco_estab_comb (estabelecimento_id, combustivel, reportado_em),
    CONSTRAINT chk_preco_positivo CHECK (preco > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
