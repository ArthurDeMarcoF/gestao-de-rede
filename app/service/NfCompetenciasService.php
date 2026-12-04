<?php

/**
 * Gerenciamento das competências mensais de notas fiscais e das
 * obrigações individuais dos cooperados (nf_competencias / nf_cooperados).
 *
 * Regras gerais:
 *  - Toda operação de escrita roda em transação única. Se o chamador já
 *    possuir transação aberta em 'databaserede', o serviço participa dela e
 *    não faz commit/rollback; caso contrário, abre e fecha a própria.
 *  - O usuário responsável é sempre o usuário autenticado da sessão.
 *  - Operações concorrentes sobre a mesma competência são serializadas pelo
 *    bloqueio da linha da competência (SELECT ... FOR UPDATE) e pelas
 *    restrições únicas do banco (violações são traduzidas em mensagens).
 *  - Nenhuma obrigação é excluída e o encerramento não altera a situação
 *    das obrigações.
 *  - Os ids de status vêm de NfStatus (não dos models, que são gerados pelo
 *    Builder); externamente o serviço expõe códigos textuais
 *    (ABERTA, PENDENTE, CONCLUIDO...), usados também como chaves dos totais.
 */
class NfCompetenciasService
{
    private static $aux_database = 'databaserede';
    private const CRITERIO_COOPERADO_ELEGIVEL = "c.ativo = 'S' AND c.flg_obrigatorio_nf = 'S'";

    // Códigos de status de competência
    const COMPETENCIA_ABERTA    = 'ABERTA';
    const COMPETENCIA_ENCERRADA = 'ENCERRADA';

    // Códigos de status de obrigação
    const OBRIGACAO_PENDENTE            = 'PENDENTE';
    const OBRIGACAO_ENTREGUE            = 'ENTREGUE';
    const OBRIGACAO_CORRECAO_NECESSARIA = 'CORRECAO_NECESSARIA';
    const OBRIGACAO_CONCLUIDO           = 'CONCLUIDO';
    const OBRIGACAO_DISPENSADO          = 'DISPENSADO';

    // Código => id, por tabela de status (ids em NfStatus)
    const MAPA_STATUS = [
        NfStatus::TABELA_COMPETENCIA => [
            self::COMPETENCIA_ABERTA    => NfStatus::COMPETENCIA_ABERTA,
            self::COMPETENCIA_ENCERRADA => NfStatus::COMPETENCIA_ENCERRADA,
        ],
        NfStatus::TABELA_OBRIGACAO => [
            self::OBRIGACAO_PENDENTE            => NfStatus::OBRIGACAO_PENDENTE,
            self::OBRIGACAO_ENTREGUE            => NfStatus::OBRIGACAO_ENTREGUE,
            self::OBRIGACAO_CONCLUIDO           => NfStatus::OBRIGACAO_CONCLUIDO,
            self::OBRIGACAO_CORRECAO_NECESSARIA => NfStatus::OBRIGACAO_CORRECAO_NECESSARIA,
            self::OBRIGACAO_DISPENSADO          => NfStatus::OBRIGACAO_DISPENSADO,
        ],
    ];

    // Status considerados resolvidos
    const OBRIGACOES_RESOLVIDAS = [self::OBRIGACAO_CONCLUIDO, self::OBRIGACAO_DISPENSADO];

    // Status a partir dos quais uma obrigação pode ser dispensada
    const OBRIGACOES_DISPENSAVEIS = [self::OBRIGACAO_PENDENTE, self::OBRIGACAO_CORRECAO_NECESSARIA];

    // Origem das movimentações em nf_historico
    const ORIGEM_MANUAL     = 'MANUAL';
    const ORIGEM_AUTOMATICA = 'AUTOMATICA';

    // Ações registradas em nf_historico
    const ACAO_COMPETENCIA_ABERTA    = 'COMPETENCIA_ABERTA';
    const ACAO_COMPETENCIA_EDITADA   = 'COMPETENCIA_EDITADA';
    const ACAO_OBRIGACOES_GERADAS    = 'OBRIGACOES_GERADAS';
    const ACAO_OBRIGACAO_GERADA      = 'OBRIGACAO_GERADA';
    const ACAO_OBRIGACAO_INCLUIDA    = 'OBRIGACAO_INCLUIDA';
    const ACAO_OBRIGACAO_DISPENSADA  = 'OBRIGACAO_DISPENSADA';
    const ACAO_COMPETENCIA_ENCERRADA = 'COMPETENCIA_ENCERRADA';
    const ACAO_COMPETENCIA_REABERTA  = 'COMPETENCIA_REABERTA';

    // Autorização: grupo administrador ou ação liberada explicitamente para o
    // grupo do usuário no programa abaixo (system_program.actions/allowed_actions).
    const GRUPO_ADMIN_ID                       = 1;
    const PROGRAMA_AUTORIZACAO                 = 'NfCompetenciasList';
    const PERMISSAO_EDITAR                     = 'onAbrir';
    const PERMISSAO_ENCERRAR_COM_PENDENCIAS    = 'onEncerrarComPendencias';
    const PERMISSAO_REABRIR                    = 'onReabrir';

    const TAMANHO_MINIMO_JUSTIFICATIVA = 10;

