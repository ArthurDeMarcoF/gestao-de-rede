<?php

/**
 * Acompanhamento, conferência e validação das notas fiscais dos cooperados
 * de uma competência. Regras de negócio ficam em NfCompetenciasService e
 * NfNotasService; esta tela só apresenta os dados e encaminha as ações.
 */
class NfCooperadosList extends TPage
{
    private const PAGINA = 20;
    private const SESSAO = 'NfCooperadosList_estado';
    private const DATABASE = 'databaserede';

    private const FORM_INCLUSAO = 'nf_cooperados_inclusao';
    private const FORM_DISPENSA = 'nf_cooperados_dispensa';
    private const FORM_APROVACAO = 'nf_cooperados_aprovacao';
    private const FORM_REJEICAO = 'nf_cooperados_rejeicao';
    private const FORM_SUBSTITUICAO = 'nf_cooperados_substituicao';
    private const FORM_CONCLUSAO = 'nf_cooperados_conclusao';
    private const FORM_REABERTURA = 'nf_cooperados_reabertura';

    // Ações desta tela controladas por permissão (system_program.actions).
    // Os nomes coincidem com os métodos que gravam, para que o engine também bloqueie.
    const PERMISSAO_INCLUIR = 'onIncluirCooperado';
    const PERMISSAO_DISPENSAR = 'onDispensarObrigacao';

    private const MESES = [
        1 => 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
        'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro',
    ];

    // código => [rótulo, rótulo do card, ícone, classe]
    private const SITUACOES = [
        NfCompetenciasService::OBRIGACAO_PENDENTE => ['Pendente', 'Pendentes', 'far:clock', 'pendente'],
        NfCompetenciasService::OBRIGACAO_ENTREGUE => ['Entregue', 'Entregues', 'fas:inbox', 'entregue'],
        NfCompetenciasService::OBRIGACAO_CONCLUIDO => ['Concluído', 'Concluídos', 'fas:check-circle', 'concluido'],
        NfCompetenciasService::OBRIGACAO_CORRECAO_NECESSARIA => ['Correção necessária', 'Correção necessária', 'fas:exclamation-triangle', 'correcao'],
        NfCompetenciasService::OBRIGACAO_DISPENSADO => ['Dispensado', 'Dispensados', 'fas:minus-circle', 'dispensado'],
    ];

    private const SITUACOES_NOTA = [
        NfStatus::NOTA_PENDENTE_VALIDACAO => ['Aguardando conferência', 'pendente'],
        NfStatus::NOTA_APROVADA => ['Aprovada', 'concluido'],
        NfStatus::NOTA_REJEITADA => ['Rejeitada', 'correcao'],
    ];

    private const COLUNAS = [
        'cooperado_nome' => 'Cooperado',
        'crm' => 'CRM',
        'situacao_nome' => 'Situação',
        'data_entrega' => 'Entrega',
        'notas' => 'Notas',
        'data_conclusao' => 'Conclusão',
    ];

    public function __construct($param = [])
    {
        parent::__construct();
        self::include_css('app/lib/include/css/nfCooperados.css');
        self::include_js('app/lib/include/js/nfCooperados.js');
    }

    /* =====================================================================
     * Navegação e filtros
     * ===================================================================*/

    public function onShow($param = [])
    {
        $competencia = (int) ($param['nf_competencias_id'] ?? 0);
        if ($competencia > 0)
        {
            // Nova competência: descarta os filtros da anterior.
            TSession::setValue(self::SESSAO, ['competencia' => $competencia]);
        }
        $this->onReload();
    }

    public function onFiltrar($param)
    {
        $estado = self::estado();
        $situacao = self::texto($param, 'situacao');
        TSession::setValue(self::SESSAO, array_replace($estado, [
            'competencia' => max(0, (int) self::texto($param, 'competencia')),
            'situacao' => isset(self::SITUACOES[$situacao]) ? $situacao : '',
            'busca' => mb_substr(self::texto($param, 'busca'), 0, 100),
            'offset' => 0,
        ]));
        $this->onReload();
    }

    public function onFiltrarSituacao($param)
    {
        $situacao = self::texto($param, 'situacao');
        TSession::setValue(self::SESSAO, array_replace(self::estado(), [
            'situacao' => isset(self::SITUACOES[$situacao]) ? $situacao : '',
            'offset' => 0,
        ]));
        $this->onReload();
    }

    public function onLimpar($param = [])
    {
        TSession::setValue(self::SESSAO, ['competencia' => self::estado()['competencia']]);
        $this->onReload();
    }

    public function onReload($param = [])
    {
        $tela = new TElement('section');
        $tela->class = 'nf-cooperados';
        $tela->{'aria-labelledby'} = 'nf-cooperados-titulo';
        parent::add($tela);

        $estado = self::estado();
        $ordem = self::texto($param, 'order');
        if (isset(self::COLUNAS[$ordem]))
        {
            $estado['order'] = $ordem;
            $estado['direction'] = ($param['direction'] ?? '') === 'desc' ? 'desc' : 'asc';
        }

        try
        {
            $dados = self::carregarDados($estado);
        }
        catch (Throwable $erro)
        {
            $this->montarCabecalho($tela, null);
            $tela->add(self::aviso(self::mensagemErro($erro), 'danger'));
            return;
        }

        $competencia = $dados['competencia'];
        $estado['competencia'] = $competencia ? $competencia['id'] : 0;
        $this->montarCabecalho($tela, $competencia);

        if (!$competencia)
        {
            TSession::setValue(self::SESSAO, $estado);
            $tela->add(self::aviso('Nenhuma competência cadastrada. Abra uma competência para acompanhar as entregas.', 'info'));
            return;
        }

        $tela->add(self::indicadores($competencia['totais'], $estado['situacao']));
        $tela->add(self::progressoGeral($competencia['totais']));
        $tela->add($this->criarFiltros($dados['competencias'], $estado));

        $linhas = $dados['linhas'];
        $total = count($linhas);
        $offset = (int) ($param['offset'] ?? $estado['offset']);
        $pagina = 1 + intdiv(min(max(0, $offset), max(0, $total - 1)), self::PAGINA);
        $estado['offset'] = ($pagina - 1) * self::PAGINA;
        TSession::setValue(self::SESSAO, $estado);

        $tela->add($this->criarListagem(array_slice($linhas, $estado['offset'], self::PAGINA), $total, $pagina, $estado, $competencia));
    }

