<?php

/**
 * Recebimento interno, conferência e auditoria de notas fiscais.
 */
class NfNotasService
{
    const PROGRAMA_AUTORIZACAO = 'NfCooperadosList';
    const PERMISSAO_RECEBER = 'onRegistrarRecebimento';
    const PERMISSAO_APROVAR = 'onAprovarNota';
    const PERMISSAO_REJEITAR = 'onRejeitarNota';
    const PERMISSAO_SUBSTITUIR = 'onVincularSubstituta';
    const PERMISSAO_CONCLUIR = 'onConcluirObrigacao';
    const PERMISSAO_REABRIR = 'onReabrirObrigacao';
    const ERRO_ARMAZENAMENTO = 71001;

    private const DATABASE = 'databaserede';
    private const ORIGEM_INTEGRACAO = 'INTEGRACAO';
    private const STATUS_NOTAS = [
        NfStatus::NOTA_PENDENTE_VALIDACAO => 'PENDENTE_VALIDACAO',
        NfStatus::NOTA_APROVADA => 'APROVADA',
        NfStatus::NOTA_REJEITADA => 'REJEITADA',
    ];
    private const CAMPOS_NOTA = [
        'id', 'nf_cooperados_id', 'nf_competencias_id', 'cooperados_id',
        'nf_notas_status_id', 'nf_nota_substituida_id', 'uuid_portal', 'protocolo_portal',
        'numero_nf', 'hash_sha256', 'tamanho_bytes', 'data_envio', 'data_recebimento',
        'data_confirmacao_portal', 'data_validacao', 'observacao', 'system_users_id',
    ];

    public static function usuarioAutorizado(?string $acao = null): bool
    {
        if (!TSession::getValue('logged') || (int) TSession::getValue('userid') <= 0)
        {
            return false;
        }

        $grupos = array_map('intval', (array) TSession::getValue('usergroupids'));
        if (in_array(NfCompetenciasService::GRUPO_ADMIN_ID, $grupos, true))
        {
            return true;
        }

        $programas = (array) TSession::getValue('programs');
        $acoes = (array) TSession::getValue('programs_actions');
        return isset($programas[self::PROGRAMA_AUTORIZACAO])
            && ($acao === null || !empty($acoes[self::PROGRAMA_AUTORIZACAO][$acao]));
    }

    public static function listarObrigacoesPorCompetencia(int $competenciaId, ?int $statusId = null): array
    {
        self::autorizar();
        return self::executar(function () use ($competenciaId, $statusId) {
            $sql = 'SELECT o.*, c.nome AS cooperado_nome, c.crm
                      FROM nf_cooperados o JOIN cooperados c ON c.id = o.cooperados_id
                     WHERE o.nf_competencias_id = ?';
            $parametros = [$competenciaId];
            if ($statusId !== null)
            {
                $sql .= ' AND o.nf_cooperados_status_id = ?';
                $parametros[] = $statusId;
            }
            return self::consultar($sql . ' ORDER BY c.nome, o.id', $parametros);
        });
    }

    public static function listarNotasPorCooperado(int $cooperadoId, ?int $competenciaId = null): array
    {
        self::autorizar();
        return self::executar(function () use ($cooperadoId, $competenciaId) {
            $sql = 'SELECT n.*, o.nf_competencias_id, o.cooperados_id
                      FROM nf_notas n JOIN nf_cooperados o ON o.id = n.nf_cooperados_id
                     WHERE o.cooperados_id = ?';
            $parametros = [$cooperadoId];
            if ($competenciaId !== null)
            {
                $sql .= ' AND o.nf_competencias_id = ?';
                $parametros[] = $competenciaId;
            }
            $notas = self::consultar($sql . ' ORDER BY n.data_recebimento DESC, n.id DESC', $parametros);
            return array_map([self::class, 'apresentarNota'], $notas);
        });
    }

    public static function consultarIndicadoresPorStatus(int $competenciaId): array
    {
        self::autorizar();
        return self::executar(function () use ($competenciaId) {
            $contagens = self::consultar(
                'SELECT n.nf_notas_status_id, COUNT(*) AS total
                   FROM nf_notas n JOIN nf_cooperados o ON o.id = n.nf_cooperados_id
                  WHERE o.nf_competencias_id = ?
                  GROUP BY n.nf_notas_status_id',
                [$competenciaId]
            );
            $porStatus = array_fill_keys(self::STATUS_NOTAS, 0);
            foreach ($contagens as $linha)
            {
                $id = (int) $linha['nf_notas_status_id'];
                $porStatus[self::STATUS_NOTAS[$id] ?? "STATUS_{$id}"] = (int) $linha['total'];
            }

            return [
                'obrigacoes' => NfCompetenciasService::totaisPorStatus($competenciaId),
                'notas' => ['total' => array_sum($porStatus), 'por_status' => $porStatus],
            ];
        });
    }