    public function __construct($param)
    {
    }

    /* =====================================================================
     * Abertura e geração de obrigações
     * ===================================================================*/

    /**
     * Abre a competência (sempre no 1º dia do mês) e gera, na mesma transação,
     * as obrigações PENDENTE dos cooperados com ativo = 'S' e
     * flg_obrigatorio_nf = 'S'.
     *
     * @return array [competencia_id, competencia, obrigacoes_geradas]
     */
    public static function abrirCompetencia(int $prm_mes, int $prm_ano, string $prm_data_limite, ?string $prm_observacao = null): array
    {
        $aux_competencia = self::montarCompetencia($prm_mes, $prm_ano);
        $aux_data_limite = self::normalizarData($prm_data_limite, 'Data limite para entrega');

        if ($aux_data_limite < $aux_competencia)
        {
            throw new Exception('A data limite para entrega não pode ser anterior ao início da competência.');
        }

        return self::executar(function () use ($aux_competencia, $aux_data_limite, $prm_observacao) {
            $aux_usuario = self::usuarioLogado();

            if (NfCompetencias::where('competencia', '=', $aux_competencia)->first())
            {
                throw new Exception('Já existe competência aberta para ' . self::formatarReferencia($aux_competencia) . '.');
            }

            $aux_obj = new NfCompetencias;
            $aux_obj->competencia               = $aux_competencia;
            $aux_obj->data_limite               = $aux_data_limite;
            $aux_obj->observacao                = self::textoOuNulo($prm_observacao);
            $aux_obj->nf_competencias_status_id = self::statusCompetenciaId(self::COMPETENCIA_ABERTA);
            $aux_obj->system_users_id           = $aux_usuario;

            try
            {
                $aux_obj->store();
            }
            catch (Exception $e)
            {
                // A restrição UNIQUE(competencia) resolve aberturas simultâneas.
                if (self::violacaoUnica($e))
                {
                    throw new Exception('Já existe competência aberta para ' . self::formatarReferencia($aux_competencia) . '.');
                }
                throw $e;
            }

            self::registrarHistorico(
                $aux_obj->id, null, self::ACAO_COMPETENCIA_ABERTA, self::ORIGEM_MANUAL,
                'Competência ' . self::formatarReferencia($aux_competencia) . ' aberta com data limite '
                . self::formatarData($aux_data_limite) . '.'
                . (self::textoOuNulo($prm_observacao) ? ' Observação: ' . trim($prm_observacao) : '')
            );

            $aux_geradas = self::gerarObrigacoesInterno($aux_obj->id, $aux_usuario);

            return [
                'competencia_id'     => (int) $aux_obj->id,
                'competencia'        => $aux_competencia,
                'obrigacoes_geradas' => $aux_geradas,
            ];
        });
    }

    /**
     * Atualiza prazo e observação de uma competência aberta com a permissão de abertura.
     * Retorna false quando os valores informados já correspondem aos atuais.
     */
    public static function atualizarCompetencia(int $prm_competencia_id, string $prm_data_limite, ?string $prm_observacao = null): bool
    {
        return self::executar(function () use ($prm_competencia_id, $prm_data_limite, $prm_observacao) {
            self::usuarioLogado();
            if (!self::usuarioAutorizado(self::PERMISSAO_EDITAR))
            {
                throw new Exception('Usuário sem autorização para editar competências.');
            }

            $aux_competencia = self::bloquearCompetencia($prm_competencia_id);
            self::exigirCompetenciaAberta($aux_competencia);

            $aux_data_limite = self::normalizarData($prm_data_limite, 'Data limite para entrega');
            if ($aux_data_limite < $aux_competencia->competencia)
            {
                throw new Exception('A data limite para entrega não pode ser anterior ao início da competência.');
            }

            $aux_alteracoes = [];
            if ($aux_data_limite !== $aux_competencia->data_limite)
            {
                $aux_alteracoes[] = 'Data limite alterada de ' . self::formatarData($aux_competencia->data_limite)
                    . ' para ' . self::formatarData($aux_data_limite) . '.';
                $aux_competencia->data_limite = $aux_data_limite;
            }

            $aux_observacao = self::textoOuNulo($prm_observacao);
            if ($aux_observacao !== self::textoOuNulo($aux_competencia->observacao))
            {
                $aux_alteracoes[] = $aux_observacao === null ? 'Observação removida.' : 'Observação atualizada.';
                $aux_competencia->observacao = $aux_observacao;
            }

            if (!$aux_alteracoes)
            {
                return false;
            }

            $aux_competencia->store();
            self::registrarHistorico(
                $prm_competencia_id, null, self::ACAO_COMPETENCIA_EDITADA, self::ORIGEM_MANUAL,
                implode(' ', $aux_alteracoes)
            );
            return true;
        });
    }

    /**
     * Gera as obrigações faltantes de uma competência aberta para os
     * cooperados atualmente obrigados. Não altera nem exclui obrigações
     * existentes; é seguro chamar mais de uma vez.
     *
     * @return int quantidade de obrigações criadas
     */
    public static function gerarObrigacoes(int $prm_competencia_id): int
    {
        return self::executar(function () use ($prm_competencia_id) {
            return self::gerarObrigacoesInterno($prm_competencia_id, self::usuarioLogado());
        });
    }