    /**
     * Competências, competência selecionada e linhas já filtradas e ordenadas.
     * Usado pela listagem e pela exportação, para que ambas mostrem o mesmo conteúdo.
     */
    private static function carregarDados(array $estado): array
    {
        if (!NfNotasService::usuarioAutorizado())
        {
            throw new DomainException('Usuário sem autorização para acompanhar notas fiscais.');
        }

        $competencias = NfCompetenciasService::listarCompetencias();
        $competencia = self::selecionarCompetencia($competencias, (int) $estado['competencia']);
        if (!$competencia)
        {
            return ['competencias' => $competencias, 'competencia' => null, 'linhas' => []];
        }

        $obrigacoes = NfNotasService::listarObrigacoesPorCompetencia($competencia['id']);
        $notas = self::resumoNotas($competencia['id']);
        $codigos = array_flip(NfCompetenciasService::MAPA_STATUS[NfStatus::TABELA_OBRIGACAO]);
        $busca = mb_strtolower($estado['busca'], 'UTF-8');

        $linhas = [];
        foreach ($obrigacoes as $obrigacao)
        {
            $codigo = $codigos[(int) $obrigacao['nf_cooperados_status_id']] ?? '';
            if ($estado['situacao'] !== '' && $codigo !== $estado['situacao'])
            {
                continue;
            }
            if ($busca !== ''
                && mb_strpos(mb_strtolower((string) $obrigacao['cooperado_nome'], 'UTF-8'), $busca) === false
                && mb_strpos(mb_strtolower((string) $obrigacao['crm'], 'UTF-8'), $busca) === false)
            {
                continue;
            }
            $resumo = $notas[(int) $obrigacao['id']] ?? [];
            $linhas[] = (object) [
                'id' => (int) $obrigacao['id'],
                'cooperados_id' => (int) $obrigacao['cooperados_id'],
                'cooperado_nome' => (string) $obrigacao['cooperado_nome'],
                'crm' => (string) $obrigacao['crm'],
                'situacao' => $codigo,
                'situacao_nome' => self::SITUACOES[$codigo][0] ?? 'Desconhecida',
                'data_entrega' => (string) $obrigacao['data_entrega'],
                'data_conclusao' => (string) $obrigacao['data_conclusao'],
                'notas' => array_sum($resumo),
                'notas_por_situacao' => $resumo,
                'observacao' => (string) $obrigacao['observacao'],
                'acoes' => '',
            ];
        }

        $ordem = $estado['order'];
        $fator = $estado['direction'] === 'desc' ? -1 : 1;
        usort($linhas, static function ($a, $b) use ($ordem, $fator) {
            $comparacao = is_int($a->$ordem) ? $a->$ordem <=> $b->$ordem : strnatcasecmp($a->$ordem, $b->$ordem);
            return $fator * $comparacao ?: strnatcasecmp($a->cooperado_nome, $b->cooperado_nome);
        });

        return ['competencias' => $competencias, 'competencia' => $competencia, 'linhas' => $linhas];
    }

    /**
     * Competência informada; sem ela, a aberta mais recente ou a mais recente.
     */
    private static function selecionarCompetencia(array $competencias, int $id): ?array
    {
        foreach ($competencias as $competencia)
        {
            if ($competencia['id'] === $id)
            {
                return $competencia;
            }
        }
        foreach ($competencias as $competencia)
        {
            if ($competencia['aberta'])
            {
                return $competencia;
            }
        }
        return $competencias[0] ?? null;
    }

    /**
     * Quantidade de notas por obrigação e situação, em uma única consulta.
     *
     * @return array [obrigacao_id => [nf_notas_status_id => qtd]]
     */
    private static function resumoNotas(int $competenciaId): array
    {
        TTransaction::open(self::DATABASE);
        try
        {
            $consulta = TTransaction::get()->prepare(
                'SELECT n.nf_cooperados_id, n.nf_notas_status_id, COUNT(*) AS total
                   FROM nf_notas n JOIN nf_cooperados o ON o.id = n.nf_cooperados_id
                  WHERE o.nf_competencias_id = ?
                  GROUP BY n.nf_cooperados_id, n.nf_notas_status_id'
            );
            $consulta->execute([$competenciaId]);
            $resumo = [];
            foreach ($consulta->fetchAll(PDO::FETCH_ASSOC) as $linha)
            {
                $resumo[(int) $linha['nf_cooperados_id']][(int) $linha['nf_notas_status_id']] = (int) $linha['total'];
            }
            TTransaction::close();
            return $resumo;
        }
        catch (Throwable $erro)
        {
            TTransaction::rollback();
            throw $erro;
        }
    }

    /* =====================================================================
     * Montagem da tela
     * ===================================================================*/

    private function montarCabecalho(TElement $tela, ?array $competencia): void
    {
        $cabecalho = new TElement('header');
        $cabecalho->class = 'nf-cabecalho';
        $texto = new TElement('div');
        $titulo = new TElement('h1');
        $titulo->id = 'nf-cooperados-titulo';
        $titulo->add('Notas fiscais de cooperados');
        $texto->add($titulo);
        $subtitulo = new TElement('p');
        $subtitulo->add('Acompanhamento e conferência das entregas.');
        if ($competencia)
        {
            $subtitulo->add(' ');
            $subtitulo->add(TElement::tag('strong', self::escapar(self::formatarCompetencia($competencia['competencia']))));
            $subtitulo->add(' ');
            $subtitulo->add(self::chipCompetencia($competencia));
        }
        $texto->add($subtitulo);
        $cabecalho->add($texto);

        $acoes = new TElement('div');
        $acoes->class = 'nf-cabecalho-acoes';
        $voltar = new TActionLink('Voltar para competências', new TAction(['NfCompetenciasList', 'onShow']), null, null, null, 'fas:arrow-left');
        $voltar->addStyleClass('btn nf-botao-neutro');
        $acoes->add($voltar);

        if ($competencia)
        {
            $exportar = new TElement('a');
            $exportar->href = 'engine.php?' . http_build_query([
                'class' => self::class, 'method' => 'onExportarExcel', 'static' => 1,
            ]);
            $exportar->target = '_blank';
            $exportar->rel = 'noopener';
            $exportar->class = 'btn nf-botao-contorno';
            $exportar->add(new TImage('fas:file-excel'));
            $exportar->add(' Exportar Excel');
            $acoes->add($exportar);

            if ($competencia['aberta'] && NfNotasService::usuarioAutorizado(self::PERMISSAO_INCLUIR))
            {
                $incluir = new TActionLink('Incluir cooperado', self::acaoModal('onNovaInclusao', $competencia['id']), null, null, null, 'fas:user-plus');
                $incluir->addStyleClass('btn nf-botao-principal');
                $acoes->add($incluir);
            }
        }
        $cabecalho->add($acoes);
        $tela->add($cabecalho);
    }

    private static function indicadores(array $totais, string $ativa): TElement
    {
        $indicadores = new TElement('div');
        $indicadores->class = 'nf-indicadores';
        $indicadores->role = 'group';
        $indicadores->{'aria-label'} = 'Filtrar por situação';
        $indicadores->add(self::indicador('', 'Total de cooperados', $totais['total'], 'fas:users', 'total', $ativa === ''));
        foreach (self::SITUACOES as $codigo => [$rotulo, $rotuloCard, $icone, $classe])
        {
            $indicadores->add(self::indicador($codigo, $rotuloCard, $totais['por_status'][$codigo] ?? 0, $icone, $classe, $ativa === $codigo));
        }
        return $indicadores;
    }

    private static function indicador(string $situacao, string $rotulo, int $total, string $icone, string $classe, bool $ativo): TElement
    {
        $acao = new TAction([self::class, 'onFiltrarSituacao'], ['situacao' => $situacao]);
        $card = new TElement('a');
        $card->href = $acao->serialize();
        $card->generator = 'adianti';
        $card->role = 'button';
        $card->{'aria-pressed'} = $ativo ? 'true' : 'false';
        $card->title = $situacao === '' ? 'Mostrar todos os cooperados' : "Filtrar: {$rotulo}";
        $card->class = 'nf-indicador nf-indicador-' . $classe . ($ativo ? ' nf-indicador-ativo' : '');
        $texto = new TElement('div');
        $texto->add(TElement::tag('span', $rotulo, ['class' => 'nf-indicador-rotulo']));
        $texto->add(TElement::tag('strong', number_format($total, 0, ',', '.')));
        $card->add($texto);
        $imagem = new TImage($icone);
        $imagem->{'aria-hidden'} = 'true';
        $card->add(TElement::tag('span', $imagem, ['class' => 'nf-indicador-icone']));
        return $card;
    }