    /**
     * A integração entrega um stream legível, aberto no início do documento.
     * Metadados: uuid_portal, protocolo_portal, numero_nf e data_envio (Y-m-d H:i:s).
     * hash_sha256 e tamanho_bytes são conferidos quando fornecidos.
     * O retorno informa se o UUID já havia sido recebido com o mesmo documento.
     *
     * @param resource $arquivo
     */
    public static function registrarRecebimento(int $obrigacaoId, array $dados, $arquivo, ?int $notaSubstituidaId = null, ?array $destinoPortal = null): array
    {
        $usuario = self::autorizar(self::PERMISSAO_RECEBER);
        if (TTransaction::getDatabase() === self::DATABASE)
        {
            throw new LogicException('O recebimento precisa controlar a transação do registro e do documento.');
        }
        $metadados = self::metadadosRecebimento($dados);
        $documento = self::armazenarDocumento($arquivo, $dados, $destinoPortal !== null ? $metadados['uuid_portal'] : null);
        $arquivoLocal = $documento['arquivo_local'];
        unset($documento['arquivo_local']);
        $metadados += $documento;
        $preservarArquivo = false;
        $arquivoPublicado = null;

        try
        {
            return self::executar(function () use ($obrigacaoId, $metadados, $arquivoLocal, $notaSubstituidaId, $destinoPortal, $usuario, &$preservarArquivo, &$arquivoPublicado) {
                $obrigacao = self::bloquearObrigacao($obrigacaoId, $destinoPortal);
                $existente = self::consultarRecebimentoExistente($obrigacaoId, $metadados, $notaSubstituidaId);
                if ($existente !== null)
                {
                    return $existente;
                }
                if ($destinoPortal !== null)
                {
                    $metadados['path_arquivo'] = self::publicarPdfPortal($obrigacao, $destinoPortal, $metadados, $arquivoLocal, $arquivoPublicado);
                }

                $agora = date('Y-m-d H:i:s');
                $nota = new NfNotas;
                $nota->fromArray($metadados + [
                    'nf_cooperados_id' => $obrigacaoId,
                    'nf_notas_status_id' => NfStatus::NOTA_PENDENTE_VALIDACAO,
                    'data_recebimento' => $agora,
                ]);
                $nota->store();
                $notaId = (int) $nota->id;
                $notas = self::bloquearNotas($obrigacaoId);
                self::historico($obrigacao, $notaId, $usuario, 'NOTA_RECEBIDA', "Recebimento interno da nota {$notaId}.", self::ORIGEM_INTEGRACAO);
                if ($notaSubstituidaId !== null)
                {
                    self::vincular($obrigacao, $notas, $notaId, $notaSubstituidaId, $usuario, self::ORIGEM_INTEGRACAO);
                    $nota->nf_nota_substituida_id = $notaSubstituidaId;
                }

                $estadoAnterior = (int) $obrigacao->nf_cooperados_status_id;
                $obrigacao->data_entrega = $obrigacao->data_entrega ?: $agora;
                if ($estadoAnterior === NfStatus::OBRIGACAO_DISPENSADO)
                {
                    self::atualizarObrigacao($obrigacao, $estadoAnterior, $obrigacao->system_users_id, $obrigacao->data_conclusao);
                }
                else
                {
                    self::atualizarObrigacao($obrigacao, self::situacaoParaConferencia(self::avaliarNotas($notas)), $usuario);
                }
                if ($estadoAnterior === NfStatus::OBRIGACAO_CONCLUIDO)
                {
                    self::historico(
                        $obrigacao, $notaId, $usuario, 'OBRIGACAO_REVISAO_NECESSARIA',
                        'Nova nota recebida após a conclusão. É necessária nova conferência administrativa.',
                        self::ORIGEM_INTEGRACAO
                    );
                }

                $resultado = self::apresentarNota($nota->toArray()) + ['ja_recebida' => false];
                // A partir daqui um erro de confirmação pode ter resultado de commit indeterminado.
                $preservarArquivo = true;
                return $resultado;
            });
        }
        catch (PDOException $erro)
        {
            $info = $erro->errorInfo ?? [];
            if ((int) ($info[1] ?? 0) === 1062 || (string) $erro->getCode() === '23505')
            {
                $existente = self::executar(function () use ($obrigacaoId, $metadados, $notaSubstituidaId) {
                    return self::consultarRecebimentoExistente($obrigacaoId, $metadados, $notaSubstituidaId);
                });
                if ($existente !== null)
                {
                    return $existente;
                }
            }
            throw $erro;
        }
        finally
        {
            if ($destinoPortal !== null || !$preservarArquivo)
            {
                @unlink($arquivoLocal);
            }
            if (!$preservarArquivo && $arquivoPublicado !== null)
            {
                @unlink($arquivoPublicado);
            }
        }
    }

    public static function localizarObrigacaoPortal(string $crm, string $competencia): array
    {
        self::autorizar(self::PERMISSAO_RECEBER);
        return self::executar(function () use ($crm, $competencia) {
            $cooperados = self::consultar('SELECT id, crm FROM cooperados WHERE TRIM(crm) = ? LIMIT 2', [$crm]);
            if (count($cooperados) !== 1)
            {
                throw new DomainException($cooperados ? 'CRM_DUPLICADO' : 'CRM_INEXISTENTE');
            }
            if (trim($cooperados[0]['crm']) !== $crm)
            {
                throw new DomainException('CRM_INEXISTENTE');
            }
            $periodo = self::consultar('SELECT id, nf_competencias_status_id FROM nf_competencias WHERE competencia = ?', [$competencia])[0] ?? null;
            self::exigirCompetenciaPortalAberta($periodo);
            $obrigacao = self::consultar(
                'SELECT id, nf_cooperados_status_id FROM nf_cooperados WHERE nf_competencias_id = ? AND cooperados_id = ? LIMIT 2',
                [$periodo['id'], $cooperados[0]['id']]
            );
            if (count($obrigacao) !== 1)
            {
                throw new DomainException($obrigacao ? 'OBRIGACAO_DUPLICADA' : 'OBRIGACAO_INEXISTENTE');
            }
            self::exigirObrigacaoPortalAtiva((int) $obrigacao[0]['nf_cooperados_status_id']);
            return [
                'obrigacao_id' => (int) $obrigacao[0]['id'],
                'competencia_id' => (int) $periodo['id'],
                'cooperado_id' => (int) $cooperados[0]['id'],
                'competencia' => $competencia,
            ];
        });
    }

    public static function listarConfirmacoesPortalPendentes(int $depoisDe, int $limite): array
    {
        self::autorizar(self::PERMISSAO_RECEBER);
        $limite = max(1, min(100, $limite));
        return self::executar(function () use ($depoisDe, $limite) {
            return self::consultar(
                'SELECT id, uuid_portal FROM nf_notas WHERE data_confirmacao_portal IS NULL AND id > ? ORDER BY id LIMIT ' . $limite,
                [$depoisDe]
            );
        });
    }

