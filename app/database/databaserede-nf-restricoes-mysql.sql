-- Aplicação manual na conexão databaserede (MySQL).
-- O export do Builder já define UNIQUE em competencia, uuid_portal e protocolo_portal.
-- Confirme as restrições existentes antes de aplicar com SHOW CREATE TABLE.

-- Consulte duplicidades antes de adicionar a restrição composta.
-- SELECT nf_competencias_id, cooperados_id, COUNT(*) AS total
-- FROM nf_cooperados
-- GROUP BY nf_competencias_id, cooperados_id
-- HAVING COUNT(*) > 1;
ALTER TABLE nf_cooperados
    ADD CONSTRAINT uq_nf_cooperados_competencia_cooperado
    UNIQUE (nf_competencias_id, cooperados_id);

-- Consulte referências órfãs antes de adicionar a chave estrangeira.
-- SELECT atual.id, atual.nf_nota_substituida_id
-- FROM nf_notas AS atual
-- LEFT JOIN nf_notas AS substituida ON substituida.id = atual.nf_nota_substituida_id
-- WHERE atual.nf_nota_substituida_id IS NOT NULL AND substituida.id IS NULL;
ALTER TABLE nf_notas
    ADD CONSTRAINT fk_nf_notas_nota_substituida
    FOREIGN KEY (nf_nota_substituida_id) REFERENCES nf_notas(id);