    private static function progressoGeral(array $totais): TElement
    {
        $percentual = (float) $totais['percentual_resolvido'];
        $bloco = new TElement('div');
        $bloco->class = 'nf-progresso-geral';

        $texto = new TElement('div');
        $texto->class = 'nf-progresso-texto';
        $texto->add(TElement::tag('strong', 'Obrigações resolvidas', ['id' => 'nf-progresso-rotulo']));
        $texto->add(TElement::tag('span',
            number_format($totais['resolvidas'], 0, ',', '.') . ' de ' . number_format($totais['total'], 0, ',', '.')
            . ' · ' . self::formatarPercentual($percentual)
        ));
        $bloco->add($texto);

        $barra = new TElement('progress');
        $barra->value = $percentual;
        $barra->max = 100;
        $barra->{'aria-labelledby'} = 'nf-progresso-rotulo';
        $bloco->add($barra);
        $bloco->add(TElement::tag('small', 'Considera obrigações concluídas e dispensadas.'));
        return $bloco;
    }

    private function criarFiltros(array $competencias, array $estado): BootstrapFormBuilder
    {
        $form = new BootstrapFormBuilder('nf_cooperados_filtros');
        $form->setProperty('class', 'nf-filtros');

        $opcoes = [];
        foreach ($competencias as $item)
        {
            $opcoes[$item['id']] = self::formatarCompetencia($item['competencia']) . ($item['aberta'] ? ' · Aberta' : ' · Encerrada');
        }
        $competencia = new TCombo('competencia');
        $competencia->addItems($opcoes);
        $competencia->setSize('100%');

        $situacoes = [];
        foreach (self::SITUACOES as $codigo => $dados)
        {
            $situacoes[$codigo] = $dados[0];
        }
        $situacao = self::combo('situacao', $situacoes, 'Todas as situações');

        $busca = new TEntry('busca');
        $busca->setMaxLength(100);
        $busca->setSize('100%');
        $busca->placeholder = 'Nome ou CRM';

        $linha = $form->addFields(
            [new TLabel('Competência'), $competencia],
            [new TLabel('Situação'), $situacao],
            [new TLabel('Cooperado'), $busca]
        );
        $linha->layout = ['col-sm-4', 'col-sm-4', 'col-sm-4'];
        $form->setData((object) [
            'competencia' => $estado['competencia'],
            'situacao' => $estado['situacao'],
            'busca' => $estado['busca'],
        ]);
        $form->addAction('Filtrar', new TAction([$this, 'onFiltrar']), 'fas:filter')->addStyleClass('nf-botao-contorno');
        $form->addActionLink('Limpar', new TAction([$this, 'onLimpar']), 'fas:times')->addStyleClass('nf-botao-neutro');
        return $form;
    }

    private function criarListagem(array $linhas, int $total, int $pagina, array $estado, array $competencia): TElement
    {
        $painel = new TElement('div');
        $painel->class = 'nf-listagem';
        $rolagem = new TElement('div');
        $rolagem->class = 'nf-tabela-rolagem';
        $rolagem->{'aria-label'} = 'Listagem de cooperados';
        $rolagem->tabindex = 0;

        $grade = new BootstrapDatagridWrapper(new TDataGrid);
        $grade->class = 'table table-hover nf-tabela';
        $grade->{'aria-label'} = 'Notas fiscais de cooperados';
        $grade->style = 'width:100%';
        $formatos = [
            'cooperado_nome' => static function ($valor, $linha) {
                $link = new TActionLink(self::escapar($valor), self::acaoModal('onNotas', $linha->id));
                $link->addStyleClass('nf-link-cooperado');
                return $link;
            },
            'crm' => static function ($valor) {
                return $valor !== '' ? self::escapar($valor) : '—';
            },
            'situacao_nome' => static function ($valor, $linha) {
                return self::chip($valor, self::SITUACOES[$linha->situacao][3] ?? '');
            },
            'data_entrega' => static function ($valor) {
                return self::formatarDataHora($valor);
            },
            'notas' => static function ($valor, $linha) {
                return self::resumoNotasLinha($linha->notas_por_situacao);
            },
            'data_conclusao' => static function ($valor) {
                return self::formatarDataHora($valor);
            },
        ];
        foreach (self::COLUNAS as $campo => $rotulo)
        {
            $alinhamento = in_array($campo, ['cooperado_nome', 'situacao_nome', 'notas'], true) ? 'left' : 'center';
            $coluna = new TDataGridColumn($campo, $rotulo, $alinhamento);
            $coluna->setAction(new TAction([$this, 'onReload'], ['order' => $campo, 'offset' => 0]));
            $coluna->setProperty('tabindex', 0);
            $coluna->setProperty('scope', 'col');
            if ($campo === $estado['order'])
            {
                $coluna->setProperty('aria-sort', $estado['direction'] === 'asc' ? 'ascending' : 'descending');
            }
            $coluna->setTransformer($formatos[$campo]);
            $grade->addColumn($coluna);
        }

        $permissoes = [
            'concluir' => NfNotasService::usuarioAutorizado(NfNotasService::PERMISSAO_CONCLUIR),
            'reabrir' => NfNotasService::usuarioAutorizado(NfNotasService::PERMISSAO_REABRIR),
            'dispensar' => $competencia['aberta'] && NfNotasService::usuarioAutorizado(self::PERMISSAO_DISPENSAR),
        ];
        $acoes = new TDataGridColumn('acoes', 'Ações', 'center', '136px');
        $acoes->setTransformer(static function ($valor, $linha) use ($permissoes) {
            $grupo = new TElement('div');
            $grupo->class = 'nf-acoes';
            $grupo->add(self::linkAcao('Conferir notas', 'fas:file-invoice', 'onNotas', $linha->id));
            if ($permissoes['concluir'] && $linha->situacao === NfCompetenciasService::OBRIGACAO_ENTREGUE)
            {
                $grupo->add(self::linkAcao('Concluir obrigação', 'fas:check-double', 'onConfirmarConclusao', $linha->id));
            }
            if ($permissoes['reabrir'] && $linha->situacao === NfCompetenciasService::OBRIGACAO_CONCLUIDO)
            {
                $grupo->add(self::linkAcao('Reabrir obrigação', 'fas:undo', 'onConfirmarReabertura', $linha->id));
            }
            if ($permissoes['dispensar'] && in_array($linha->situacao, NfCompetenciasService::OBRIGACOES_DISPENSAVEIS, true))
            {
                $grupo->add(self::linkAcao('Dispensar obrigação', 'fas:minus-circle', 'onConfirmarDispensa', $linha->id));
            }
            return $grupo;
        });
        $grade->addColumn($acoes);
        $grade->createModel();

        foreach ($linhas as $linha)
        {
            $grade->addItem($linha)->{'data-nf-obrigacao'} = $linha->id;
        }
        $rolagem->add($grade);
        $painel->add($rolagem);

        if (!$total)
        {
            $mensagem = $estado['situacao'] !== '' || $estado['busca'] !== ''
                ? 'Nenhum cooperado encontrado com os filtros aplicados.'
                : 'Nenhuma obrigação gerada para esta competência.';
            $painel->add(TElement::tag('p', $mensagem, ['class' => 'nf-lista-vazia']));
        }
        else
        {
            $navegacao = new TPageNavigation;
            $navegacao->setAction(new TAction([$this, 'onReload']));
            $navegacao->setCount($total);
            $navegacao->setLimit(self::PAGINA);
            $navegacao->enableCounters();
            $navegacao->setProperties([
                'order' => $estado['order'],
                'direction' => $estado['direction'],
                'page' => $pagina,
                'first_page' => 1 + 10 * intdiv($pagina - 1, 10),
            ]);
            $painel->add(TElement::tag('div', $navegacao, ['class' => 'nf-paginacao']));
        }
        return $painel;
    }

