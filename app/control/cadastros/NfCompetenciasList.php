<?php

class NfCompetenciasList extends TPage
{
    private const PAGINA = 20;
    private const SESSAO = 'NfCompetenciasList_estado';
    private const FORM_ABERTURA = 'nf_competencias_abertura';
    private const FORM_ENCERRAMENTO = 'nf_competencias_encerramento';
    private const FORM_REABERTURA = 'nf_competencias_reabertura';

    private const MESES = [
        1 => 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
        'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro',
    ];
    private const STATUS = [
        NfCompetenciasService::COMPETENCIA_ABERTA => 'Aberta',
        NfCompetenciasService::COMPETENCIA_ENCERRADA => 'Encerrada',
    ];
    private const OBRIGACOES = [
        NfCompetenciasService::OBRIGACAO_PENDENTE => 'Pendentes',
        NfCompetenciasService::OBRIGACAO_ENTREGUE => 'Entregues',
        NfCompetenciasService::OBRIGACAO_CORRECAO_NECESSARIA => 'Correções necessárias',
        NfCompetenciasService::OBRIGACAO_CONCLUIDO => 'Concluídos',
        NfCompetenciasService::OBRIGACAO_DISPENSADO => 'Dispensados',
    ];
    private const COLUNAS = [
        'competencia' => 'Competência',
        'data_limite' => 'Data limite',
        'total' => 'Total de cooperados',
    ] + self::OBRIGACOES + [
        'progresso' => 'Progresso de conclusão',
        'status' => 'Status',
    ];

    public function __construct($param = [])
    {
        parent::__construct();
        self::include_css('lib/css/nfCompetencias.css');
        self::include_js('lib/js/nfCompetencias.js');
    }

    public function onShow($param = [])
    {
        $this->onReload($param);
    }

    public function onFiltrar($param)
    {
        $estado = TSession::getValue(self::SESSAO) ?: [];
        $mes = (int) self::texto($param, 'mes');
        $ano = (int) self::texto($param, 'ano');
        $status = self::texto($param, 'status');
        TSession::setValue(self::SESSAO, array_replace($estado, [
            'mes' => isset(self::MESES[$mes]) ? $mes : 0,
            'ano' => max(0, $ano),
            'status' => isset(self::STATUS[$status]) ? $status : '',
            'offset' => 0,
        ]));
        $this->onReload();
    }

    public function onLimpar($param = [])
    {
        TSession::setValue(self::SESSAO, null);
        $this->onReload();
    }

    public function onReload($param = [])
    {
        $tela = new TElement('section');
        $tela->class = 'nf-competencias';
        $tela->{'aria-labelledby'} = 'nf-competencias-titulo';
        $this->montarCabecalho($tela);
        parent::add($tela);

        try
        {
            $competencias = NfCompetenciasService::listarCompetencias();
        }
        catch (Throwable $erro)
        {
            $tela->add(self::aviso(self::mensagemErro($erro), 'danger'));
            return;
        }

        $estado = (TSession::getValue(self::SESSAO) ?: []) + [
            'mes' => 0, 'ano' => 0, 'status' => '', 'order' => 'competencia', 'direction' => 'desc', 'offset' => 0,
        ];
        $ordem = self::texto($param, 'order');
        if (isset(self::COLUNAS[$ordem]))
        {
            $estado['order'] = $ordem;
            $estado['direction'] = ($param['direction'] ?? '') === 'asc' ? 'asc' : 'desc';
        }

        $contagens = array_count_values(array_filter(array_column($competencias, 'status_codigo'), 'is_string'));
        $indicadores = new TElement('div');
        $indicadores->class = 'nf-indicadores';
        $indicadores->add(self::indicador('Total de competências', count($competencias), 'far:calendar'));
        $indicadores->add(self::indicador('Competências abertas', $contagens[NfCompetenciasService::COMPETENCIA_ABERTA] ?? 0, 'fas:lock-open', 'nf-indicador-abertas'));
        $indicadores->add(self::indicador('Competências encerradas', $contagens[NfCompetenciasService::COMPETENCIA_ENCERRADA] ?? 0, 'fas:lock'));
        $tela->add($indicadores);

        $anos = array_unique(array_column($competencias, 'ano'));
        rsort($anos, SORT_NUMERIC);
        $tela->add($this->criarFiltros($anos, $estado));

        $linhas = [];
        foreach ($competencias as $competencia)
        {
            if (($estado['mes'] && $competencia['mes'] !== $estado['mes'])
                || ($estado['ano'] && $competencia['ano'] !== $estado['ano'])
                || ($estado['status'] && $competencia['status_codigo'] !== $estado['status']))
            {
                continue;
            }
            $linhas[] = self::criarLinha($competencia);
        }

        $ordem = $estado['order'];
        $fator = $estado['direction'] === 'asc' ? 1 : -1;
        usort($linhas, static function ($a, $b) use ($ordem, $fator) {
            return $fator * ($a->$ordem <=> $b->$ordem) ?: ($b->competencia <=> $a->competencia);
        });

        $total = count($linhas);
        $offset = (int) ($param['offset'] ?? $estado['offset']);
        $pagina = 1 + intdiv(min(max(0, $offset), max(0, $total - 1)), self::PAGINA);
        $estado['offset'] = ($pagina - 1) * self::PAGINA;
        TSession::setValue(self::SESSAO, $estado);
        $tela->add($this->criarListagem(array_slice($linhas, $estado['offset'], self::PAGINA), $total, $pagina, $estado));
    }

