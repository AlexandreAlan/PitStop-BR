-- Migração 0012: Comunidade de preços — Fase 2 ("confirmar preço").
--
-- Adiciona a distinção de ORIGEM do reporte de preço:
--   'abastecimento' -> derivado de um abastecimento real (o padrão da Fase 1);
--   'confirmacao'   -> preço confirmado em 1 toque, sem lançar abastecimento
--                      (feito estando no posto, pra manter o mapa fresco).
--
-- A confirmação continua passando pela mesma guarda de sanidade e pelo
-- mesmo k-anonimato/mediana da agregação — origem só rotula a fonte, pra o
-- selo de gamificação contar contribuições e pra deduplicar confirmações do
-- mesmo usuário no mesmo posto/combustível/dia (feito em código).
--
-- Este projeto ainda não tem um runner de migrações — aplique manualmente:
--   docker compose exec -T db mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" < db/migrations/0012_comunidade_confirmacao.sql
--
-- As mesmas alterações também foram refletidas em db/init.sql.

ALTER TABLE precos_comunidade
    ADD COLUMN origem ENUM('abastecimento', 'confirmacao') NOT NULL DEFAULT 'abastecimento' AFTER preco,
    ADD INDEX idx_preco_origem_usuario (usuario_id, origem, criado_em);