    /**
     * Inclui manualmente um cooperado ativo em uma competência aberta.
     * Se o cooperado não estiver marcado como obrigado (flg_obrigatorio_nf
     * diferente de 'S' ou NULL), a justificativa é obrigatória.
     *
     * @return int id da obrigação criada
     */
    public static function incluirCooperado(int $prm_competencia_id, int $prm_cooperado_id, ?string $prm_justificativa = null): int
    {
        return self::executar(function () use ($prm_competencia_id, $prm_cooperado_id, $prm_justificativa) {
            $aux_usuario     = self::usuarioLogado();
            $aux_competencia = self::bloquearCompetencia($prm_competencia_id);
            self::exigirCompetenciaAberta($aux_competencia);

            $aux_cooperado = Cooperados::find($prm_cooperado_id);
            if (!$aux_cooperado)
            {
                throw new Exception('Cooperado não encontrado.');
            }
            if ($aux_cooperado->ativo !== 'S')
            {
                throw new Exception("O cooperado {$aux_cooperado->nome} não está ativo e não pode ser incluído na competência.");
            }

            $aux_justificativa = self::textoOuNulo($prm_justificativa);
            if ($aux_cooperado->flg_obrigatorio_nf !== 'S')
            {
                self::exigirJustificativa($aux_justificativa, 'O cooperado não está marcado como obrigado a emitir nota fiscal. Informe a justificativa da inclusão');
            }

            if (self::obrigacaoExiste($prm_competencia_id, $prm_cooperado_id))
            {
                throw new Exception("O cooperado {$aux_cooperado->nome} já possui obrigação nesta competência.");
            }

            $aux_obrigacao = self::criarObrigacao($prm_competencia_id, $prm_cooperado_id, $aux_usuario, $aux_justificativa);

            self::registrarHistorico(
                $prm_competencia_id, $aux_obrigacao->id, self::ACAO_OBRIGACAO_INCLUIDA, self::ORIGEM_MANUAL,
                "Cooperado {$aux_cooperado->nome} incluído manualmente na competência "
                . self::formatarReferencia($aux_competencia->competencia) . '.'
                . ($aux_justificativa ? " Justificativa: {$aux_justificativa}" : '')
            );

            return (int) $aux_obrigacao->id;
        });
    }

    /**
     * Dispensa uma obrigação individual (PENDENTE ou CORRECAO_NECESSARIA) de
     * competência aberta. A justificativa é obrigatória.
     */
    public static function dispensarObrigacao(int $prm_obrigacao_id, string $prm_justificativa): void
    {
        $aux_justificativa = self::textoOuNulo($prm_justificativa);
        self::exigirJustificativa($aux_justificativa, 'Informe a justificativa da dispensa');

        self::executar(function () use ($prm_obrigacao_id, $aux_justificativa) {
            $aux_usuario = self::usuarioLogado();

            $aux_obrigacao = NfCooperados::find($prm_obrigacao_id);
            if (!$aux_obrigacao)
            {
                throw new Exception('Obrigação não encontrada.');
            }

            // Ordem de bloqueio: competência e depois obrigação (igual ao encerramento).
            $aux_competencia = self::bloquearCompetencia($aux_obrigacao->nf_competencias_id);
            self::exigirCompetenciaAberta($aux_competencia);
            $aux_linha = self::bloquearLinha(NfCooperados::TABLENAME, $prm_obrigacao_id);
            if (!$aux_linha || (int) $aux_linha['nf_competencias_id'] !== (int) $aux_competencia->id)
            {
                throw new Exception('Obrigação não encontrada nesta competência.');
            }
            $aux_obrigacao->fromArray($aux_linha);

            $aux_status_atual = self::codigoStatusObrigacao($aux_obrigacao->nf_cooperados_status_id);
            if (!in_array($aux_status_atual, self::OBRIGACOES_DISPENSAVEIS, true))
            {
                throw new Exception("Obrigação com situação {$aux_status_atual} não pode ser dispensada.");
            }

            $aux_agora = date('Y-m-d H:i:s');
            $aux_obrigacao->nf_cooperados_status_id = self::statusObrigacaoId(self::OBRIGACAO_DISPENSADO);
            $aux_obrigacao->data_conclusao          = $aux_agora;
            $aux_obrigacao->system_users_id         = $aux_usuario;
            $aux_obrigacao->observacao              = self::anexarObservacao(
                $aux_obrigacao->observacao,
                'Dispensa em ' . date('d/m/Y H:i', strtotime($aux_agora)) . ": {$aux_justificativa}"
            );
            $aux_obrigacao->store();

            $aux_cooperado = Cooperados::find($aux_obrigacao->cooperados_id);
            self::registrarHistorico(
                $aux_competencia->id, $aux_obrigacao->id, self::ACAO_OBRIGACAO_DISPENSADA, self::ORIGEM_MANUAL,
                'Obrigação do cooperado ' . ($aux_cooperado ? $aux_cooperado->nome : "#{$aux_obrigacao->cooperados_id}")
                . " dispensada (situação anterior: {$aux_status_atual}). Justificativa: {$aux_justificativa}"
            );
        });
    }