    private function montarCabecalho(TElement $tela): void
    {
        $cabecalho = new TElement('header');
        $cabecalho->class = 'nf-cabecalho';
        $texto = new TElement('div');
        $titulo = new TElement('h1');
        $titulo->id = 'nf-competencias-titulo';
        $titulo->add('Competências de notas fiscais');
        $texto->add($titulo);
        $subtitulo = new TElement('p');
        $subtitulo->add('Gerenciamento dos períodos de entrega.');
        $texto->add($subtitulo);
        $cabecalho->add($texto);

        if (NfCompetenciasService::usuarioAutorizado('onAbrir'))
        {
            $nova = new TActionLink('Nova competência', self::acaoModal('onNova'), null, null, null, 'fas:plus');
            $nova->addStyleClass('btn nf-botao-principal');
            $cabecalho->add($nova);
        }
        $tela->add($cabecalho);
    }

    private static function indicador(string $rotulo, int $total, string $icone, string $classe = ''): TElement
    {
        $card = new TElement('div');
        $card->class = trim('nf-indicador ' . $classe);
        $texto = new TElement('div');
        $texto->add(TElement::tag('span', $rotulo, ['class' => 'nf-indicador-rotulo']));
        $texto->add(TElement::tag('strong', number_format($total, 0, ',', '.')));
        $card->add($texto);
        $imagem = new TImage($icone);
        $imagem->{'aria-hidden'} = 'true';
        $card->add(TElement::tag('span', $imagem, ['class' => 'nf-indicador-icone']));
        return $card;
    }

    private function criarFiltros(array $anos, array $estado): BootstrapFormBuilder
    {
        $form = new BootstrapFormBuilder('nf_competencias_filtros');
        $form->setProperty('class', 'nf-filtros');
        $mes = self::combo('mes', self::MESES, 'Todos os meses');
        $ano = self::combo('ano', array_combine($anos, $anos), 'Todos os anos');
        $status = self::combo('status', self::STATUS, 'Todos os status');
        $linha = $form->addFields(
            [new TLabel('Competência'), $mes],
            [new TLabel('Ano'), $ano],
            [new TLabel('Status'), $status]
        );
        $linha->layout = ['col-sm-4', 'col-sm-4', 'col-sm-4'];
        $form->setData((object) ['mes' => $estado['mes'], 'ano' => $estado['ano'], 'status' => $estado['status']]);
        $form->addAction('Filtrar', new TAction([$this, 'onFiltrar']), 'fas:filter')->addStyleClass('nf-botao-contorno');
        $form->addActionLink('Limpar', new TAction([$this, 'onLimpar']), 'fas:times')->addStyleClass('nf-botao-neutro');
        return $form;
    }

    private static function criarLinha(array $competencia): stdClass
    {
        return (object) ([
            'id' => $competencia['id'],
            'competencia' => $competencia['competencia'],
            'data_limite' => $competencia['data_limite'],
            'total' => $competencia['totais']['total'],
            'progresso' => $competencia['totais']['percentual_resolvido'],
            'status' => $competencia['status_nome'] ?? '—',
            'status_codigo' => $competencia['status_codigo'],
            'acoes' => '',
        ] + $competencia['totais']['por_status']);
    }