    private static function resumoNotasLinha(array $porSituacao): TElement
    {
        $resumo = new TElement('span');
        $resumo->class = 'nf-resumo-notas';
        $total = array_sum($porSituacao);
        if (!$total)
        {
            $resumo->add(TElement::tag('span', 'Nenhuma', ['class' => 'nf-texto-secundario']));
            return $resumo;
        }
        $resumo->add(TElement::tag('strong', (string) $total));
        foreach (self::SITUACOES_NOTA as $status => [$rotulo, $classe])
        {
            if (!empty($porSituacao[$status]))
            {
                $resumo->add(self::chip($porSituacao[$status] . ' ' . mb_strtolower($rotulo, 'UTF-8'), $classe));
            }
        }
        return $resumo;
    }

    /* =====================================================================
     * Conferência das notas
     * ===================================================================*/

    public static function onNotas($param)
    {
        try
        {
            $dados = self::obterObrigacao((int) ($param['id'] ?? 0));
            $obrigacao = $dados['obrigacao'];
            $notas = NfNotasService::listarNotasPorCooperado($obrigacao['cooperados_id'], $obrigacao['nf_competencias_id']);
            $historico = NfNotasService::consultarHistorico($obrigacao['nf_competencias_id'], $obrigacao['id']);

            $form = self::formModal('nf_cooperados_notas', 'Fechar');
            $form->addContent([self::resumoObrigacao($dados)]);
            $form->addContent([TElement::tag('h2', 'Notas recebidas', ['class' => 'nf-modal-secao'])]);
            $form->addContent([self::tabelaNotas($notas)]);
            $form->addContent([TElement::tag('h2', 'Histórico', ['class' => 'nf-modal-secao'])]);
            $form->addContent([self::listaHistorico($historico)]);
            self::mostrarModal('Notas de ' . $dados['cooperado_nome'], $form, 900);
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
    }

    private static function tabelaNotas(array $notas): TElement
    {
        if (!$notas)
        {
            return TElement::tag('p', 'Nenhuma nota recebida para esta obrigação.', ['class' => 'nf-lista-vazia']);
        }

        $podeAprovar = NfNotasService::usuarioAutorizado(NfNotasService::PERMISSAO_APROVAR);
        $podeRejeitar = NfNotasService::usuarioAutorizado(NfNotasService::PERMISSAO_REJEITAR);
        $podeVincular = NfNotasService::usuarioAutorizado(NfNotasService::PERMISSAO_SUBSTITUIR);

        // Rejeitadas ainda sem substituta podem receber vínculo.
        $substituidas = array_filter(array_column($notas, 'nf_nota_substituida_id'));
        $rejeitadasLivres = array_filter($notas, static function ($nota) use ($substituidas) {
            return $nota['nf_notas_status_id'] === NfStatus::NOTA_REJEITADA && !in_array($nota['id'], $substituidas, true);
        });

        $rolagem = new TElement('div');
        $rolagem->class = 'nf-tabela-rolagem';
        $tabela = new TElement('table');
        $tabela->class = 'table nf-tabela nf-tabela-notas';
        $cabecalho = new TElement('tr');
        foreach (['Nota', 'Protocolo', 'Enviada em', 'Recebida em', 'Situação', 'Observação', 'Ações'] as $titulo)
        {
            $cabecalho->add(TElement::tag('th', $titulo, ['scope' => 'col']));
        }
        $tabela->add(TElement::tag('thead', $cabecalho));
        $corpo = new TElement('tbody');

        foreach ($notas as $nota)
        {
            [$rotulo, $classe] = self::SITUACOES_NOTA[$nota['nf_notas_status_id']] ?? ['Desconhecida', ''];
            $numero = new TElement('div');
            $numero->add(TElement::tag('strong', self::escapar((string) $nota['numero_nf'])));
            if ($nota['nf_nota_substituida_id'])
            {
                $numero->add(TElement::tag('small', 'Substitui a nota #' . (int) $nota['nf_nota_substituida_id'], ['class' => 'nf-texto-secundario']));
            }

            $acoes = new TElement('div');
            $acoes->class = 'nf-acoes';
            $acoes->add(self::linkDocumento('Visualizar documento', 'fas:eye', $nota['id'], false));
            $acoes->add(self::linkDocumento('Baixar documento', 'fas:download', $nota['id'], true));
            if ($nota['nf_notas_status_id'] === NfStatus::NOTA_PENDENTE_VALIDACAO)
            {
                if ($podeAprovar)
                {
                    $acoes->add(self::linkAcao('Aprovar nota', 'fas:check', 'onConfirmarAprovacao', $nota['id']));
                }
                if ($podeRejeitar)
                {
                    $acoes->add(self::linkAcao('Rejeitar nota', 'fas:times', 'onConfirmarRejeicao', $nota['id']));
                }
                if ($podeVincular && !$nota['nf_nota_substituida_id'] && $rejeitadasLivres)
                {
                    $acoes->add(self::linkAcao('Vincular como substituta', 'fas:link', 'onConfirmarSubstituicao', $nota['id']));
                }
            }

            $linha = new TElement('tr');
            $linha->add(TElement::tag('td', $numero));
            $linha->add(TElement::tag('td', self::escapar((string) $nota['protocolo_portal'])));
            $linha->add(TElement::tag('td', self::formatarDataHora((string) $nota['data_envio'])));
            $linha->add(TElement::tag('td', self::formatarDataHora((string) $nota['data_recebimento'])));
            $linha->add(TElement::tag('td', self::chip($rotulo, $classe)));
            $linha->add(TElement::tag('td', $nota['observacao'] !== null && $nota['observacao'] !== '' ? self::escapar($nota['observacao']) : '—', ['class' => 'nf-observacao']));
            $linha->add(TElement::tag('td', $acoes));
            $corpo->add($linha);
        }
        $tabela->add($corpo);
        $rolagem->add($tabela);
        return $rolagem;
    }

    private static function listaHistorico(array $historico): TElement
    {
        if (!$historico)
        {
            return TElement::tag('p', 'Nenhuma movimentação registrada.', ['class' => 'nf-lista-vazia']);
        }

        $usuarios = self::nomesUsuarios(array_column($historico, 'system_users_id'));
        $lista = new TElement('ol');
        $lista->class = 'nf-historico';
        foreach ($historico as $item)
        {
            $usuarioId = (int) $item['system_users_id'];
            $usuario = $usuarioId > 0 ? ($usuarios[$usuarioId] ?? "Usuário #{$usuarioId}") : 'Sistema';
            $meta = self::formatarDataHora((string) $item['data_criacao']) . ' · ' . self::escapar($usuario)
                . ' · ' . self::escapar((string) $item['origem']);
            $linha = new TElement('li');
            $linha->add(TElement::tag('span', $meta, ['class' => 'nf-texto-secundario']));
            $linha->add(TElement::tag('strong', self::escapar(self::rotuloAcao((string) $item['acao']))));
            $linha->add(TElement::tag('p', self::escapar((string) $item['descricao'])));
            $lista->add($linha);
        }
        return $lista;
    }

    public static function onConfirmarAprovacao($param)
    {
        self::abrirFormularioNota($param, self::FORM_APROVACAO, NfNotasService::PERMISSAO_APROVAR,
            'Aprovar nota', 'Observação (opcional)', 'Confirmar aprovação', 'onAprovarNota', 'fas:check');
    }

    public static function onAprovarNota($param = [])
    {
        self::executarAcao(self::FORM_APROVACAO, NfNotasService::PERMISSAO_APROVAR, static function () {
            NfNotasService::aprovarNota((int) self::texto($_POST, 'id'), self::texto($_POST, 'texto'));
            return 'Nota aprovada.';
        });
    }

    public static function onConfirmarRejeicao($param)
    {
        self::abrirFormularioNota($param, self::FORM_REJEICAO, NfNotasService::PERMISSAO_REJEITAR,
            'Rejeitar nota', 'Justificativa da rejeição', 'Confirmar rejeição', 'onRejeitarNota', 'fas:times');
    }

    public static function onRejeitarNota($param = [])
    {
        self::executarAcao(self::FORM_REJEICAO, NfNotasService::PERMISSAO_REJEITAR, static function () {
            NfNotasService::rejeitarNota((int) self::texto($_POST, 'id'), self::texto($_POST, 'texto'));
            return 'Nota rejeitada. A obrigação foi marcada para correção.';
        });
    }

    public static function onConfirmarSubstituicao($param)
    {
        try
        {
            self::exigirPermissao(NfNotasService::PERMISSAO_SUBSTITUIR);
            $nota = self::obterNota((int) ($param['id'] ?? 0));
            $notas = NfNotasService::listarNotasPorCooperado($nota['cooperados_id'], $nota['nf_competencias_id']);
            $substituidas = array_filter(array_column($notas, 'nf_nota_substituida_id'));

            $opcoes = [];
            foreach ($notas as $item)
            {
                if ($item['nf_notas_status_id'] === NfStatus::NOTA_REJEITADA && !in_array($item['id'], $substituidas, true))
                {
                    $opcoes[$item['id']] = 'Nota ' . $item['numero_nf'] . ' · protocolo ' . $item['protocolo_portal'];
                }
            }
            if (!$opcoes)
            {
                throw new DomainException('Não há nota rejeitada disponível para substituição.');
            }

            $form = self::formModal(self::FORM_SUBSTITUICAO);
            self::campoOculto($form, 'id', $nota['id']);
            $form->addContent([self::aviso('A nota ' . $nota['numero_nf'] . ' passará a substituir a nota rejeitada selecionada.', 'info')]);
            $form->addFields([new TLabel('Nota rejeitada'), self::combo('rejeitada', $opcoes, 'Selecione')]);
            self::acaoFormulario($form, 'Vincular', 'onVincularSubstituta', 'fas:link');
            self::mostrarModal('Vincular nota substituta', $form);
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
    }

    public static function onVincularSubstituta($param = [])
    {
        self::executarAcao(self::FORM_SUBSTITUICAO, NfNotasService::PERMISSAO_SUBSTITUIR, static function () {
            $rejeitada = (int) self::texto($_POST, 'rejeitada');
            if ($rejeitada <= 0)
            {
                throw new DomainException('Selecione a nota rejeitada.');
            }
            NfNotasService::vincularNotaSubstituta((int) self::texto($_POST, 'id'), $rejeitada);
            return 'Nota substituta vinculada.';
        });
    }

    /* =====================================================================
     * Ações sobre a obrigação
     * ===================================================================*/

    public static function onConfirmarConclusao($param)
    {
        try
        {
            self::exigirPermissao(NfNotasService::PERMISSAO_CONCLUIR);
            $dados = self::obterObrigacao((int) ($param['id'] ?? 0));
            $form = self::formModal(self::FORM_CONCLUSAO);
            self::campoOculto($form, 'id', $dados['obrigacao']['id']);
            $form->addContent([self::resumoObrigacao($dados)]);
            $confirmacao = new TCheckGroup('documentacao_completa');
            $confirmacao->addItems(['S' => 'Confirmo que a documentação exigida foi conferida e está completa.']);
            $form->addFields([$confirmacao]);
            self::acaoFormulario($form, 'Concluir obrigação', 'onConcluirObrigacao', 'fas:check-double');
            self::mostrarModal('Concluir obrigação', $form);
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
    }

    public static function onConcluirObrigacao($param = [])
    {
        self::executarAcao(self::FORM_CONCLUSAO, NfNotasService::PERMISSAO_CONCLUIR, static function () {
            $marcado = in_array('S', (array) ($_POST['documentacao_completa'] ?? []), true);
            NfNotasService::concluirObrigacao((int) self::texto($_POST, 'id'), $marcado);
            return 'Obrigação concluída.';
        });
    }

    public static function onConfirmarReabertura($param)
    {
        self::abrirFormularioObrigacao($param, self::FORM_REABERTURA, NfNotasService::PERMISSAO_REABRIR,
            'Reabrir obrigação', 'Justificativa da reabertura', 'Confirmar reabertura', 'onReabrirObrigacao', 'fas:undo');
    }

    public static function onReabrirObrigacao($param = [])
    {
        self::executarAcao(self::FORM_REABERTURA, NfNotasService::PERMISSAO_REABRIR, static function () {
            NfNotasService::reabrirObrigacao((int) self::texto($_POST, 'id'), self::texto($_POST, 'texto'));
            return 'Obrigação reaberta para nova conferência.';
        });
    }

    public static function onConfirmarDispensa($param)
    {
        self::abrirFormularioObrigacao($param, self::FORM_DISPENSA, self::PERMISSAO_DISPENSAR,
            'Dispensar obrigação', 'Justificativa da dispensa', 'Confirmar dispensa', 'onDispensarObrigacao', 'fas:minus-circle');
    }

    public static function onDispensarObrigacao($param = [])
    {
        self::executarAcao(self::FORM_DISPENSA, self::PERMISSAO_DISPENSAR, static function () {
            NfCompetenciasService::dispensarObrigacao((int) self::texto($_POST, 'id'), self::texto($_POST, 'texto'));
            return 'Obrigação dispensada.';
        });
    }

    public static function onNovaInclusao($param)
    {
        try
        {
            self::exigirPermissao(self::PERMISSAO_INCLUIR);
            $competencia = NfCompetenciasService::obterCompetencia((int) ($param['id'] ?? 0));
            if (!$competencia['aberta'])
            {
                throw new DomainException('A competência não está aberta.');
            }

            $opcoes = [];
            foreach (self::cooperadosDisponiveis($competencia['id']) as $cooperado)
            {
                $rotulo = $cooperado['nome'] . ($cooperado['crm'] ? ' · CRM ' . $cooperado['crm'] : '');
                if ($cooperado['flg_obrigatorio_nf'] !== 'S')
                {
                    $rotulo .= ' (obrigatoriedade não confirmada)';
                }
                $opcoes[$cooperado['id']] = $rotulo;
            }
            if (!$opcoes)
            {
                throw new DomainException('Todos os cooperados ativos já possuem obrigação nesta competência.');
            }

            $form = self::formModal(self::FORM_INCLUSAO);
            self::campoOculto($form, 'competencia', $competencia['id']);
            $cooperado = self::combo('cooperado', $opcoes, 'Selecione');
            $cooperado->enableSearch();
            $form->addFields([new TLabel('Cooperado ativo'), $cooperado]);
            $form->addFields([new TLabel('Justificativa'), self::area('justificativa')]);
            $form->addContent([self::aviso('A justificativa é obrigatória para cooperados sem obrigatoriedade de nota fiscal confirmada.', 'info')]);
            self::acaoFormulario($form, 'Incluir cooperado', 'onIncluirCooperado', 'fas:user-plus');
            self::mostrarModal('Incluir cooperado em ' . self::formatarCompetencia($competencia['competencia']), $form);
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
    }

    public static function onIncluirCooperado($param = [])
    {
        self::executarAcao(self::FORM_INCLUSAO, self::PERMISSAO_INCLUIR, static function () {
            $cooperado = (int) self::texto($_POST, 'cooperado');
            if ($cooperado <= 0)
            {
                throw new DomainException('Selecione o cooperado.');
            }
            NfCompetenciasService::incluirCooperado((int) self::texto($_POST, 'competencia'), $cooperado, self::texto($_POST, 'justificativa'));
            return 'Cooperado incluído na competência.';
        });
    }

    private static function cooperadosDisponiveis(int $competenciaId): array
    {
        TTransaction::open(self::DATABASE);
        try
        {
            $consulta = TTransaction::get()->prepare(
                "SELECT c.id, c.nome, c.crm, c.flg_obrigatorio_nf
                   FROM cooperados c
                  WHERE c.ativo = 'S'
                    AND NOT EXISTS (SELECT 1 FROM nf_cooperados o
                                     WHERE o.nf_competencias_id = ? AND o.cooperados_id = c.id)
                  ORDER BY c.nome"
            );
            $consulta->execute([$competenciaId]);
            $cooperados = $consulta->fetchAll(PDO::FETCH_ASSOC);
            TTransaction::close();
            return $cooperados;
        }
        catch (Throwable $erro)
        {
            TTransaction::rollback();
            throw $erro;
        }
    }

    /* =====================================================================
     * Exportação
     * ===================================================================*/

    /**
     * Gera o .xlsx da listagem com os filtros atuais da sessão e envia para
     * download. Chamado por link direto (engine.php, static=1).
     */
    public static function onExportarExcel($param = [])
    {
        $arquivo = null;
        try
        {
            $estado = self::estado();
            $dados = self::carregarDados($estado);
            if (!$dados['competencia'])
            {
                throw new DomainException('Nenhuma competência selecionada.');
            }
            if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class))
            {
                throw new RuntimeException('A biblioteca de geração de planilhas não está disponível.');
            }

            $arquivo = tempnam(sys_get_temp_dir(), 'nfcoop');
            if ($arquivo === false)
            {
                throw new RuntimeException('Não foi possível preparar o arquivo Excel.');
            }
            self::gerarPlanilha($dados, $estado, $arquivo);

            $competencia = $dados['competencia']['competencia'];
            $nome = 'notas-fiscais-cooperados-' . substr($competencia, 0, 7) . '.xlsx';
            while (ob_get_level() > 0)
            {
                ob_end_clean();
            }
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $nome . '"');
            header('Content-Length: ' . filesize($arquivo));
            header('Cache-Control: private, no-store, no-cache, must-revalidate');
            header('X-Content-Type-Options: nosniff');
            readfile($arquivo);
            unlink($arquivo);
            exit;
        }
        catch (Throwable $erro)
        {
            if ($arquivo && is_file($arquivo))
            {
                unlink($arquivo);
            }
            while (ob_get_level() > 0)
            {
                ob_end_clean();
            }
            http_response_code($erro instanceof DomainException ? 400 : 500);
            header('Content-Type: text/html; charset=UTF-8');
            header('Cache-Control: private, no-store');
            echo '<!DOCTYPE html><html lang="pt-BR"><meta charset="utf-8"><title>Exportação</title>'
                . '<p style="font-family:sans-serif">' . self::escapar(self::mensagemErro($erro)) . '</p></html>';
            exit;
        }
    }

    /**
     * Envia o documento armazenado de uma nota para visualização (inline, só
     * PDF) ou download. Chamado por link direto (engine.php, static=1).
     */
    public static function onDocumento($param = [])
    {
        try
        {
            $documento = NfNotasService::documentoNota((int) ($param['id'] ?? 0));
            $inline = $documento['pdf'] && ($param['download'] ?? '') !== '1';
            while (ob_get_level() > 0)
            {
                ob_end_clean();
            }
            header('Content-Type: ' . ($documento['pdf'] ? 'application/pdf' : 'application/octet-stream'));
            header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $documento['nome'] . '"');
            header('Content-Length: ' . $documento['tamanho']);
            header('Cache-Control: private, no-store, no-cache, must-revalidate');
            header('X-Content-Type-Options: nosniff');
            header("Content-Security-Policy: default-src 'none'; sandbox");
            readfile($documento['caminho']);
            exit;
        }
        catch (Throwable $erro)
        {
            while (ob_get_level() > 0)
            {
                ob_end_clean();
            }
            http_response_code($erro instanceof DomainException ? 404 : 500);
            header('Content-Type: text/html; charset=UTF-8');
            header('Cache-Control: private, no-store');
            echo '<!DOCTYPE html><html lang="pt-BR"><meta charset="utf-8"><title>Documento</title>'
                . '<p style="font-family:sans-serif">' . self::escapar(self::mensagemErro($erro)) . '</p></html>';
            exit;
        }
    }