    /* =====================================================================
     * Encerramento e reabertura
     * ===================================================================*/

    /**
     * Prévia do encerramento: situação das obrigações e se o usuário pode
     * encerrar com pendências. Deve ser exibida antes de encerrarCompetencia().
     */
    public static function previaEncerramento(int $prm_competencia_id): array
    {
        return self::executar(function () use ($prm_competencia_id) {
            $aux_competencia = NfCompetencias::find($prm_competencia_id);
            if (!$aux_competencia)
            {
                throw new Exception('Competência não encontrada.');
            }

            $aux_totais = self::calcularTotais($prm_competencia_id);

            return [
                'competencia_id'      => (int) $aux_competencia->id,
                'competencia'         => $aux_competencia->competencia,
                'aberta'              => self::codigoStatusCompetencia($aux_competencia->nf_competencias_status_id) === self::COMPETENCIA_ABERTA,
                'totais'              => $aux_totais,
                'nao_resolvidas'      => $aux_totais['nao_resolvidas'],
                'requer_autorizacao'  => $aux_totais['nao_resolvidas'] > 0,
                'usuario_autorizado'  => self::usuarioAutorizado(self::PERMISSAO_ENCERRAR_COM_PENDENCIAS),
            ];
        });
    }

    /**
     * Encerra a competência sem alterar a situação das obrigações.
     *
     * @param bool     $prm_confirmado              confirmação explícita do usuário
     * @param int|null $prm_pendencias_confirmadas  quantidade de obrigações não
     *        resolvidas que o usuário viu na prévia; obrigatória quando houver
     *        pendências e precisa coincidir com a quantidade atual
     */
    public static function encerrarCompetencia(int $prm_competencia_id, bool $prm_confirmado, ?int $prm_pendencias_confirmadas = null, ?string $prm_observacao = null): void
    {
        if (!$prm_confirmado)
        {
            throw new Exception('O encerramento da competência exige confirmação explícita.');
        }

        self::executar(function () use ($prm_competencia_id, $prm_pendencias_confirmadas, $prm_observacao) {
            $aux_usuario     = self::usuarioLogado();
            $aux_competencia = self::bloquearCompetencia($prm_competencia_id);
            self::exigirCompetenciaAberta($aux_competencia);

            $aux_totais     = self::calcularTotais($prm_competencia_id);
            $aux_pendencias = $aux_totais['nao_resolvidas'];

            if ($aux_pendencias > 0)
            {
                if (!self::usuarioAutorizado(self::PERMISSAO_ENCERRAR_COM_PENDENCIAS))
                {
                    throw new Exception("Existem {$aux_pendencias} obrigação(ões) não resolvida(s). Usuário sem autorização para encerrar a competência com pendências.");
                }
                if ($prm_pendencias_confirmadas !== $aux_pendencias)
                {
                    throw new Exception("Existem {$aux_pendencias} obrigação(ões) não resolvida(s). Revise a situação atualizada e confirme novamente o encerramento.");
                }
            }

            $aux_competencia->nf_competencias_status_id = self::statusCompetenciaId(self::COMPETENCIA_ENCERRADA);
            $aux_competencia->data_encerramento         = date('Y-m-d H:i:s');
            $aux_competencia->store();

            $aux_resumo = [];
            foreach ($aux_totais['por_status'] as $aux_codigo => $aux_qtd)
            {
                $aux_resumo[] = "{$aux_codigo}: {$aux_qtd}";
            }

            $aux_observacao = self::textoOuNulo($prm_observacao);
            self::registrarHistorico(
                $prm_competencia_id, null, self::ACAO_COMPETENCIA_ENCERRADA, self::ORIGEM_MANUAL,
                'Competência ' . self::formatarReferencia($aux_competencia->competencia) . ' encerrada'
                . ($aux_pendencias > 0 ? " com {$aux_pendencias} obrigação(ões) não resolvida(s), mediante autorização e confirmação" : '')
                . '. Situação: ' . (empty($aux_resumo) ? 'sem obrigações' : implode(', ', $aux_resumo)) . '.'
                . ($aux_observacao ? " Observação: {$aux_observacao}" : '')
            );
        });
    }

    /**
     * Reabre uma competência encerrada. Exige autorização e justificativa.
     */
    public static function reabrirCompetencia(int $prm_competencia_id, string $prm_justificativa): void
    {
        $aux_justificativa = self::textoOuNulo($prm_justificativa);
        self::exigirJustificativa($aux_justificativa, 'Informe a justificativa da reabertura');

        self::executar(function () use ($prm_competencia_id, $aux_justificativa) {
            self::usuarioLogado();

            if (!self::usuarioAutorizado(self::PERMISSAO_REABRIR))
            {
                throw new Exception('Usuário sem autorização para reabrir competências.');
            }

            $aux_competencia = self::bloquearCompetencia($prm_competencia_id);
            if (self::codigoStatusCompetencia($aux_competencia->nf_competencias_status_id) !== self::COMPETENCIA_ENCERRADA)
            {
                throw new Exception('Somente competências encerradas podem ser reabertas.');
            }

            $aux_encerrada_em = $aux_competencia->data_encerramento;

            $aux_competencia->nf_competencias_status_id = self::statusCompetenciaId(self::COMPETENCIA_ABERTA);
            $aux_competencia->data_encerramento         = null;
            $aux_competencia->store();

            self::registrarHistorico(
                $prm_competencia_id, null, self::ACAO_COMPETENCIA_REABERTA, self::ORIGEM_MANUAL,
                'Competência ' . self::formatarReferencia($aux_competencia->competencia) . ' reaberta'
                . ($aux_encerrada_em ? ' (encerrada em ' . date('d/m/Y H:i', strtotime($aux_encerrada_em)) . ')' : '')
                . ". Justificativa: {$aux_justificativa}"
            );
        });
    }

