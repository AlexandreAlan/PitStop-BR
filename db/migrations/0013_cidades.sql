-- Migração 0013: Comunidade de preços — Fase 3 (páginas públicas por cidade).
--
-- Catálogo curado de cidades (centro + raio), no mesmo espírito de
-- modelos_veiculos: um seed estático que cresce por INSERT direto, sem
-- depender de geocoder externo. Cada cidade vira uma página pública
-- (precos_publico.php?cidade=<slug>), sem login, com os preços agregados
-- daquela região — o motor de aquisição por busca ("gasolina barata em X").
-- A página roda a MESMA agregação anônima com k-anonimato da Fase 1, então
-- não expõe nenhum dado individual — só a mediana pública por posto.
--
-- Este projeto ainda não tem um runner de migrações — aplique manualmente:
--   docker compose exec -T db mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" < db/migrations/0013_cidades.sql
--
-- As mesmas alterações também foram refletidas em db/init.sql.
--
-- IMPORTANTE: o seed abaixo tem nomes com acento — o SET NAMES garante a
-- interpretação como UTF-8 na carga mesmo se o cliente mysql estiver em
-- latin1 (senão "São Paulo" vira "SÃ£o Paulo").
SET NAMES utf8mb4;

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