    private static function linkDocumento(string $rotulo, string $icone, int $notaId, bool $download): TElement
    {
        $link = new TElement('a');
        $link->href = 'engine.php?' . http_build_query(array_filter([
            'class' => self::class, 'method' => 'onDocumento', 'static' => 1, 'id' => $notaId, 'download' => $download ? 1 : null,
        ]));
        $link->target = '_blank';
        $link->rel = 'noopener';
        $link->title = $rotulo;
        $link->{'aria-label'} = $rotulo;
        $link->class = 'nf-acao';
        $imagem = new TImage($icone);
        $imagem->{'aria-hidden'} = 'true';
        $link->add($imagem);
        return $link;
    }

    private static function gerarPlanilha(array $dados, array $estado, string $arquivo): void
    {
        $tipo = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING;
        $verde = '004E4C';
        $verdeSuave = 'E8F4EF';
        $borda = 'DCE5E4';

        $planilha = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        try
        {
            $aba = $planilha->getActiveSheet();
            $aba->setTitle('Notas fiscais');
            $aba->setShowGridlines(false);
            $planilha->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

            $titulos = ['Cooperado', 'CRM', 'Situação', 'Entrega', 'Conclusão', 'Notas', 'Aguardando conferência', 'Aprovadas', 'Rejeitadas', 'Observação'];
            $ultima = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($titulos));
            $competencia = $dados['competencia'];
            $totais = $competencia['totais'];

            $aba->mergeCells("A1:{$ultima}1");
            $aba->setCellValueExplicit('A1', 'Notas fiscais de cooperados · ' . self::formatarCompetencia($competencia['competencia']), $tipo);
            $aba->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB($verde);

            $resumo = ['Total de cooperados: ' . $totais['total']];
            foreach (self::SITUACOES as $codigo => $situacao)
            {
                $resumo[] = $situacao[1] . ': ' . ($totais['por_status'][$codigo] ?? 0);
            }
            $resumo[] = 'Resolvidas: ' . self::formatarPercentual((float) $totais['percentual_resolvido']);
            $aba->mergeCells("A2:{$ultima}2");
            $aba->setCellValueExplicit('A2', implode(' · ', $resumo), $tipo);

            $filtros = [];
            if ($estado['situacao'] !== '')
            {
                $filtros[] = 'Situação: ' . self::SITUACOES[$estado['situacao']][0];
            }
            if ($estado['busca'] !== '')
            {
                $filtros[] = 'Cooperado: ' . $estado['busca'];
            }
            $aba->mergeCells("A3:{$ultima}3");
            $aba->setCellValueExplicit('A3', 'Filtros: ' . ($filtros ? implode(' · ', $filtros) : 'nenhum'), $tipo);
            $aba->getStyle('A2:A3')->getFont()->getColor()->setRGB('536568');

            $linha = 5;
            foreach ($titulos as $indice => $titulo)
            {
                $aba->setCellValueExplicit(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($indice + 1) . $linha, $titulo, $tipo);
            }
            $aba->getStyle("A{$linha}:{$ultima}{$linha}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => $verde]],
                'alignment' => ['vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER, 'wrapText' => true],
            ]);
            $aba->setAutoFilter("A{$linha}:{$ultima}{$linha}");
            $aba->freezePane('A' . ($linha + 1));

            foreach ($dados['linhas'] as $registro)
            {
                $linha++;
                $porSituacao = $registro->notas_por_situacao;
                // Textos explícitos como string: impede que nomes iniciados por "=" virem fórmulas.
                $valores = [
                    $registro->cooperado_nome,
                    $registro->crm,
                    $registro->situacao_nome,
                    self::formatarDataHora($registro->data_entrega, ''),
                    self::formatarDataHora($registro->data_conclusao, ''),
                ];
                foreach ($valores as $indice => $valor)
                {
                    $aba->setCellValueExplicit(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($indice + 1) . $linha, (string) $valor, $tipo);
                }
                $aba->setCellValue("F{$linha}", $registro->notas);
                $aba->setCellValue("G{$linha}", $porSituacao[NfStatus::NOTA_PENDENTE_VALIDACAO] ?? 0);
                $aba->setCellValue("H{$linha}", $porSituacao[NfStatus::NOTA_APROVADA] ?? 0);
                $aba->setCellValue("I{$linha}", $porSituacao[NfStatus::NOTA_REJEITADA] ?? 0);
                $aba->setCellValueExplicit("J{$linha}", $registro->observacao, $tipo);
                if ($linha % 2 === 0)
                {
                    $aba->getStyle("A{$linha}:{$ultima}{$linha}")->getFill()
                        ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB($verdeSuave);
                }
            }

            if ($linha > 5)
            {
                $aba->getStyle("A5:{$ultima}{$linha}")->getBorders()->getAllBorders()
                    ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN)->getColor()->setRGB($borda);
                $aba->getStyle("J6:J{$linha}")->getAlignment()->setWrapText(true);
            }
            foreach ([38, 12, 22, 17, 17, 9, 14, 11, 11, 50] as $indice => $largura)
            {
                $aba->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($indice + 1))->setWidth($largura);
            }

            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($planilha))->save($arquivo);
        }
        finally
        {
            $planilha->disconnectWorksheets();
        }
    }

    /* =====================================================================
     * Apoio às ações
     * ===================================================================*/

    private static function abrirFormularioNota(array $param, string $nomeForm, string $permissao, string $titulo,
                                                string $rotuloTexto, string $rotuloBotao, string $metodo, string $icone): void
    {
        try
        {
            self::exigirPermissao($permissao);
            $nota = self::obterNota((int) ($param['id'] ?? 0));
            if ($nota['nf_notas_status_id'] !== NfStatus::NOTA_PENDENTE_VALIDACAO)
            {
                throw new DomainException('Somente uma nota aguardando conferência pode ser aprovada ou rejeitada.');
            }
            $form = self::formModal($nomeForm);
            self::campoOculto($form, 'id', $nota['id']);
            $form->addContent([self::aviso(
                'Nota ' . $nota['numero_nf'] . ' · protocolo ' . $nota['protocolo_portal']
                . ' · enviada em ' . self::formatarDataHora((string) $nota['data_envio']), 'info'
            )]);
            $form->addFields([new TLabel($rotuloTexto), self::area('texto')]);
            self::acaoFormulario($form, $rotuloBotao, $metodo, $icone);
            self::mostrarModal($titulo, $form);
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
    }

    private static function abrirFormularioObrigacao(array $param, string $nomeForm, string $permissao, string $titulo,
                                                     string $rotuloTexto, string $rotuloBotao, string $metodo, string $icone): void
    {
        try
        {
            self::exigirPermissao($permissao);
            $dados = self::obterObrigacao((int) ($param['id'] ?? 0));
            $form = self::formModal($nomeForm);
            self::campoOculto($form, 'id', $dados['obrigacao']['id']);
            $form->addContent([self::resumoObrigacao($dados)]);
            $form->addFields([new TLabel($rotuloTexto), self::area('texto')]);
            self::acaoFormulario($form, $rotuloBotao, $metodo, $icone);
            self::mostrarModal($titulo, $form);
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
    }

    /**
     * Valida permissão e CSRF, executa a ação e recarrega a listagem.
     */
    private static function executarAcao(string $formulario, string $permissao, callable $acao): void
    {
        try
        {
            self::exigirPermissao($permissao);
            self::validarEnvio($formulario);
            $mensagem = $acao();
            TSession::setValue('csrf_token_' . $formulario, null);
            TWindow::closeAll();
            TToast::show('success', $mensagem, 'topRight', 'fas:check');
            TApplication::loadPage(self::class, 'onReload');
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
    }

    private static function obterObrigacao(int $id): array
    {
        if (!NfNotasService::usuarioAutorizado())
        {
            throw new DomainException('Usuário sem autorização para acompanhar notas fiscais.');
        }
        TTransaction::open(self::DATABASE);
        try
        {
            $obrigacao = NfCooperados::find($id);
            if (!$obrigacao)
            {
                throw new DomainException('Obrigação não encontrada.');
            }
            $cooperado = Cooperados::find($obrigacao->cooperados_id);
            $codigos = array_flip(NfCompetenciasService::MAPA_STATUS[NfStatus::TABELA_OBRIGACAO]);
            $codigo = $codigos[(int) $obrigacao->nf_cooperados_status_id] ?? '';
            $dados = [
                'obrigacao' => [
                    'id' => (int) $obrigacao->id,
                    'cooperados_id' => (int) $obrigacao->cooperados_id,
                    'nf_competencias_id' => (int) $obrigacao->nf_competencias_id,
                    'data_entrega' => (string) $obrigacao->data_entrega,
                    'data_conclusao' => (string) $obrigacao->data_conclusao,
                    'observacao' => (string) $obrigacao->observacao,
                ],
                'situacao' => $codigo,
                'cooperado_nome' => $cooperado ? (string) $cooperado->nome : 'Cooperado #' . (int) $obrigacao->cooperados_id,
                'crm' => $cooperado ? (string) $cooperado->crm : '',
            ];
            TTransaction::close();
            return $dados;
        }
        catch (Throwable $erro)
        {
            TTransaction::rollback();
            throw $erro;
        }
    }

    private static function obterNota(int $id): array
    {
        if (!NfNotasService::usuarioAutorizado())
        {
            throw new DomainException('Usuário sem autorização para acompanhar notas fiscais.');
        }
        TTransaction::open(self::DATABASE);
        try
        {
            $nota = NfNotas::find($id);
            $obrigacao = $nota ? NfCooperados::find($nota->nf_cooperados_id) : null;
            if (!$nota || !$obrigacao)
            {
                throw new DomainException('Nota fiscal não encontrada.');
            }
            $dados = [
                'id' => (int) $nota->id,
                'nf_notas_status_id' => (int) $nota->nf_notas_status_id,
                'numero_nf' => (string) $nota->numero_nf,
                'protocolo_portal' => (string) $nota->protocolo_portal,
                'data_envio' => (string) $nota->data_envio,
                'cooperados_id' => (int) $obrigacao->cooperados_id,
                'nf_competencias_id' => (int) $obrigacao->nf_competencias_id,
            ];
            TTransaction::close();
            return $dados;
        }
        catch (Throwable $erro)
        {
            TTransaction::rollback();
            throw $erro;
        }
    }

    /**
     * Nomes dos usuários pela conexão permission, onde ficam os usuários reais
     * (databaserede.system_users é vazia). TTransaction empilha conexões, então
     * a transação de databaserede eventualmente aberta não é afetada.
     */
    private static function nomesUsuarios(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids)
        {
            return [];
        }
        TTransaction::open('permission');
        try
        {
            $nomes = SystemUsers::where('id', 'IN', $ids)->getIndexedArray('id', 'name');
            TTransaction::close();
            return $nomes;
        }
        catch (Throwable $erro)
        {
            TTransaction::rollback();
            return [];
        }
    }

    private static function resumoObrigacao(array $dados): TElement
    {
        $obrigacao = $dados['obrigacao'];
        $valores = [
            'Cooperado' => $dados['cooperado_nome'],
            'CRM' => $dados['crm'],
            'Entrega' => $obrigacao['data_entrega'] !== '' ? self::formatarDataHora($obrigacao['data_entrega']) : null,
            'Conclusão' => $obrigacao['data_conclusao'] !== '' ? self::formatarDataHora($obrigacao['data_conclusao']) : null,
            'Observação' => $obrigacao['observacao'],
        ];
        $lista = new TElement('dl');
        $lista->class = 'nf-resumo';
        foreach ($valores as $rotulo => $valor)
        {
            if ($valor !== null && $valor !== '')
            {
                $lista->add(TElement::tag('dt', $rotulo));
                $lista->add(TElement::tag('dd', self::escapar($valor)));
            }
        }
        $lista->add(TElement::tag('dt', 'Situação'));
        $situacao = self::SITUACOES[$dados['situacao']] ?? ['Desconhecida', '', '', ''];
        $lista->add(TElement::tag('dd', self::chip($situacao[0], $situacao[3])));
        return $lista;
    }

    /* =====================================================================
     * Componentes e utilitários
     * ===================================================================*/

    private static function estado(): array
    {
        $estado = (array) (TSession::getValue(self::SESSAO) ?: []);
        return $estado + [
            'competencia' => 0, 'situacao' => '', 'busca' => '',
            'order' => 'cooperado_nome', 'direction' => 'asc', 'offset' => 0,
        ];
    }

    private static function formModal(string $nome, string $fechar = 'Cancelar'): BootstrapFormBuilder
    {
        $form = new BootstrapFormBuilder($nome);
        $form->setProperty('class', 'nf-form-modal');
        $botao = $form->addButton($fechar, '$(this).closest(".ui-dialog-content").dialog("close")', 'fas:times');
        $botao->setTagName('button');
        $botao->setProperty('type', 'button');
        $botao->addStyleClass('nf-botao-neutro');
        return $form;
    }

    private static function acaoFormulario(BootstrapFormBuilder $form, string $rotulo, string $metodo, string $icone): void
    {
        $form->enableCSRFProtection();
        $form->addAction($rotulo, self::acaoModal($metodo), $icone)->addStyleClass('nf-botao-principal');
    }

    private static function mostrarModal(string $titulo, BootstrapFormBuilder $form, int $largura = 620): void
    {
        $janela = TWindow::create(self::escapar($titulo), $largura, null);
        $janela->setDialogClass('nf-cooperados-dialog');
        $janela->add($form);
        $janela->show();
    }

    private static function validarEnvio(string $formulario): void
    {
        // O próprio BootstrapFormBuilder gera o token ao exibir o formulário.
        $esperado = TSession::getValue('csrf_token_' . $formulario);
        $enviado = self::texto($_POST, 'csrf_token');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($esperado) || !hash_equals($esperado, $enviado))
        {
            throw new Exception('Formulário inválido ou expirado. Abra a janela novamente.');
        }
    }

    private static function exigirPermissao(string $acao): void
    {
        if (!NfNotasService::usuarioAutorizado($acao))
        {
            throw new DomainException('Usuário sem autorização para esta ação.');
        }
    }

    private static function chip(string $rotulo, string $classe): TElement
    {
        return TElement::tag('span', self::escapar($rotulo), ['class' => trim('nf-status nf-status-' . $classe)]);
    }

    private static function chipCompetencia(array $competencia): TElement
    {
        return $competencia['aberta']
            ? self::chip('Aberta' . ($competencia['prazo_vencido'] ? ' · prazo vencido' : ''), $competencia['prazo_vencido'] ? 'correcao' : 'aberta')
            : self::chip('Encerrada', '');
    }

    private static function linkAcao(string $rotulo, string $icone, string $metodo, int $id): TActionLink
    {
        $link = new TActionLink('', self::acaoModal($metodo, $id), null, null, null, $icone);
        $link->addStyleClass('nf-acao');
        $link->title = $rotulo;
        $link->{'aria-label'} = $rotulo;
        return $link;
    }

    private static function acaoModal(string $metodo, ?int $id = null): TAction
    {
        $param = ['register_state' => 'false'];
        if ($id !== null)
        {
            $param['id'] = $id;
        }
        return new TAction([self::class, $metodo], $param);
    }

    private static function campoOculto(BootstrapFormBuilder $form, string $nome, int $valor): void
    {
        $campo = new THidden($nome);
        $campo->setValue($valor);
        $form->addFields([$campo]);
    }

    private static function combo(string $nome, array $opcoes, string $opcaoInicial): TCombo
    {
        $campo = new TCombo($nome);
        $campo->setDefaultOption($opcaoInicial);
        $campo->addItems($opcoes);
        $campo->setSize('100%');
        return $campo;
    }

    private static function area(string $nome): TText
    {
        $campo = new TText($nome);
        $campo->setSize('100%', 92);
        return $campo;
    }

    private static function aviso(string $mensagem, string $tipo): TElement
    {
        return TElement::tag('p', self::escapar($mensagem), ['class' => 'nf-aviso nf-aviso-' . $tipo]);
    }

    private static function rotuloAcao(string $acao): string
    {
        $texto = mb_strtolower(str_replace('_', ' ', $acao), 'UTF-8');
        return mb_strtoupper(mb_substr($texto, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($texto, 1, null, 'UTF-8');
    }

    private static function formatarCompetencia(string $data): string
    {
        $mes = (int) substr($data, 5, 2);
        return (self::MESES[$mes] ?? '') . ' de ' . substr($data, 0, 4);
    }

    private static function formatarDataHora(string $valor, string $vazio = '—'): string
    {
        $momento = $valor !== '' ? strtotime($valor) : false;
        return $momento ? date('d/m/Y H:i', $momento) : $vazio;
    }

    private static function formatarPercentual(float $valor): string
    {
        return rtrim(rtrim(number_format($valor, 2, ',', '.'), '0'), ',') . '%';
    }

    private static function texto(array $dados, string $chave): string
    {
        return is_scalar($dados[$chave] ?? null) ? trim((string) $dados[$chave]) : '';
    }

    private static function escapar(string $texto): string
    {
        return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function mensagemErro(Throwable $erro): string
    {
        if ($erro instanceof DomainException || get_class($erro) === Exception::class)
        {
            return $erro->getMessage();
        }
        return 'Não foi possível concluir a operação. Tente novamente ou contate o suporte.';
    }

    private static function mostrarErro(Throwable $erro): void
    {
        new TMessage('error', self::escapar(self::mensagemErro($erro)));
    }
}