    /* =====================================================================
     * Consultas
     * ===================================================================*/

    /**
     * Lista competências (mais recentes primeiro) com status e totais.
     *
     * @param int|null    $prm_ano     filtra pelo ano de referência
     * @param string|null $prm_status  código do status (ABERTA/ENCERRADA)
     */
    public static function listarCompetencias(?int $prm_ano = null, ?string $prm_status = null): array
    {
        return self::executar(function () use ($prm_ano, $prm_status) {
            $aux_criteria = new TCriteria;
            if ($prm_ano)
            {
                $aux_criteria->add(new TFilter('competencia', '>=', sprintf('%04d-01-01', $prm_ano)));
                $aux_criteria->add(new TFilter('competencia', '<=', sprintf('%04d-12-31', $prm_ano)));
            }
            if ($prm_status)
            {
                $aux_criteria->add(new TFilter('nf_competencias_status_id', '=', self::statusCompetenciaId(self::normalizarCodigo($prm_status))));
            }
            $aux_criteria->setProperty('order', 'competencia');
            $aux_criteria->setProperty('direction', 'desc');

            $aux_competencias = NfCompetencias::getObjects($aux_criteria) ?: [];
            $aux_ids          = array_map(function ($c) { return (int) $c->id; }, $aux_competencias);
            $aux_totais       = self::calcularTotaisLote($aux_ids);

            $aux_retorno = [];
            foreach ($aux_competencias as $aux_competencia)
            {
                $aux_retorno[] = self::montarResumoCompetencia($aux_competencia, $aux_totais[(int) $aux_competencia->id]);
            }
            return $aux_retorno;
        });
    }

    /**
     * Retorna uma competência com status e totais.
     */
    public static function obterCompetencia(int $prm_competencia_id): array
    {
        return self::executar(function () use ($prm_competencia_id) {
            $aux_competencia = NfCompetencias::find($prm_competencia_id);
            if (!$aux_competencia)
            {
                throw new Exception('Competência não encontrada.');
            }
            return self::montarResumoCompetencia($aux_competencia, self::calcularTotais($prm_competencia_id));
        });
    }

    /**
     * Totais das obrigações de uma competência por status.
     *
     * @return array [total, por_status => [CODIGO => qtd], resolvidas,
     *                nao_resolvidas, percentual_resolvido]
     */
    public static function totaisPorStatus(int $prm_competencia_id): array
    {
        return self::executar(function () use ($prm_competencia_id) {
            return self::calcularTotais($prm_competencia_id);
        });
    }

    /**
     * Conta os cooperados ativos e as flags S e N separadamente.
     * Valores residuais entram apenas no total de ativos.
     *
     * @return array [obrigatorios, nao_obrigatorios, total_ativos]
     */
    public static function previaAbertura(): array
    {
        return self::executar(function () {
            $criterio = self::CRITERIO_COOPERADO_ELEGIVEL;
            $totais = TTransaction::get()->query(
                "SELECT COUNT(CASE WHEN {$criterio} THEN 1 END) AS obrigatorios,
                        COUNT(CASE WHEN c.flg_obrigatorio_nf = 'N' THEN 1 END) AS nao_obrigatorios,
                        COUNT(*) AS total_ativos
                   FROM cooperados c
                  WHERE c.ativo = 'S'"
            )->fetch(PDO::FETCH_ASSOC);

            return [
                'obrigatorios' => (int) $totais['obrigatorios'],
                'nao_obrigatorios' => (int) $totais['nao_obrigatorios'],
                'total_ativos' => (int) $totais['total_ativos'],
            ];
        });
    }

    /**
     * Indica se a competência aceita entregas: qualquer competência aberta
     * aceita, inclusive após a data limite (entrega atrasada).
     */
    public static function aceitaEntregas(int $prm_competencia_id): bool
    {
        return self::executar(function () use ($prm_competencia_id) {
            $aux_competencia = NfCompetencias::find($prm_competencia_id);
            return $aux_competencia
                && self::codigoStatusCompetencia($aux_competencia->nf_competencias_status_id) === self::COMPETENCIA_ABERTA;
        });
    }

    /**
     * Indica se o usuário da sessão possui a autorização informada
     * (PERMISSAO_ENCERRAR_COM_PENDENCIAS ou PERMISSAO_REABRIR).
     */
    public static function usuarioAutorizado(string $prm_permissao): bool
    {
        $aux_grupos = array_map('intval', (array) (TSession::getValue('usergroupids') ?: []));
        if (in_array(self::GRUPO_ADMIN_ID, $aux_grupos, true))
        {
            return true;
        }

        $aux_acoes = TSession::getValue('programs_actions') ?: [];
        return !empty($aux_acoes[self::PROGRAMA_AUTORIZACAO][$prm_permissao]);
    }

