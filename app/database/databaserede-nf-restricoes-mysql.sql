-- Script complementar MySQL/InnoDB para o módulo de Notas Fiscais (conexão databaserede).
-- Mantém dados iniciais de status, ajustes de valor padrão, restrições de unicidade/FK
-- não suportadas pelo export do MadBuilder e índices para as consultas críticas.
-- NÃO executar automaticamente: revise com SHOW CREATE TABLE / SHOW INDEX antes de aplicar.

-- ============================================================================
-- 1. Carga inicial obrigatória das tabelas de status (IDs fixos em NfStatus)
-- ============================================================================
INSERT INTO nf_competencias_status (id, data_criacao, data_alteracao, nome, cor) VALUES
    (1, CURRENT_TIMESTAMP, NULL, 'Aberta', '#004e4c'),
    (2, CURRENT_TIMESTAMP, NULL, 'Encerrada', '#536568')
ON DUPLICATE KEY UPDATE
    nome = VALUES(nome),
    cor = VALUES(cor),
    data_alteracao = CURRENT_TIMESTAMP;

INSERT INTO nf_cooperados_status (id, data_criacao, data_alteracao, nome, cor) VALUES
    (1, CURRENT_TIMESTAMP, NULL, 'Pendente', '#6b4a06'),
    (2, CURRENT_TIMESTAMP, NULL, 'Entregue', '#1d4a72'),
    (3, CURRENT_TIMESTAMP, NULL, 'Concluído', '#004e4c'),
    (4, CURRENT_TIMESTAMP, NULL, 'Correção necessária', '#8a2822'),
    (5, CURRENT_TIMESTAMP, NULL, 'Dispensado', '#536568')
ON DUPLICATE KEY UPDATE
    nome = VALUES(nome),
    cor = VALUES(cor),
    data_alteracao = CURRENT_TIMESTAMP;

INSERT INTO nf_notas_status (id, data_criacao, data_alteracao, nome, cor) VALUES
    (1, CURRENT_TIMESTAMP, NULL, 'Pendente de validação', '#6b4a06'),
    (2, CURRENT_TIMESTAMP, NULL, 'Aprovada', '#004e4c'),
    (3, CURRENT_TIMESTAMP, NULL, 'Rejeitada', '#8a2822')
ON DUPLICATE KEY UPDATE
    nome = VALUES(nome),
    cor = VALUES(cor),
    data_alteracao = CURRENT_TIMESTAMP;

-- ============================================================================
-- 2. Alinhamento do valor padrão de cooperados.flg_obrigatorio_nf
-- ============================================================================
-- ATENÇÃO EM BASES LEGADAS:
-- Se a coluna flg_obrigatorio_nf ainda não existir na tabela cooperados com dados
-- pré-existentes, crie-a primeiro SEM default ('S') para preservar NULL nos legados:
--   ALTER TABLE cooperados ADD COLUMN flg_obrigatorio_nf CHAR(1) NULL DEFAULT NULL;
-- Somente depois ajuste o DEFAULT para novos cadastros ('S', alinhado ao CooperadosForm):
ALTER TABLE cooperados
    ALTER COLUMN flg_obrigatorio_nf SET DEFAULT 'S';

-- ============================================================================
-- 3. Unicidade composta de obrigações por competência e cooperado
-- ============================================================================
-- Consulte duplicidades antes de adicionar a restrição composta:
-- SELECT nf_competencias_id, cooperados_id, COUNT(*) AS total
-- FROM nf_cooperados
-- GROUP BY nf_competencias_id, cooperados_id
-- HAVING COUNT(*) > 1;
ALTER TABLE nf_cooperados
    ADD CONSTRAINT uq_nf_cooperados_competencia_cooperado
    UNIQUE (nf_competencias_id, cooperados_id);

-- ============================================================================
-- 4. Autorrelacionamento e unicidade de substituição de notas (1:1)
-- ============================================================================
-- Consulte referências órfãs ou múltiplas substitutas para a mesma nota antes de aplicar:
-- SELECT atual.id, atual.nf_nota_substituida_id
-- FROM nf_notas AS atual
-- LEFT JOIN nf_notas AS substituida ON substituida.id = atual.nf_nota_substituida_id
-- WHERE atual.nf_nota_substituida_id IS NOT NULL AND substituida.id IS NULL;
--
-- SELECT nf_nota_substituida_id, COUNT(*) AS total
-- FROM nf_notas
-- WHERE nf_nota_substituida_id IS NOT NULL
-- GROUP BY nf_nota_substituida_id
-- HAVING COUNT(*) > 1;
ALTER TABLE nf_notas
    ADD CONSTRAINT uq_nf_notas_nota_substituida
    UNIQUE (nf_nota_substituida_id),
    ADD CONSTRAINT fk_nf_notas_nota_substituida
    FOREIGN KEY (nf_nota_substituida_id) REFERENCES nf_notas(id);

-- ============================================================================
-- 5. Índices necessários para desempenho das consultas e listagens
-- ============================================================================
CREATE INDEX idx_nf_cooperados_competencia_status
    ON nf_cooperados (nf_competencias_id, nf_cooperados_status_id);

CREATE INDEX idx_nf_notas_cooperado_status
    ON nf_notas (nf_cooperados_id, nf_notas_status_id);

CREATE INDEX idx_nf_notas_confirmacao_portal
    ON nf_notas (data_confirmacao_portal, id);

CREATE INDEX idx_nf_historico_comp_coop_id
    ON nf_historico (nf_competencias_id, nf_cooperados_id, id);

CREATE INDEX idx_cooperados_ativo_obrigatorio_nf
    ON cooperados (ativo, flg_obrigatorio_nf);

CREATE INDEX idx_cooperados_crm
    ON cooperados (crm);

-- ============================================================================
-- 6. Remoção das FKs de system_users_id (bases já instaladas)
-- ============================================================================
-- Os usuários reais ficam na conexão "permission"; databaserede.system_users fica
-- vazia. system_users_id guarda apenas o id do usuário autenticado (TSession 'userid'),
-- e os nomes são consultados pela conexão permission. As colunas são mantidas.
-- Confirme os nomes das restrições com SHOW CREATE TABLE antes de aplicar.
ALTER TABLE nf_competencias DROP FOREIGN KEY fk_nf_competencias_2;
ALTER TABLE nf_cooperados   DROP FOREIGN KEY fk_nf_cooperados_4;
ALTER TABLE nf_historico    DROP FOREIGN KEY fk_nf_historico_4;
ALTER TABLE nf_notas        DROP FOREIGN KEY fk_nf_notas_3;