    private function criarListagem(array $linhas, int $total, int $pagina, array $estado): TElement
    {
        $painel = new TElement('div');
        $painel->class = 'nf-listagem';
        $rolagem = new TElement('div');
        $rolagem->class = 'nf-tabela-rolagem';
        $rolagem->{'aria-label'} = 'Listagem de competências';
        $rolagem->tabindex = 0;

        $grade = new BootstrapDatagridWrapper(new TDataGrid);
        $grade->class = 'table table-hover nf-tabela';
        $grade->{'aria-label'} = 'Competências de notas fiscais';
        $grade->style = 'width:100%';
        $formatos = [
            'competencia' => static function ($valor, $linha) {
                $link = new TActionLink(self::formatarCompetencia($valor), self::acaoModal('onAcompanhar', $linha->id));
                $link->addStyleClass('nf-link-competencia');
                return $link;
            },
            'data_limite' => static function ($valor) {
                return TDate::convertToMask($valor, 'yyyy-mm-dd', 'dd/mm/yyyy');
            },
            'progresso' => static function ($valor) {
                return self::progresso((float) $valor);
            },
            'status' => static function ($valor, $linha) {
                return self::status($valor, $linha->status_codigo);
            },
        ];
        foreach (self::COLUNAS as $campo => $rotulo)
        {
            $alinhamento = in_array($campo, ['competencia', 'data_limite', 'status'], true) ? 'left' : 'center';
            $coluna = new TDataGridColumn($campo, $rotulo, $alinhamento);
            $coluna->setAction(new TAction([$this, 'onReload'], ['order' => $campo, 'offset' => 0]));
            $coluna->setProperty('tabindex', 0);
            $coluna->setProperty('scope', 'col');
            if ($campo === $estado['order'])
            {
                $coluna->setProperty('aria-sort', $estado['direction'] === 'asc' ? 'ascending' : 'descending');
            }
            if (isset($formatos[$campo]))
            {
                $coluna->setTransformer($formatos[$campo]);
            }
            $grade->addColumn($coluna);
        }
        $podeEncerrar = NfCompetenciasService::usuarioAutorizado('onEncerrar');
        $podeReabrir = NfCompetenciasService::usuarioAutorizado(NfCompetenciasService::PERMISSAO_REABRIR);
        $acoes = new TDataGridColumn('acoes', 'Ações', 'center', '112px');
        $acoes->setTransformer(static function ($valor, $linha) use ($podeEncerrar, $podeReabrir) {
            $grupo = new TElement('div');
            $grupo->class = 'nf-acoes';
            $grupo->add(self::linkAcao('Acompanhar entregas', 'fas:list-ul', 'onAcompanhar', $linha->id));
            $grupo->add(self::linkAcao('Consultar detalhes', 'far:eye', 'onDetalhes', $linha->id));
            if ($podeEncerrar && $linha->status_codigo === NfCompetenciasService::COMPETENCIA_ABERTA)
            {
                $grupo->add(self::linkAcao('Encerrar competência', 'fas:lock', 'onConfirmarEncerramento', $linha->id));
            }
            elseif ($podeReabrir && $linha->status_codigo === NfCompetenciasService::COMPETENCIA_ENCERRADA)
            {
                $grupo->add(self::linkAcao('Reabrir competência', 'fas:lock-open', 'onReabrir', $linha->id));
            }
            return $grupo;
        });
        $grade->addColumn($acoes);
        $grade->createModel();

        foreach ($linhas as $linha)
        {
            $grade->addItem($linha)->{'data-nf-competencia'} = $linha->id;
        }
        $rolagem->add($grade);
        $painel->add($rolagem);

        if (!$total)
        {
            $painel->add(TElement::tag('p', 'Nenhuma competência encontrada.', ['class' => 'nf-lista-vazia']));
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

    public static function onAcompanhar($param)
    {
        if (class_exists('NfCooperadosList'))
        {
            TApplication::loadPage('NfCooperadosList', 'onShow', ['nf_competencias_id' => (int) ($param['id'] ?? 0)]);
            return;
        }
        TToast::show('info', 'O acompanhamento de entregas estará disponível na próxima etapa.', 'topRight', 'fas:info-circle');
    }

    public static function onDetalhes($param)
    {
        try
        {
            $competencia = NfCompetenciasService::obterCompetencia((int) ($param['id'] ?? 0));
            $form = self::formModal('nf_competencias_detalhes', 'Fechar');
            $form->addContent([self::resumo($competencia)]);
            self::mostrarModal('Detalhes da competência', $form);
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
    }

    public static function onNova($param = [])
    {
        try
        {
            self::exigirPermissao('onAbrir');
            $previa = NfCompetenciasService::previaAbertura();
            $form = self::formModal(self::FORM_ABERTURA);
            $mes = self::combo('mes', self::MESES, 'Selecione');
            $mes->setValue(date('n'));
            $ano = new TEntry('ano');
            $ano->setMaxLength(4);
            $ano->setProperty('inputmode', 'numeric');
            $ano->setValue(date('Y'));
            $ano->setSize('100%');
            $limite = new TDate('data_limite');
            $limite->setMask('dd/mm/yyyy');
            $limite->setSize('100%');
            $observacao = self::area('observacao');
            $linha = $form->addFields([new TLabel('Mês'), $mes], [new TLabel('Ano'), $ano], [new TLabel('Data limite'), $limite]);
            $linha->layout = ['col-sm-5', 'col-sm-3', 'col-sm-4'];
            $form->addFields([new TLabel('Observação (opcional)'), $observacao]);
            $form->addContent([self::aviso('Cooperados elegíveis: ' . $previa['elegiveis'], 'info')]);
            if ($previa['obrigatoriedade_indefinida'] > 0)
            {
                $form->addContent([self::aviso('Cooperados ativos com obrigatoriedade de NF indefinida: ' . $previa['obrigatoriedade_indefinida'], 'warning')]);
            }
            self::acaoFormulario($form, 'Abrir competência', 'onAbrir', 'fas:plus');
            self::mostrarModal('Nova competência', $form);
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
    }

    public static function onAbrir($param = [])
    {
        try
        {
            self::exigirPermissao('onAbrir');
            self::validarEnvio(self::FORM_ABERTURA);
            $resultado = NfCompetenciasService::abrirCompetencia(
                (int) self::texto($_POST, 'mes'),
                (int) self::texto($_POST, 'ano'),
                self::texto($_POST, 'data_limite'),
                self::texto($_POST, 'observacao')
            );
            self::concluir(self::FORM_ABERTURA, 'Competência aberta. Obrigações geradas: ' . $resultado['obrigacoes_geradas'] . '.');
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
    }

    public static function onConfirmarEncerramento($param)
    {
        try
        {
            self::exigirPermissao('onEncerrar');
            $id = (int) ($param['id'] ?? 0);
            $previa = NfCompetenciasService::previaEncerramento($id);
            if (!$previa['aberta'])
            {
                throw new Exception('A competência já está encerrada.');
            }
            $form = self::formModal(self::FORM_ENCERRAMENTO);
            $form->addContent([self::totais($previa['totais'])]);
            if ($previa['requer_autorizacao'])
            {
                $aviso = 'Obrigações não resolvidas: ' . $previa['nao_resolvidas'] . '.';
                if (!$previa['usuario_autorizado'])
                {
                    $aviso .= ' O encerramento com pendências exige autorização.';
                }
                $form->addContent([self::aviso($aviso, 'warning')]);
            }
            if (!$previa['requer_autorizacao'] || $previa['usuario_autorizado'])
            {
                $form->addFields([new TLabel('Observação (opcional)'), self::area('observacao')]);
                self::campoOculto($form, 'id', $id);
                self::campoOculto($form, 'pendencias', $previa['nao_resolvidas']);
                $metodo = $previa['requer_autorizacao'] ? 'onEncerrarComPendencias' : 'onEncerrar';
                self::acaoFormulario($form, 'Confirmar encerramento', $metodo, 'fas:lock');
            }
            self::mostrarModal('Encerrar ' . self::formatarCompetencia($previa['competencia']), $form);
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
    }

    public static function onEncerrar($param = [])
    {
        self::encerrar(false);
    }

    public static function onEncerrarComPendencias($param = [])
    {
        self::encerrar(true);
    }

    private static function encerrar(bool $comPendencias): void
    {
        try
        {
            self::exigirPermissao('onEncerrar');
            if ($comPendencias)
            {
                self::exigirPermissao(NfCompetenciasService::PERMISSAO_ENCERRAR_COM_PENDENCIAS);
            }
            self::validarEnvio(self::FORM_ENCERRAMENTO);
            NfCompetenciasService::encerrarCompetencia(
                (int) self::texto($_POST, 'id'),
                true,
                $comPendencias ? (int) self::texto($_POST, 'pendencias') : 0,
                self::texto($_POST, 'observacao')
            );
            self::concluir(self::FORM_ENCERRAMENTO, 'Competência encerrada.');
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
    }

    public static function onReabrir($param)
    {
        try
        {
            self::exigirPermissao(NfCompetenciasService::PERMISSAO_REABRIR);
            $competencia = NfCompetenciasService::obterCompetencia((int) ($param['id'] ?? 0));
            $form = self::formModal(self::FORM_REABERTURA);
            self::campoOculto($form, 'id', $competencia['id']);
            $form->addFields([new TLabel('Justificativa'), self::area('justificativa')]);
            self::acaoFormulario($form, 'Confirmar reabertura', 'onSalvarReabertura', 'fas:lock-open');
            self::mostrarModal('Reabrir ' . self::formatarCompetencia($competencia['competencia']), $form);
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
    }

    public static function onSalvarReabertura($param = [])
    {
        try
        {
            self::exigirPermissao(NfCompetenciasService::PERMISSAO_REABRIR);
            self::validarEnvio(self::FORM_REABERTURA);
            NfCompetenciasService::reabrirCompetencia((int) self::texto($_POST, 'id'), self::texto($_POST, 'justificativa'));
            self::concluir(self::FORM_REABERTURA, 'Competência reaberta.');
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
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

    private static function mostrarModal(string $titulo, BootstrapFormBuilder $form): void
    {
        $janela = TWindow::create($titulo, 620, null);
        $janela->setDialogClass('nf-competencias-dialog');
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

    private static function concluir(string $formulario, string $mensagem): void
    {
        TSession::setValue('csrf_token_' . $formulario, null);
        TWindow::closeWindow();
        TToast::show('success', $mensagem, 'topRight', 'fas:check');
        TApplication::loadPage(__CLASS__, 'onReload');
    }

    private static function resumo(array $competencia): TElement
    {
        $resumo = new TElement('div');
        $dados = [
            'Competência' => self::formatarCompetencia($competencia['competencia']),
            'Data limite' => TDate::convertToMask($competencia['data_limite'], 'yyyy-mm-dd', 'dd/mm/yyyy'),
            'Encerrada em' => $competencia['data_encerramento'] ? date('d/m/Y H:i', strtotime($competencia['data_encerramento'])) : null,
            'Observação' => $competencia['observacao'],
        ];
        $lista = new TElement('dl');
        $lista->class = 'nf-resumo';
        foreach ($dados as $rotulo => $valor)
        {
            if ($valor !== null && $valor !== '')
            {
                $lista->add(TElement::tag('dt', $rotulo));
                $lista->add(TElement::tag('dd', self::escapar($valor)));
            }
        }
        $lista->add(TElement::tag('dt', 'Status'));
        $lista->add(TElement::tag('dd', self::status($competencia['status_nome'] ?? '—', $competencia['status_codigo'])));
        $resumo->add($lista);
        $resumo->add(self::totais($competencia['totais']));
        return $resumo;
    }

    private static function totais(array $totais): TElement
    {
        $lista = new TElement('dl');
        $lista->class = 'nf-totais-modal';
        $valores = ['Total de cooperados' => $totais['total']];
        foreach (self::OBRIGACOES as $codigo => $rotulo)
        {
            $valores[$rotulo] = $totais['por_status'][$codigo] ?? 0;
        }
        foreach ($valores as $rotulo => $valor)
        {
            $item = new TElement('div');
            $item->add(TElement::tag('dt', $rotulo));
            $item->add(TElement::tag('dd', number_format($valor, 0, ',', '.')));
            $lista->add($item);
        }
        return $lista;
    }

    private static function progresso(float $valor): TElement
    {
        $grupo = new TElement('span');
        $grupo->class = 'nf-progresso';
        $barra = new TElement('progress');
        $barra->value = $valor;
        $barra->max = 100;
        $barra->{'aria-label'} = 'Progresso de conclusão';
        $grupo->add($barra);
        $grupo->add(TElement::tag('span', rtrim(rtrim(number_format($valor, 2, ',', '.'), '0'), ',') . '%'));
        return $grupo;
    }

    private static function status(string $nome, ?string $codigo): TElement
    {
        $classe = $codigo === NfCompetenciasService::COMPETENCIA_ABERTA ? 'nf-status nf-status-aberta' : 'nf-status';
        return TElement::tag('span', self::escapar($nome), ['class' => $classe]);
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

    private static function exigirPermissao(string $acao): void
    {
        if (!NfCompetenciasService::usuarioAutorizado($acao))
        {
            throw new Exception('Usuário sem autorização para esta ação.');
        }
    }

    private static function formatarCompetencia(string $data): string
    {
        $mes = (int) substr($data, 5, 2);
        return (self::MESES[$mes] ?? '') . ' de ' . substr($data, 0, 4);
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
        return $erro instanceof PDOException ? 'Não foi possível consultar ou atualizar as competências.' : $erro->getMessage();
    }

    private static function mostrarErro(Throwable $erro): void
    {
        new TMessage('error', self::escapar(self::mensagemErro($erro)));
    }
}