    /* =====================================================================
     * Internos
     * ===================================================================*/

    /**
     * Executa $prm_callback dentro de transação em databaserede. Se já houver
     * transação aberta nessa base, apenas participa dela (commit/rollback
     * ficam a cargo do chamador).
     */
    private static function executar(callable $prm_callback)
    {
        if (TTransaction::getDatabase() == self::$aux_database)
        {
            return $prm_callback();
        }

        TTransaction::open(self::$aux_database);
        try
        {
            $aux_retorno = $prm_callback();
            TTransaction::close();
            return $aux_retorno;
        }
        catch (Throwable $e)
        {
            TTransaction::rollback();
            throw $e;
        }
    }

    private static function gerarObrigacoesInterno(int $prm_competencia_id, int $prm_usuario): int
    {
        $aux_competencia = self::bloquearCompetencia($prm_competencia_id);
        self::exigirCompetenciaAberta($aux_competencia);

        // Somente obrigatoriedade confirmada ('S'); NULL não gera obrigação.
        $criterio = self::CRITERIO_COOPERADO_ELEGIVEL;
        $aux_stmt = TTransaction::get()->prepare(
            "SELECT c.id, c.nome
               FROM cooperados c
              WHERE {$criterio}
                AND NOT EXISTS (SELECT 1 FROM nf_cooperados n
                                 WHERE n.nf_competencias_id = ?
                                   AND n.cooperados_id = c.id)
              ORDER BY c.id"
        );
        $aux_stmt->execute([$prm_competencia_id]);
        $aux_cooperados = $aux_stmt->fetchAll(PDO::FETCH_ASSOC);

        $aux_referencia = self::formatarReferencia($aux_competencia->competencia);
        foreach ($aux_cooperados as $aux_cooperado)
        {
            $aux_obrigacao = self::criarObrigacao($prm_competencia_id, (int) $aux_cooperado['id'], $prm_usuario, null);
            self::registrarHistorico(
                $prm_competencia_id, $aux_obrigacao->id, self::ACAO_OBRIGACAO_GERADA, self::ORIGEM_AUTOMATICA,
                "Obrigação gerada para o cooperado {$aux_cooperado['nome']} na competência {$aux_referencia}."
            );
        }

        self::registrarHistorico(
            $prm_competencia_id, null, self::ACAO_OBRIGACOES_GERADAS, self::ORIGEM_AUTOMATICA,
            count($aux_cooperados) . " obrigação(ões) gerada(s) para a competência {$aux_referencia}."
        );

        return count($aux_cooperados);
    }

    private static function criarObrigacao(int $prm_competencia_id, int $prm_cooperado_id, int $prm_usuario, ?string $prm_observacao): NfCooperados
    {
        $aux_obrigacao = new NfCooperados;
        $aux_obrigacao->nf_competencias_id      = $prm_competencia_id;
        $aux_obrigacao->cooperados_id           = $prm_cooperado_id;
        $aux_obrigacao->nf_cooperados_status_id = self::statusObrigacaoId(self::OBRIGACAO_PENDENTE);
        $aux_obrigacao->system_users_id         = $prm_usuario;
        $aux_obrigacao->observacao              = $prm_observacao;

        try
        {
            $aux_obrigacao->store();
        }
        catch (Exception $e)
        {
            // Cobre a restrição UNIQUE(nf_competencias_id, cooperados_id), se existir.
            if (self::violacaoUnica($e))
            {
                throw new Exception('O cooperado já possui obrigação nesta competência.');
            }
            throw $e;
        }

        return $aux_obrigacao;
    }

    private static function obrigacaoExiste(int $prm_competencia_id, int $prm_cooperado_id): bool
    {
        return NfCooperados::where('nf_competencias_id', '=', $prm_competencia_id)
            ->where('cooperados_id', '=', $prm_cooperado_id)
            ->count() > 0;
    }

    private static function registrarHistorico(int $prm_competencia_id, ?int $prm_obrigacao_id, string $prm_acao, string $prm_origem, string $prm_descricao): void
    {
        $aux_hist = new NfHistorico;
        $aux_hist->nf_competencias_id = $prm_competencia_id;
        $aux_hist->nf_cooperados_id   = $prm_obrigacao_id;
        $aux_hist->nf_notas_id        = null;
        $aux_hist->system_users_id    = self::usuarioLogado();
        $aux_hist->acao               = $prm_acao;
        $aux_hist->origem             = $prm_origem;
        $aux_hist->descricao          = $prm_descricao;
        $aux_hist->store();
    }

    /**
     * Bloqueia a linha da competência até o fim da transação e a retorna
     * recarregada. Serializa geração, inclusão, dispensa e encerramento.
     */
    private static function bloquearCompetencia(int $prm_competencia_id): NfCompetencias
    {
        $aux_linha = self::bloquearLinha(NfCompetencias::TABLENAME, $prm_competencia_id);
        if (!$aux_linha)
        {
            throw new Exception('Competência não encontrada.');
        }
        $aux_competencia = new NfCompetencias;
        $aux_competencia->fromArray($aux_linha);
        return $aux_competencia;
    }