    /**
     * Documento armazenado de uma nota, para visualização ou download na
     * conferência. Tamanho e SHA-256 são conferidos antes da liberação.
     *
     * @return array{caminho: string, nome: string, tamanho: int, pdf: bool}
     */
    public static function documentoNota(int $notaId): array
    {
        self::autorizar();
        return self::executar(function () use ($notaId) {
            $nota = self::consultar(
                'SELECT id, numero_nf, path_arquivo, hash_sha256, tamanho_bytes FROM nf_notas WHERE id = ?',
                [$notaId]
            )[0] ?? null;
            if (!$nota)
            {
                throw new DomainException('Nota fiscal não encontrada.');
            }
            self::conferirDocumento($nota);
            $caminho = self::caminhoDocumento($nota['path_arquivo']);
            $arquivo = @fopen($caminho, 'rb');
            if ($arquivo === false)
            {
                throw new DomainException('O documento da nota está indisponível.');
            }
            try
            {
                self::validarPdfPortal($arquivo);
                $pdf = true;
            }
            catch (DomainException $erro)
            {
                $pdf = false;
            }
            finally
            {
                fclose($arquivo);
            }
            $nome = 'nota-fiscal-' . (preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $nota['numero_nf']) ?: $nota['id']);
            return ['caminho' => $caminho, 'nome' => $nome . ($pdf ? '.pdf' : ''), 'tamanho' => (int) $nota['tamanho_bytes'], 'pdf' => $pdf];
        });
    }

    public static function consultarRecebimentoPortal(string $uuid): ?array
    {
        self::autorizar(self::PERMISSAO_RECEBER);
        return self::executar(function () use ($uuid) {
            $nota = self::consultar(
                'SELECT n.*, o.cooperados_id, o.nf_competencias_id, c.competencia, p.crm AS cooperado_crm FROM nf_notas n
                   JOIN nf_cooperados o ON o.id = n.nf_cooperados_id
                   JOIN nf_competencias c ON c.id = o.nf_competencias_id
                   JOIN cooperados p ON p.id = o.cooperados_id WHERE n.uuid_portal = ?',
                [$uuid]
            )[0] ?? null;
            if ($nota === null)
            {
                return null;
            }
            if ($nota['data_confirmacao_portal'] === null)
            {
                try
                {
                    self::conferirDocumento($nota, true);
                }
                catch (DomainException $erro)
                {
                    throw new DomainException('PDF_LOCAL_INVALIDO', 0, $erro);
                }
            }
            return self::apresentarNota($nota) + ['competencia' => $nota['competencia'], 'cooperado_crm' => $nota['cooperado_crm']];
        });
    }

    public static function registrarConfirmacaoPortal(int $notaId, string $hash, DateTimeImmutable $dataConfirmacao): void
    {
        $usuario = self::autorizar(self::PERMISSAO_RECEBER);
        self::executarEscrita(function () use ($notaId, $hash, $dataConfirmacao, $usuario) {
            $obrigacao = self::bloquearObrigacaoDaNota($notaId);
            $nota = self::consultar('SELECT * FROM nf_notas WHERE id = ?' . self::sufixoBloqueio(), [$notaId])[0] ?? null;
            if (!$nota || !hash_equals($nota['hash_sha256'], $hash))
            {
                throw new DomainException('Recebimento interno incompatível com a confirmação.');
            }
            if ($nota['data_confirmacao_portal'] !== null)
            {
                return;
            }
            self::comando(
                'UPDATE nf_notas SET data_confirmacao_portal = ?, data_alteracao = ? WHERE id = ?',
                [$dataConfirmacao->format('Y-m-d H:i:s'), date('Y-m-d H:i:s'), $notaId]
            );
            self::historico($obrigacao, $notaId, $usuario, 'NOTA_CONFIRMACAO_PORTAL', 'Recebimento confirmado pelo Portal do Cooperado.', self::ORIGEM_INTEGRACAO);
        });
    }

    /** @internal Área privada de trabalho para a integração executada no servidor. */
    public static function diretorioIntegracaoPortal(): string
    {
        self::autorizar(self::PERMISSAO_RECEBER);
        return self::subdiretorioPrivado(['integracao_portal'], true);
    }

    /** @internal Valida a assinatura e o tipo do PDF sem carregar o documento inteiro. */
    public static function validarPdfPortal($arquivo): void
    {
        $cabecalho = rewind($arquivo) ? fread($arquivo, 1024) : false;
        if (!$cabecalho || !preg_match('/\A%PDF-[12]\.\d/', $cabecalho)
            || (new finfo(FILEINFO_MIME_TYPE))->buffer($cabecalho) !== 'application/pdf')
        {
            throw new DomainException('PDF_INVALIDO');
        }
        $tamanho = fstat($arquivo)['size'] ?? 0;
        if (fseek($arquivo, max(0, $tamanho - 2048)) !== 0
            || !preg_match('/%%EOF[\x00\x09\x0A\x0C\x0D\x20]*\z/', (string) stream_get_contents($arquivo, 2048))
            || !rewind($arquivo))
        {
            throw new DomainException('PDF_INVALIDO');
        }
    }

    public static function aprovarNota(int $notaId, ?string $observacao = null): void
    {
        self::validarNota($notaId, NfStatus::NOTA_APROVADA, trim((string) $observacao), self::PERMISSAO_APROVAR);
    }

    public static function rejeitarNota(int $notaId, string $justificativa): void
    {
        self::validarNota($notaId, NfStatus::NOTA_REJEITADA, self::justificativa($justificativa), self::PERMISSAO_REJEITAR);
    }

    public static function vincularNotaSubstituta(int $notaId, int $notaRejeitadaId): void
    {
        $usuario = self::autorizar(self::PERMISSAO_SUBSTITUIR);
        self::executarEscrita(function () use ($notaId, $notaRejeitadaId, $usuario) {
            $obrigacao = self::bloquearObrigacaoDaNota($notaId);
            $notas = self::bloquearNotas((int) $obrigacao->id);
            self::vincular($obrigacao, $notas, $notaId, $notaRejeitadaId, $usuario, NfCompetenciasService::ORIGEM_MANUAL);
        });
    }

    /** @param bool $documentacaoCompleta Confirmação explícita do responsável. */
    public static function concluirObrigacao(int $obrigacaoId, $documentacaoCompleta): void
    {
        $usuario = self::autorizar(self::PERMISSAO_CONCLUIR);
        if ($documentacaoCompleta !== true)
        {
            throw new DomainException('Confirme que a documentação exigida está completa.');
        }
        self::executarEscrita(function () use ($obrigacaoId, $usuario) {
            $obrigacao = self::bloquearObrigacao($obrigacaoId);
            if (in_array((int) $obrigacao->nf_cooperados_status_id, [NfStatus::OBRIGACAO_CONCLUIDO, NfStatus::OBRIGACAO_DISPENSADO], true))
            {
                throw new DomainException('A obrigação já foi concluída ou dispensada.');
            }
            $analise = self::avaliarNotas(self::bloquearNotas($obrigacaoId));
            if ($analise['aprovadas'] === 0 || $analise['pendentes'] > 0 || $analise['rejeicoes_abertas'] > 0)
            {
                throw new DomainException('A conclusão exige nota aprovada, todas as notas conferidas e todas as rejeições corrigidas.');
            }

            self::atualizarObrigacao($obrigacao, NfStatus::OBRIGACAO_CONCLUIDO, $usuario, date('Y-m-d H:i:s'));
            self::historico($obrigacao, null, $usuario, 'OBRIGACAO_CONCLUIDA', 'Documentação exigida conferida e confirmada pelo responsável.');
        });
    }

    public static function reabrirObrigacao(int $obrigacaoId, string $justificativa): void
    {
        $usuario = self::autorizar(self::PERMISSAO_REABRIR);
        $justificativa = self::justificativa($justificativa);
        self::executarEscrita(function () use ($obrigacaoId, $justificativa, $usuario) {
            $obrigacao = self::bloquearObrigacao($obrigacaoId);
            if ((int) $obrigacao->nf_cooperados_status_id !== NfStatus::OBRIGACAO_CONCLUIDO)
            {
                throw new DomainException('Somente uma obrigação concluída pode ser reaberta.');
            }
            $analise = self::avaliarNotas(self::bloquearNotas($obrigacaoId));
            self::atualizarObrigacao($obrigacao, self::situacaoParaConferencia($analise), $usuario);
            self::historico($obrigacao, null, $usuario, 'OBRIGACAO_REABERTA', 'Justificativa: ' . $justificativa);
        });
    }

    public static function consultarHistorico(int $competenciaId, ?int $obrigacaoId = null, ?int $notaId = null): array
    {
        self::autorizar();
        return self::executar(function () use ($competenciaId, $obrigacaoId, $notaId) {
            $sql = 'SELECT * FROM nf_historico WHERE nf_competencias_id = ?';
            $parametros = [$competenciaId];
            if ($obrigacaoId !== null)
            {
                $sql .= ' AND nf_cooperados_id = ?';
                $parametros[] = $obrigacaoId;
            }
            if ($notaId !== null)
            {
                $sql .= ' AND nf_notas_id = ?';
                $parametros[] = $notaId;
            }
            return self::consultar($sql . ' ORDER BY id DESC', $parametros);
        });
    }

    public static function verificarRegularidade(int $competenciaId, int $cooperadoId): array
    {
        self::autorizar();
        return self::executar(function () use ($competenciaId, $cooperadoId) {
            $cooperado = Cooperados::find($cooperadoId);
            if (!$cooperado || !NfCompetencias::find($competenciaId))
            {
                throw new DomainException('Cooperado ou competência não encontrado.');
            }
            $obrigacao = NfCooperados::where('nf_competencias_id', '=', $competenciaId)->where('cooperados_id', '=', $cooperadoId)->first();
            $obrigatoriedade = strtoupper(trim((string) $cooperado->flg_obrigatorio_nf));
            $statusId = $obrigacao ? (int) $obrigacao->nf_cooperados_status_id : null;
            $situacoes = [
                NfStatus::OBRIGACAO_PENDENTE => 'IRREGULAR',
                NfStatus::OBRIGACAO_ENTREGUE => 'AGUARDANDO_CONFERENCIA',
                NfStatus::OBRIGACAO_CORRECAO_NECESSARIA => 'IRREGULAR',
                NfStatus::OBRIGACAO_CONCLUIDO => 'REGULAR',
                NfStatus::OBRIGACAO_DISPENSADO => 'DISPENSADO',
            ];
            $semObrigacao = ['S' => 'IRREGULAR', 'N' => 'NAO_OBRIGATORIO'];
            $codigos = array_flip(NfCompetenciasService::MAPA_STATUS[NfStatus::TABELA_OBRIGACAO]);

            return [
                'obrigacao_id' => $obrigacao ? (int) $obrigacao->id : null,
                'status_id' => $statusId,
                'status_codigo' => $codigos[$statusId] ?? null,
                'situacao' => $obrigacao ? ($situacoes[$statusId] ?? 'IRREGULAR') : ($semObrigacao[$obrigatoriedade] ?? 'OBRIGATORIEDADE_INDEFINIDA'),
                'regular' => $statusId === NfStatus::OBRIGACAO_CONCLUIDO,
                'observacao' => $statusId === NfStatus::OBRIGACAO_DISPENSADO ? $obrigacao->observacao : null,
            ];
        });
    }

    private static function validarNota(int $notaId, int $status, string $observacao, string $permissao): void
    {
        $usuario = self::autorizar($permissao);
        self::executarEscrita(function () use ($notaId, $status, $observacao, $usuario) {
            $obrigacao = self::bloquearObrigacaoDaNota($notaId);
            $notas = self::bloquearNotas((int) $obrigacao->id);
            $atual = $notas[$notaId] ?? null;
            if (!$atual || (int) $atual['nf_notas_status_id'] !== NfStatus::NOTA_PENDENTE_VALIDACAO)
            {
                throw new DomainException('Somente uma nota pendente de validação pode ser conferida.');
            }
            if ($status === NfStatus::NOTA_APROVADA)
            {
                self::conferirDocumento($atual);
            }

            $notas[$notaId]['nf_notas_status_id'] = $status;
            $analise = self::avaliarNotas($notas);
            $agora = date('Y-m-d H:i:s');
            self::comando(
                'UPDATE nf_notas SET nf_notas_status_id = ?, system_users_id = ?, data_validacao = ?, observacao = ?, data_alteracao = ? WHERE id = ?',
                [$status, $usuario, $agora, $observacao !== '' ? $observacao : $atual['observacao'], $agora, $notaId]
            );
            if ($status === NfStatus::NOTA_REJEITADA || (int) $obrigacao->nf_cooperados_status_id !== NfStatus::OBRIGACAO_DISPENSADO)
            {
                self::atualizarObrigacao($obrigacao, self::situacaoParaConferencia($analise), $usuario);
            }
            $acao = $status === NfStatus::NOTA_APROVADA ? 'NOTA_APROVADA' : 'NOTA_REJEITADA';
            $descricao = $status === NfStatus::NOTA_APROVADA ? 'Nota aprovada.' : 'Nota rejeitada.';
            self::historico($obrigacao, $notaId, $usuario, $acao, trim($descricao . ' ' . $observacao));
        });
    }

    private static function vincular(NfCooperados $obrigacao, array &$notas, int $notaId, int $rejeitadaId, int $usuario, string $origem): void
    {
        if (!isset($notas[$notaId], $notas[$rejeitadaId]) || $notaId === $rejeitadaId)
        {
            throw new DomainException('A substituta e a nota rejeitada devem ser distintas e pertencer à mesma obrigação.');
        }
        $atual = $notas[$notaId];
        if ((int) $atual['nf_nota_substituida_id'] === $rejeitadaId)
        {
            return;
        }
        if ((int) $atual['nf_notas_status_id'] !== NfStatus::NOTA_PENDENTE_VALIDACAO || $atual['nf_nota_substituida_id'] !== null)
        {
            throw new DomainException('Somente uma nota pendente e sem vínculo pode ser indicada como substituta.');
        }

        $notas[$notaId]['nf_nota_substituida_id'] = $rejeitadaId;
        self::avaliarNotas($notas);
        self::comando('UPDATE nf_notas SET nf_nota_substituida_id = ?, data_alteracao = ? WHERE id = ?', [$rejeitadaId, date('Y-m-d H:i:s'), $notaId]);
        self::historico($obrigacao, $notaId, $usuario, 'NOTA_SUBSTITUTA_VINCULADA', "Vinculada à nota rejeitada {$rejeitadaId}.", $origem);
    }

    private static function avaliarNotas(array $notas): array
    {
        $sucessoras = [];
        $rejeitadas = [];
        $aprovadas = $pendentes = 0;
        foreach ($notas as $id => $nota)
        {
            $status = (int) $nota['nf_notas_status_id'];
            if (!isset(self::STATUS_NOTAS[$status]))
            {
                throw new DomainException('Há uma nota com situação de validação desconhecida.');
            }
            $aprovadas += (int) ($status === NfStatus::NOTA_APROVADA);
            $pendentes += (int) ($status === NfStatus::NOTA_PENDENTE_VALIDACAO);
            if ($status === NfStatus::NOTA_REJEITADA)
            {
                $rejeitadas[] = $id;
            }
            if ($nota['nf_nota_substituida_id'] !== null)
            {
                $alvo = (int) $nota['nf_nota_substituida_id'];
                if ($alvo === $id || !isset($notas[$alvo]) || isset($sucessoras[$alvo])
                    || (int) $notas[$alvo]['nf_notas_status_id'] !== NfStatus::NOTA_REJEITADA)
                {
                    throw new DomainException('O vínculo deve apontar para uma nota rejeitada da mesma obrigação, sem outra substituta.');
                }
                $sucessoras[$alvo] = $id;
            }
        }

        $resolvidas = [];
        foreach ($rejeitadas as $id)
        {
            $atual = $id;
            $caminho = [];
            while (isset($sucessoras[$atual]) && !isset($resolvidas[$atual]))
            {
                if (isset($caminho[$atual]))
                {
                    throw new DomainException('O vínculo forma um ciclo de substituições.');
                }
                $caminho[$atual] = true;
                $atual = $sucessoras[$atual];
            }
            $resolvida = $resolvidas[$atual] ?? ((int) $notas[$atual]['nf_notas_status_id'] === NfStatus::NOTA_APROVADA);
            $resolvidas[$id] = $resolvida;
            foreach (array_keys($caminho) as $anterior)
            {
                $resolvidas[$anterior] = $resolvida;
            }
        }

        return [
            'aprovadas' => $aprovadas,
            'pendentes' => $pendentes,
            'rejeicoes_abertas' => count($rejeitadas) - count(array_filter($resolvidas)),
        ];
    }

    private static function situacaoParaConferencia(array $analise): int
    {
        return $analise['rejeicoes_abertas'] > 0 ? NfStatus::OBRIGACAO_CORRECAO_NECESSARIA : NfStatus::OBRIGACAO_ENTREGUE;
    }

    private static function atualizarObrigacao(NfCooperados $obrigacao, int $status, ?int $usuario, ?string $conclusao = null): void
    {
        self::comando(
            'UPDATE nf_cooperados SET nf_cooperados_status_id = ?, data_entrega = ?, data_conclusao = ?,
                                      system_users_id = ?, data_alteracao = ? WHERE id = ?',
            [$status, $obrigacao->data_entrega, $conclusao, $usuario, date('Y-m-d H:i:s'), $obrigacao->id]
        );
    }

    private static function consultarRecebimentoExistente(int $obrigacaoId, array $dados, ?int $notaSubstituidaId): ?array
    {
        $encontradas = self::consultar(
            'SELECT * FROM nf_notas WHERE uuid_portal = ? OR protocolo_portal = ?',
            [$dados['uuid_portal'], $dados['protocolo_portal']]
        );
        if (!$encontradas)
        {
            return null;
        }
        $nota = $encontradas[0];
        if (count($encontradas) !== 1 || (int) $nota['nf_cooperados_id'] !== $obrigacaoId
            || $nota['uuid_portal'] !== $dados['uuid_portal'] || $nota['protocolo_portal'] !== $dados['protocolo_portal']
            || $nota['numero_nf'] !== $dados['numero_nf'] || $nota['data_envio'] !== $dados['data_envio']
            || (int) $nota['tamanho_bytes'] !== $dados['tamanho_bytes'] || $nota['hash_sha256'] !== $dados['hash_sha256']
            || ($notaSubstituidaId !== null && (int) $nota['nf_nota_substituida_id'] !== $notaSubstituidaId))
        {
            throw new DomainException('O UUID ou o protocolo já foi usado em um recebimento com dados diferentes.');
        }
        self::conferirDocumento($nota);
        return self::apresentarNota($nota) + ['ja_recebida' => true];
    }

    private static function metadadosRecebimento(array $dados): array
    {
        $uuid = strtolower(trim(is_string($dados['uuid_portal'] ?? null) ? $dados['uuid_portal'] : ''));
        if (!preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $uuid))
        {
            throw new DomainException('UUID externo inválido.');
        }
        $horario = self::campoTexto($dados, 'data_envio', 19, 'Data de envio');
        $data = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $horario);
        if (!$data || $data->format('Y-m-d H:i:s') !== $horario)
        {
            throw new DomainException('Informe a data de envio no formato Y-m-d H:i:s.');
        }
        return [
            'uuid_portal' => $uuid,
            'protocolo_portal' => self::campoTexto($dados, 'protocolo_portal', 50, 'Protocolo do portal'),
            'numero_nf' => self::campoTexto($dados, 'numero_nf', 60, 'Número da nota fiscal'),
            'data_envio' => $horario,
        ];
    }

    private static function campoTexto(array $dados, string $chave, int $limite, string $rotulo): string
    {
        $valor = is_string($dados[$chave] ?? null) ? trim($dados[$chave]) : '';
        if ($valor === '' || !mb_check_encoding($valor, 'UTF-8') || mb_strlen($valor, 'UTF-8') > $limite
            || preg_match('/[\x00-\x1F\x7F]/', $valor))
        {
            throw new DomainException("{$rotulo} inválido ou ausente.");
        }
        return $valor;
    }

    /** @param resource $arquivo */
    private static function armazenarDocumento($arquivo, array $dados, ?string $uuidPortal): array
    {
        if (!is_resource($arquivo) || get_resource_type($arquivo) !== 'stream')
        {
            throw new DomainException('O recebimento exige o documento da nota fiscal.');
        }
        $chave = bin2hex(random_bytes(24));
        $caminho = $uuidPortal === null
            ? self::diretorioPrivado(true) . DIRECTORY_SEPARATOR . $chave
            : self::subdiretorioPrivado(['integracao_portal'], true) . DIRECTORY_SEPARATOR . $uuidPortal . '-' . substr($chave, 0, 16) . '.part';
        $destino = @fopen($caminho, 'xb');
        if ($destino === false)
        {
            throw new RuntimeException('Não foi possível criar o documento no armazenamento privado.', self::ERRO_ARMAZENAMENTO);
        }

        $gravado = false;
        try
        {
            if (DIRECTORY_SEPARATOR === '/' && !@chmod($caminho, 0600))
            {
                throw new RuntimeException('Não foi possível proteger o documento gravado.', self::ERRO_ARMAZENAMENTO);
            }
            $bytes = @stream_copy_to_stream($arquivo, $destino);
            // Alguns streams de arquivo sinalizam EOF apenas na próxima leitura.
            $restante = $bytes && !feof($arquivo) ? @fread($arquivo, 1) : '';
            if (!$bytes || $restante !== '' || !feof($arquivo) || !@fflush($destino)
                || (function_exists('fsync') && !@fsync($destino)))
            {
                throw new RuntimeException('O documento está vazio ou não foi gravado integralmente.', self::ERRO_ARMAZENAMENTO);
            }
            clearstatcache(true, $caminho);
            $hash = @hash_file('sha256', $caminho);
            if (@filesize($caminho) !== $bytes || $hash === false)
            {
                throw new RuntimeException('Falha na conferência do documento gravado.', self::ERRO_ARMAZENAMENTO);
            }

            $hashEsperado = $dados['hash_sha256'] ?? null;
            if ($hashEsperado !== null && (!is_string($hashEsperado) || !hash_equals($hash, strtolower(trim($hashEsperado)))))
            {
                throw new DomainException('O SHA-256 informado para o documento não confere.');
            }
            if (isset($dados['tamanho_bytes']) && filter_var($dados['tamanho_bytes'], FILTER_VALIDATE_INT) !== $bytes)
            {
                throw new DomainException('O tamanho informado para o documento não confere.');
            }
            $gravado = true;
            return ['path_arquivo' => $chave, 'arquivo_local' => $caminho, 'hash_sha256' => $hash, 'tamanho_bytes' => $bytes];
        }
        finally
        {
            fclose($destino);
            if (!$gravado)
            {
                @unlink($caminho);
            }
        }
    }

    private static function publicarPdfPortal(NfCooperados $obrigacao, array $destino, array $nota, string $temporario, ?string &$publicado): string
    {
        $arquivo = @fopen($temporario, 'rb');
        if ($arquivo === false)
        {
            throw new RuntimeException('Armazenamento privado de notas indisponível.', self::ERRO_ARMAZENAMENTO);
        }
        try
        {
            self::validarPdfPortal($arquivo);
        }
        finally
        {
            fclose($arquivo);
        }

        $relativo = sprintf(
            'notas_fiscais/%s/%s/%d/%s.pdf',
            substr($destino['competencia'], 0, 4), substr($destino['competencia'], 5, 2),
            $obrigacao->cooperados_id, $nota['uuid_portal']
        );
        $final = self::caminhoDocumento($relativo, true);
        clearstatcache(true, $final);
        if (file_exists($final) || is_link($final))
        {
            // Recupera a publicação de uma tentativa interrompida antes do commit.
            try
            {
                self::conferirDocumento(['path_arquivo' => $relativo] + $nota, true);
            }
            catch (DomainException $erro)
            {
                throw new RuntimeException('O destino do PDF já contém um documento diferente ou inválido.', self::ERRO_ARMAZENAMENTO, $erro);
            }
        }
        elseif (!@rename($temporario, $final))
        {
            throw new RuntimeException('Falha ao publicar o PDF no armazenamento privado.', self::ERRO_ARMAZENAMENTO);
        }
        else
        {
            $publicado = $final;
        }
        return $relativo;
    }

    private static function conferirDocumento(array $nota, bool $pdf = false): void
    {
        $caminho = self::caminhoDocumento($nota['path_arquivo']);
        clearstatcache(true, $caminho);
        if (is_link($caminho) || !is_file($caminho) || @filesize($caminho) !== (int) $nota['tamanho_bytes']
            || ($hash = @hash_file('sha256', $caminho)) === false || !hash_equals($nota['hash_sha256'], $hash))
        {
            throw new DomainException('O documento está indisponível ou diverge do arquivo recebido.');
        }
        if ($pdf)
        {
            $arquivo = @fopen($caminho, 'rb');
            if ($arquivo === false)
            {
                throw new DomainException('O documento da nota está indisponível.');
            }
            try
            {
                self::validarPdfPortal($arquivo);
            }
            finally
            {
                fclose($arquivo);
            }
        }
    }

    private static function caminhoDocumento(string $chave, bool $criar = false): string
    {
        if (preg_match('/\A[0-9a-f]{48}\z/', $chave))
        {
            return self::diretorioPrivado() . DIRECTORY_SEPARATOR . $chave;
        }
        if (!preg_match('~\Anotas_fiscais/[0-9]{4}/(?:0[1-9]|1[0-2])/[1-9][0-9]*/[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\.pdf\z~', $chave))
        {
            throw new DomainException('O documento da nota não está no armazenamento privado.');
        }
        $partes = explode('/', $chave);
        $nome = array_pop($partes);
        return self::subdiretorioPrivado($partes, $criar) . DIRECTORY_SEPARATOR . $nome;
    }

    private static function subdiretorioPrivado(array $partes, bool $criar): string
    {
        $pasta = self::diretorioPrivado($criar);
        foreach ($partes as $parte)
        {
            $pasta .= DIRECTORY_SEPARATOR . $parte;
            if ($criar && !is_dir($pasta))
            {
                @mkdir($pasta, 0700);
            }
            clearstatcache(true, $pasta);
            $real = realpath($pasta);
            if (is_link($pasta) || !is_dir($pasta) || !$real || !self::contidoEm($real, $pasta))
            {
                throw new RuntimeException('Armazenamento privado de notas indisponível.', self::ERRO_ARMAZENAMENTO);
            }
        }
        return $pasta;
    }

    private static function diretorioPrivado(bool $criar = false): string
    {
        $projeto = realpath(dirname(__DIR__, 2));
        $configurado = getenv('NF_NOTAS_STORAGE_DIR');
        $diretorio = $configurado ?: dirname($projeto) . DIRECTORY_SEPARATOR . basename($projeto) . '-nf-privado';
        $resolvido = realpath($diretorio);
        $pai = realpath(dirname($diretorio));
        $candidato = $resolvido ?: ($pai ? $pai . DIRECTORY_SEPARATOR . basename($diretorio) : '');
        $publico = realpath(($_SERVER['DOCUMENT_ROOT'] ?? '') ?: $projeto);
        if ($candidato === '' || self::contidoEm($candidato, $projeto) || ($publico && self::contidoEm($candidato, $publico)))
        {
            throw new RuntimeException('Configure um diretório privado de notas fora da área pública do sistema.', self::ERRO_ARMAZENAMENTO);
        }
        if (!$resolvido && $criar)
        {
            @mkdir($candidato, 0700);
            $resolvido = realpath($candidato);
        }
        if (!$resolvido || !is_dir($resolvido) || self::contidoEm($resolvido, $projeto)
            || ($publico && self::contidoEm($resolvido, $publico)))
        {
            throw new RuntimeException('Armazenamento privado de notas indisponível.', self::ERRO_ARMAZENAMENTO);
        }
        return $resolvido;
    }

    private static function contidoEm(string $caminho, string $base): bool
    {
        $caminho = rtrim(str_replace('\\', '/', $caminho), '/') . '/';
        $base = rtrim(str_replace('\\', '/', $base), '/') . '/';
        return DIRECTORY_SEPARATOR === '\\' ? stripos($caminho, $base) === 0 : strpos($caminho, $base) === 0;
    }

    private static function apresentarNota(array $nota): array
    {
        $campos = array_fill_keys(self::CAMPOS_NOTA, null);
        $resultado = array_intersect_key($nota, $campos) + $campos;
        foreach (['id', 'nf_cooperados_id', 'nf_competencias_id', 'cooperados_id',
                  'nf_notas_status_id', 'nf_nota_substituida_id', 'tamanho_bytes', 'system_users_id'] as $campo)
        {
            if ($resultado[$campo] !== null)
            {
                $resultado[$campo] = (int) $resultado[$campo];
            }
        }
        $resultado['status_codigo'] = self::STATUS_NOTAS[$resultado['nf_notas_status_id']] ?? null;
        return $resultado;
    }

    private static function bloquearObrigacaoDaNota(int $notaId): NfCooperados
    {
        $origem = self::consultar('SELECT nf_cooperados_id FROM nf_notas WHERE id = ?', [$notaId])[0] ?? null;
        if (!$origem)
        {
            throw new DomainException('Nota fiscal não encontrada.');
        }
        return self::bloquearObrigacao((int) $origem['nf_cooperados_id']);
    }

    private static function bloquearObrigacao(int $id, ?array $destinoPortal = null): NfCooperados
    {
        $origem = self::consultar('SELECT nf_competencias_id FROM nf_cooperados WHERE id = ?', [$id])[0] ?? null;
        if (!$origem)
        {
            throw new DomainException('Obrigação mensal não encontrada.');
        }
        // A mesma ordem do serviço de competências evita inversão dos bloqueios.
        $sufixo = self::sufixoBloqueio();
        $periodo = self::consultar(
            'SELECT id, competencia, nf_competencias_status_id FROM nf_competencias WHERE id = ?' . $sufixo,
            [$origem['nf_competencias_id']]
        )[0] ?? null;
        if (!$periodo)
        {
            throw new DomainException('Competência não encontrada.');
        }
        $linha = self::consultar('SELECT * FROM nf_cooperados WHERE id = ?' . $sufixo, [$id])[0] ?? null;
        if (!$linha || (int) $linha['nf_competencias_id'] !== (int) $origem['nf_competencias_id'])
        {
            throw new DomainException('A obrigação mudou de competência. Consulte novamente antes de continuar.');
        }
        if ($destinoPortal !== null)
        {
            self::exigirCompetenciaPortalAberta($periodo);
            self::exigirObrigacaoPortalAtiva((int) $linha['nf_cooperados_status_id']);
            if ((int) $periodo['id'] !== $destinoPortal['competencia_id'] || $periodo['competencia'] !== $destinoPortal['competencia']
                || (int) $linha['cooperados_id'] !== $destinoPortal['cooperado_id'])
            {
                throw new DomainException('OBRIGACAO_DIVERGENTE');
            }
        }
        $obrigacao = new NfCooperados;
        $obrigacao->fromArray($linha);
        return $obrigacao;
    }

    private static function exigirCompetenciaPortalAberta(?array $periodo): void
    {
        if ($periodo === null)
        {
            throw new DomainException('COMPETENCIA_INEXISTENTE');
        }
        if ((int) $periodo['nf_competencias_status_id'] !== NfStatus::COMPETENCIA_ABERTA)
        {
            throw new DomainException('COMPETENCIA_ENCERRADA');
        }
    }

    private static function exigirObrigacaoPortalAtiva(int $status): void
    {
        if ($status === NfStatus::OBRIGACAO_DISPENSADO)
        {
            throw new DomainException('OBRIGACAO_DISPENSADA');
        }
    }

    private static function bloquearNotas(int $obrigacaoId): array
    {
        $linhas = self::consultar(
            'SELECT * FROM nf_notas WHERE nf_cooperados_id = ? ORDER BY id' . self::sufixoBloqueio(),
            [$obrigacaoId]
        );
        return array_column($linhas, null, 'id');
    }

    private static function sufixoBloqueio(): string
    {
        return TTransaction::get()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
    }

    private static function consultar(string $sql, array $parametros): array
    {
        return self::comando($sql, $parametros)->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function comando(string $sql, array $parametros): PDOStatement
    {
        $consulta = TTransaction::get()->prepare($sql);
        $consulta->execute($parametros);
        return $consulta;
    }

    private static function executar(callable $acao)
    {
        if (TTransaction::getDatabase() === self::DATABASE)
        {
            return $acao();
        }
        TTransaction::open(self::DATABASE);
        try
        {
            $resultado = $acao();
            TTransaction::close();
            return $resultado;
        }
        catch (Throwable $erro)
        {
            if (TTransaction::get()->inTransaction())
            {
                TTransaction::rollback();
            }
            else
            {
                TTransaction::close();
            }
            throw $erro;
        }
    }

    private static function executarEscrita(callable $acao): void
    {
        if (TTransaction::getDatabase() !== self::DATABASE)
        {
            self::executar($acao);
            return;
        }
        $conexao = TTransaction::get();
        if (!$conexao->inTransaction())
        {
            throw new LogicException('A operação exige uma transação de escrita em databaserede.');
        }
        $ponto = 'nf_notas_' . bin2hex(random_bytes(8));
        $conexao->exec("SAVEPOINT {$ponto}");
        try
        {
            $acao();
            $conexao->exec("RELEASE SAVEPOINT {$ponto}");
        }
        catch (Throwable $erro)
        {
            if ($conexao->inTransaction())
            {
                $conexao->exec("ROLLBACK TO SAVEPOINT {$ponto}");
                $conexao->exec("RELEASE SAVEPOINT {$ponto}");
            }
            throw $erro;
        }
    }

    private static function historico(
        NfCooperados $obrigacao, ?int $notaId, int $usuario, string $acao, string $descricao,
        string $origem = NfCompetenciasService::ORIGEM_MANUAL
    ): void {
        $historico = new NfHistorico;
        $historico->nf_competencias_id = $obrigacao->nf_competencias_id;
        $historico->nf_cooperados_id = $obrigacao->id;
        $historico->nf_notas_id = $notaId;
        $historico->system_users_id = $usuario;
        $historico->acao = $acao;
        $historico->origem = $origem;
        $historico->descricao = $descricao;
        $historico->store();
    }

    private static function autorizar(?string $acao = null): int
    {
        if (!self::usuarioAutorizado($acao))
        {
            throw new DomainException('Usuário sem autorização para esta operação de notas fiscais.');
        }
        return (int) TSession::getValue('userid');
    }

    private static function justificativa(string $justificativa): string
    {
        $justificativa = trim($justificativa);
        if ($justificativa === '')
        {
            throw new DomainException('Informe a justificativa.');
        }
        return $justificativa;
    }
}
