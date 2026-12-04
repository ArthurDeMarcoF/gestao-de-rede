<?php

/**
 * Ids dos status de notas fiscais (nf_competencias_status, nf_cooperados_status
 * e nf_notas_status).
 *
 * Ficam aqui, e não nos models, porque os models são gerados pelo Builder e
 * edições manuais neles são sobrescritas. Os valores precisam coincidir com os
 * registros cadastrados nas tabelas de status.
 */
class NfStatus
{
    // Tabelas de status (usadas como chave de agrupamento)
    const TABELA_COMPETENCIA = 'nf_competencias_status';
    const TABELA_OBRIGACAO   = 'nf_cooperados_status';
    const TABELA_NOTA        = 'nf_notas_status';

    // nf_competencias_status
    const COMPETENCIA_ABERTA    = 1;
    const COMPETENCIA_ENCERRADA = 2;

    // nf_cooperados_status
    const OBRIGACAO_PENDENTE            = 1;
    const OBRIGACAO_ENTREGUE            = 2;
    const OBRIGACAO_CONCLUIDO           = 3;
    const OBRIGACAO_CORRECAO_NECESSARIA = 4;
    const OBRIGACAO_DISPENSADO          = 5;

    // nf_notas_status
    const NOTA_PENDENTE_VALIDACAO = 1;
    const NOTA_APROVADA           = 2;
    const NOTA_REJEITADA          = 3;
}