    private static function bloquearLinha(string $prm_tabela, int $prm_id): ?array
    {
        $aux_conn = TTransaction::get();
        $aux_sufixo = $aux_conn->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
        $aux_stmt = $aux_conn->prepare("SELECT * FROM {$prm_tabela} WHERE id = ?" . $aux_sufixo);
        $aux_stmt->execute([$prm_id]);
        return $aux_stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private static function exigirCompetenciaAberta(NfCompetencias $prm_competencia): void
    {
        if (self::codigoStatusCompetencia($prm_competencia->nf_competencias_status_id) !== self::COMPETENCIA_ABERTA)
        {
            throw new Exception('A competência ' . self::formatarReferencia($prm_competencia->competencia) . ' não está aberta.');
        }
    }

    private static function calcularTotais(int $prm_competencia_id): array
    {
        return self::calcularTotaisLote([$prm_competencia_id])[$prm_competencia_id];
    }

    /**
     * Totais por status para várias competências em uma única consulta.
     */
    private static function calcularTotaisLote(array $prm_ids): array
    {
        $aux_codigos = self::carregarStatus(NfStatus::TABELA_OBRIGACAO);
        $aux_vazio   = [];
        foreach ([self::OBRIGACAO_PENDENTE, self::OBRIGACAO_ENTREGUE, self::OBRIGACAO_CORRECAO_NECESSARIA,
                  self::OBRIGACAO_CONCLUIDO, self::OBRIGACAO_DISPENSADO] as $aux_codigo)
        {
            $aux_vazio[$aux_codigo] = 0;
        }

        $aux_contagem = [];
        foreach ($prm_ids as $aux_id)
        {
            $aux_contagem[(int) $aux_id] = $aux_vazio;
        }

        if ($prm_ids)
        {
            $aux_marcadores = implode(',', array_fill(0, count($prm_ids), '?'));
            $aux_stmt = TTransaction::get()->prepare(
                "SELECT nf_competencias_id, nf_cooperados_status_id, COUNT(*) AS qtd
                   FROM nf_cooperados
                  WHERE nf_competencias_id IN ({$aux_marcadores})
                  GROUP BY nf_competencias_id, nf_cooperados_status_id"
            );
            $aux_stmt->execute(array_values(array_map('intval', $prm_ids)));

            foreach ($aux_stmt->fetchAll(PDO::FETCH_ASSOC) as $aux_linha)
            {
                $aux_status_id = (int) $aux_linha['nf_cooperados_status_id'];
                $aux_codigo    = $aux_codigos['por_id'][$aux_status_id] ?? "STATUS_{$aux_status_id}";
                $aux_comp      = (int) $aux_linha['nf_competencias_id'];
                $aux_contagem[$aux_comp][$aux_codigo] = ($aux_contagem[$aux_comp][$aux_codigo] ?? 0) + (int) $aux_linha['qtd'];
            }
        }

        $aux_retorno = [];
        foreach ($aux_contagem as $aux_comp => $aux_por_status)
        {
            $aux_total      = array_sum($aux_por_status);
            $aux_resolvidas = 0;
            foreach (self::OBRIGACOES_RESOLVIDAS as $aux_codigo)
            {
                $aux_resolvidas += $aux_por_status[$aux_codigo] ?? 0;
            }

            $aux_retorno[$aux_comp] = [
                'total'                => $aux_total,
                'por_status'           => $aux_por_status,
                'resolvidas'           => $aux_resolvidas,
                'nao_resolvidas'       => $aux_total - $aux_resolvidas,
                'percentual_resolvido' => $aux_total > 0 ? round($aux_resolvidas * 100 / $aux_total, 2) : 0.0,
            ];
        }
        return $aux_retorno;
    }

    private static function montarResumoCompetencia(NfCompetencias $prm_competencia, array $prm_totais): array
    {
        $aux_status = NfCompetenciasStatus::find($prm_competencia->nf_competencias_status_id);
        $aux_codigo = self::codigoStatusCompetencia($prm_competencia->nf_competencias_status_id);
        $aux_aberta = $aux_codigo === self::COMPETENCIA_ABERTA;

        return [
            'id'                => (int) $prm_competencia->id,
            'competencia'       => $prm_competencia->competencia,
            'referencia'        => self::formatarReferencia($prm_competencia->competencia),
            'mes'               => (int) substr($prm_competencia->competencia, 5, 2),
            'ano'               => (int) substr($prm_competencia->competencia, 0, 4),
            'data_limite'       => $prm_competencia->data_limite,
            'data_encerramento' => $prm_competencia->data_encerramento,
            'observacao'        => $prm_competencia->observacao,
            'status_id'         => (int) $prm_competencia->nf_competencias_status_id,
            'status_codigo'     => $aux_codigo,
            'status_nome'       => $aux_status ? $aux_status->nome : null,
            'status_cor'        => $aux_status ? $aux_status->cor : null,
            'aberta'            => $aux_aberta,
            'prazo_vencido'     => $aux_aberta && date('Y-m-d') > substr($prm_competencia->data_limite, 0, 10),
            'totais'            => $prm_totais,
        ];
    }

    /* ---------------------------- Status ------------------------------ */

    private static function statusCompetenciaId(string $prm_codigo): int
    {
        return self::statusId(NfStatus::TABELA_COMPETENCIA, $prm_codigo);
    }

    private static function statusObrigacaoId(string $prm_codigo): int
    {
        return self::statusId(NfStatus::TABELA_OBRIGACAO, $prm_codigo);
    }

    private static function codigoStatusCompetencia($prm_id): ?string
    {
        return self::carregarStatus(NfStatus::TABELA_COMPETENCIA)['por_id'][(int) $prm_id] ?? null;
    }

    private static function codigoStatusObrigacao($prm_id): ?string
    {
        return self::carregarStatus(NfStatus::TABELA_OBRIGACAO)['por_id'][(int) $prm_id] ?? null;
    }

    private static function statusId(string $prm_tabela, string $prm_codigo): int
    {
        $aux_status = self::carregarStatus($prm_tabela);
        if (!isset($aux_status['por_codigo'][$prm_codigo]))
        {
            throw new Exception("Status {$prm_codigo} inválido para {$prm_tabela}.");
        }
        return $aux_status['por_codigo'][$prm_codigo];
    }

    private static function carregarStatus(string $prm_tabela): array
    {
        $aux_por_codigo = self::MAPA_STATUS[$prm_tabela];
        return ['por_codigo' => $aux_por_codigo, 'por_id' => array_flip($aux_por_codigo)];
    }

    private static function normalizarCodigo(?string $prm_codigo): string
    {
        return strtoupper(trim((string) $prm_codigo));
    }

    /* --------------------------- Utilitários -------------------------- */

    /**
     * Usuário autenticado da sessão. Nunca recebido por parâmetro.
     */
    private static function usuarioLogado(): int
    {
        $aux_usuario = TSession::getValue('userid');
        if (empty($aux_usuario) || !TSession::getValue('logged'))
        {
            throw new Exception('Usuário não autenticado.');
        }
        return (int) $aux_usuario;
    }

    private static function montarCompetencia(int $prm_mes, int $prm_ano): string
    {
        if ($prm_mes < 1 || $prm_mes > 12)
        {
            throw new Exception('Mês de referência inválido.');
        }
        if ($prm_ano < 2000 || $prm_ano > 2100)
        {
            throw new Exception('Ano de referência inválido.');
        }
        return sprintf('%04d-%02d-01', $prm_ano, $prm_mes);
    }

    /**
     * Aceita Y-m-d ou d/m/Y e retorna Y-m-d.
     */
    private static function normalizarData(string $prm_data, string $prm_campo): string
    {
        $aux_data = trim($prm_data);
        foreach (['Y-m-d', 'd/m/Y'] as $aux_formato)
        {
            $aux_dt = DateTime::createFromFormat('!' . $aux_formato, $aux_data);
            if ($aux_dt && $aux_dt->format($aux_formato) === $aux_data)
            {
                return $aux_dt->format('Y-m-d');
            }
        }
        throw new Exception("{$prm_campo} inválida.");
    }

    private static function exigirJustificativa(?string $prm_justificativa, string $prm_mensagem): void
    {
        if ($prm_justificativa === null || mb_strlen($prm_justificativa) < self::TAMANHO_MINIMO_JUSTIFICATIVA)
        {
            throw new Exception("{$prm_mensagem} (mínimo de " . self::TAMANHO_MINIMO_JUSTIFICATIVA . ' caracteres).');
        }
    }

    private static function textoOuNulo(?string $prm_texto): ?string
    {
        $aux_texto = trim((string) $prm_texto);
        return $aux_texto === '' ? null : $aux_texto;
    }

    private static function anexarObservacao(?string $prm_atual, string $prm_texto): string
    {
        $aux_atual = self::textoOuNulo($prm_atual);
        return $aux_atual ? $aux_atual . PHP_EOL . $prm_texto : $prm_texto;
    }

    private static function formatarReferencia(string $prm_competencia): string
    {
        return substr($prm_competencia, 5, 2) . '/' . substr($prm_competencia, 0, 4);
    }

    private static function formatarData(string $prm_data): string
    {
        return date('d/m/Y', strtotime($prm_data));
    }

    /**
     * Identifica violação de restrição única (MySQL 1062, PostgreSQL 23505)
     * em qualquer exceção da cadeia. O SQLSTATE 23000 sozinho não basta: no
     * MySQL ele também indica violação de FK e de NOT NULL.
     */
    private static function violacaoUnica(Throwable $prm_e): bool
    {
        for ($aux_e = $prm_e; $aux_e; $aux_e = $aux_e->getPrevious())
        {
            if ($aux_e instanceof PDOException)
            {
                $aux_info = $aux_e->errorInfo ?? [];
                if (($aux_info[1] ?? null) == 1062 || (string) $aux_e->getCode() === '23505')
                {
                    return true;
                }
            }
            if (preg_match('/Duplicate entry|duplicate key|UNIQUE constraint/i', $aux_e->getMessage()))
            {
                return true;
            }
        }
        return false;
    }
}
