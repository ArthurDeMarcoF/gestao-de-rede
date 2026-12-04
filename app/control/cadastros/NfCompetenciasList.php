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
    private const CLASSES_CONTAGEM = [
        NfCompetenciasService::OBRIGACAO_PENDENTE => 'nf-contagem-pendente',
        NfCompetenciasService::OBRIGACAO_ENTREGUE => 'nf-contagem-entregue',
        NfCompetenciasService::OBRIGACAO_CORRECAO_NECESSARIA => 'nf-contagem-correcao',
        NfCompetenciasService::OBRIGACAO_CONCLUIDO => 'nf-contagem-concluida',
        NfCompetenciasService::OBRIGACAO_DISPENSADO => 'nf-contagem-dispensada',
    ];
    private const ICONES = [
        'calendario' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'aberta' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0"/>',
        'encerrada' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'mais' => '<path d="M12 5v14M5 12h14"/>',
        'seta' => '<path d="M4 12h15m-6-6 6 6-6 6"/>',
        'inicio' => '<path d="m3 10 9-7 9 7v10h-6v-7H9v7H3z"/>',
        'documento' => '<path d="M5 3h9l5 5v13H5zM14 3v6h5M8 13h8M8 17h6"/>',
        'chevron' => '<path d="m9 18 6-6-6-6"/>',
        'detalhes' => '<path d="M2 12s4-6 10-6 10 6 10 6-4 6-10 6S2 12 2 12z"/><circle cx="12" cy="12" r="2.5"/>',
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
            'busca' => self::texto($param, 'busca'),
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
            'busca' => '', 'mes' => 0, 'ano' => 0, 'status' => '', 'order' => 'competencia', 'direction' => 'desc', 'offset' => 0,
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
        $indicadores->add(self::indicador('Total de competências', count($competencias), 'calendario', 'Períodos cadastrados', 'nf-indicador-total'));
        $indicadores->add(self::indicador('Competências abertas', $contagens[NfCompetenciasService::COMPETENCIA_ABERTA] ?? 0, 'aberta', 'Recebendo notas', 'nf-indicador-abertas'));
        $indicadores->add(self::indicador('Competências encerradas', $contagens[NfCompetenciasService::COMPETENCIA_ENCERRADA] ?? 0, 'encerrada', 'Períodos finalizados', 'nf-indicador-encerradas'));
        $tela->add($indicadores);

        $anos = array_unique(array_column($competencias, 'ano'));
        rsort($anos, SORT_NUMERIC);

        $linhas = [];
        foreach ($competencias as $competencia)
        {
            if (($estado['mes'] && $competencia['mes'] !== $estado['mes'])
                || ($estado['ano'] && $competencia['ano'] !== $estado['ano'])
                || ($estado['status'] && $competencia['status_codigo'] !== $estado['status'])
                || ($estado['busca'] !== '' && !self::correspondeBusca($competencia['competencia'], $estado['busca'])))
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
        $tela->add($this->criarListagem(array_slice($linhas, $estado['offset'], self::PAGINA), $total, count($competencias), $pagina, $anos, $estado));
        $tela->add(TElement::tag('p', 'O progresso considera as obrigações concluídas e dispensadas.', ['class' => 'nf-nota-rodape']));
    }

    private static function correspondeBusca(string $competencia, string $busca): bool
    {
        return mb_stripos(self::formatarCompetencia($competencia), $busca, 0, 'UTF-8') !== false
            || strpos($competencia, $busca) !== false;
    }

    private function montarCabecalho(TElement $tela): void
    {
        $trilha = TElement::tag('nav', self::icone('inicio') . '<span>Cadastros</span>' . self::icone('chevron')
            . '<span>Notas fiscais</span>' . self::icone('chevron') . '<span aria-current="page">Competências</span>',
            ['class' => 'nf-trilha', 'aria-label' => 'Localização']);
        $tela->add($trilha);

        $cabecalho = new TElement('header');
        $cabecalho->class = 'nf-cabecalho';
        $texto = new TElement('div');
        $texto->add(TElement::tag('div', self::icone('documento') . 'Gestão fiscal <span aria-hidden="true"></span> Cooperados', ['class' => 'nf-modulo']));
        $titulo = new TElement('h1');
        $titulo->id = 'nf-competencias-titulo';
        $titulo->add('Competências de notas fiscais');
        $texto->add($titulo);
        $subtitulo = new TElement('p');
        $subtitulo->add('Gerencie os períodos de entrega e acompanhe as obrigações mensais.');
        $texto->add($subtitulo);
        $cabecalho->add($texto);

        if (NfCompetenciasService::usuarioAutorizado('onAbrir'))
        {
            $cabecalho->add(self::botaoNova('Nova competência'));
        }
        $tela->add($cabecalho);
    }

    private static function botaoNova(string $texto): TActionLink
    {
        $link = new TActionLink(self::icone('mais') . $texto, self::acaoModal('onNova'));
        $link->addStyleClass('nf-botao nf-botao-principal nf-botao-nova');
        return $link;
    }

    private static function indicador(string $rotulo, int $total, string $icone, string $complemento, string $classe): TElement
    {
        $card = new TElement('div');
        $card->class = 'nf-indicador ' . $classe;
        $card->add(TElement::tag('span', self::icone($icone), ['class' => 'nf-indicador-icone']));
        $texto = new TElement('div');
        $texto->add(TElement::tag('span', $rotulo, ['class' => 'nf-indicador-rotulo']));
        $texto->add(TElement::tag('strong', number_format($total, 0, ',', '.')));
        $card->add($texto);
        $card->add(TElement::tag('span', $complemento, ['class' => 'nf-indicador-complemento']));
        return $card;
    }

    private function criarFiltros(array $anos, array $estado): TForm
    {
        $form = new TForm('nf_competencias_filtros');
        $form->class = 'nf-filtros';
        $busca = new TEntry('busca');
        $busca->setProperty('placeholder', 'Ex.: Dezembro');
        $busca->setSize('100%');
        $mes = self::combo('mes', self::MESES, 'Todos os meses');
        $ano = self::combo('ano', array_combine($anos, $anos), 'Todos os anos');
        $status = self::combo('status', self::STATUS, 'Todos os status');
        $filtrarAcao = new TAction([$this, 'onFiltrar']);
        $busca->setEnterAction($filtrarAcao);
        $filtrar = new TButton('nf_filtrar');
        $filtrar->setAction($filtrarAcao, 'Filtrar');
        $filtrar->setImage('fas:filter');
        $filtrar->addStyleClass('nf-botao nf-botao-principal');
        $form->setFields([$busca, $mes, $ano, $status, $filtrar]);
        $form->setData((object) $estado);
        foreach (['Pesquisar competência' => $busca, 'Mês' => $mes, 'Ano' => $ano, 'Status' => $status] as $rotulo => $campo)
        {
            $form->add(TElement::tag('div', [
                TElement::tag('label', $rotulo, ['for' => $campo->getId()]), $campo,
            ], ['class' => $campo === $busca ? 'nf-filtro nf-filtro-busca' : 'nf-filtro']));
        }
        $limpar = new TActionLink('Limpar', new TAction([$this, 'onLimpar']));
        $limpar->addStyleClass('nf-botao nf-botao-neutro');
        $form->add(TElement::tag('div', [$filtrar, $limpar], ['class' => 'nf-filtro-acoes']));
        return $form;
    }

    private static function criarLinha(array $competencia): stdClass
    {
        return (object) ([
            'id' => $competencia['id'],
            'competencia' => $competencia['competencia'],
            'data_limite' => $competencia['data_limite'],
            'total' => $competencia['totais']['total'],
            'resolvidas' => $competencia['totais']['resolvidas'],
            'progresso' => $competencia['totais']['percentual_resolvido'],
            'status' => $competencia['status_nome'] ?? '—',
            'status_codigo' => $competencia['status_codigo'],
            'acoes' => '',
        ] + $competencia['totais']['por_status']);
    }

    private function criarListagem(array $linhas, int $total, int $totalGeral, int $pagina, array $anos, array $estado): TElement
    {
        $painel = new TElement('section');
        $painel->class = 'nf-listagem';
        $painel->{'aria-labelledby'} = 'nf-competencias-listagem-titulo';
        $painel->add(TElement::tag('header', [
            TElement::tag('div', [
                TElement::tag('h2', 'Competências cadastradas', ['id' => 'nf-competencias-listagem-titulo']),
                TElement::tag('p', 'Selecione uma competência para acompanhar as entregas.'),
            ]),
            TElement::tag('span', $total . ($total === 1 ? ' competência' : ' competências'), ['class' => 'nf-resultados']),
        ], ['class' => 'nf-listagem-cabecalho']));
        $painel->add($this->criarFiltros($anos, $estado));
        $painel->add($total ? $this->criarTabela($linhas, $estado) : $this->estadoVazio($totalGeral > 0));

        $paginacao = new TElement('footer');
        $paginacao->class = 'nf-paginacao';
        $paginacao->add(TElement::tag('span', count($linhas) . ' de ' . $totalGeral . ' competências · ' . self::PAGINA . ' por página'));
        $quantidadePaginas = max(1, intdiv($total + self::PAGINA - 1, self::PAGINA));
        if ($quantidadePaginas > 1)
        {
            $navegacao = new TPageNavigation;
            $navegacao->setAction(new TAction([$this, 'onReload']));
            $navegacao->setCount($total);
            $navegacao->setLimit(self::PAGINA);
            $navegacao->setProperties([
                'order' => $estado['order'],
                'direction' => $estado['direction'],
                'page' => $pagina,
                'first_page' => 1 + 10 * intdiv($pagina - 1, 10),
            ]);
            $paginacao->add($navegacao);
        }
        $paginacao->add(TElement::tag('span', "Página {$pagina} de {$quantidadePaginas}", ['class' => 'nf-pagina-atual']));
        $painel->add($paginacao);
        return $painel;
    }

    private function criarTabela(array $linhas, array $estado): TElement
    {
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
                $link = new TActionLink('', self::acaoModal('onAcompanhar', $linha->id));
                $link->addStyleClass('nf-link-competencia');
                $link->add(TElement::tag('span', self::icone('calendario'), ['class' => 'nf-competencia-icone']));
                $link->add(TElement::tag('span', [
                    TElement::tag('strong', self::formatarCompetencia($valor)),
                    TElement::tag('small', 'Competência mensal'),
                ]));
                return $link;
            },
            'data_limite' => static function ($valor) {
                return TDate::convertToMask($valor, 'yyyy-mm-dd', 'dd/mm/yyyy');
            },
            'progresso' => static function ($valor, $linha) {
                return self::progresso($valor, $linha->resolvidas, $linha->{NfCompetenciasService::OBRIGACAO_DISPENSADO}, $linha->total);
            },
            'status' => static function ($valor, $linha) {
                return self::status($valor, $linha->status_codigo);
            },
        ];
        $titulosCurtos = [
            'total' => 'Total',
            'progresso' => 'Resolvidas',
            NfCompetenciasService::OBRIGACAO_CORRECAO_NECESSARIA => 'Correções',
        ];
        foreach (self::COLUNAS as $campo => $rotulo)
        {
            $alinhamento = in_array($campo, ['competencia', 'data_limite', 'progresso', 'status'], true) ? 'left' : 'center';
            $coluna = new TDataGridColumn($campo, $titulosCurtos[$campo] ?? $rotulo, $alinhamento);
            $coluna->setAction(new TAction([$this, 'onReload'], ['order' => $campo, 'offset' => 0]));
            $coluna->setProperty('tabindex', 0);
            $coluna->setProperty('scope', 'col');
            if (isset($titulosCurtos[$campo]))
            {
                $coluna->setProperty('title', $rotulo);
            }
            if ($campo === $estado['order'])
            {
                $coluna->setProperty('aria-sort', $estado['direction'] === 'asc' ? 'ascending' : 'descending');
            }
            if (isset($formatos[$campo]))
            {
                $coluna->setTransformer($formatos[$campo]);
            }
            else
            {
                $classe = self::CLASSES_CONTAGEM[$campo] ?? '';
                $coluna->setTransformer(static function ($valor) use ($classe) {
                    return TElement::tag('span', number_format((int) $valor, 0, ',', '.'), [
                        'class' => 'nf-contagem ' . $classe . ((int) $valor === 0 && $classe !== '' ? ' nf-contagem-zero' : ''),
                    ]);
                });
            }
            $grade->addColumn($coluna);
        }
        $podeEncerrar = NfCompetenciasService::usuarioAutorizado('onEncerrar');
        $podeReabrir = NfCompetenciasService::usuarioAutorizado(NfCompetenciasService::PERMISSAO_REABRIR);
        $acoes = new TDataGridColumn('acoes', 'Ações', 'center', '112px');
        $acoes->setTransformer(static function ($valor, $linha) use ($podeEncerrar, $podeReabrir) {
            $grupo = new TElement('div');
            $grupo->class = 'nf-acoes';
            $grupo->add(self::linkAcao('Acompanhar entregas', 'seta', 'onAcompanhar', $linha->id));
            $grupo->add(self::linkAcao('Consultar detalhes', 'detalhes', 'onDetalhes', $linha->id));
            if ($podeEncerrar && $linha->status_codigo === NfCompetenciasService::COMPETENCIA_ABERTA)
            {
                $grupo->add(self::linkAcao('Encerrar competência', 'encerrada', 'onConfirmarEncerramento', $linha->id));
            }
            elseif ($podeReabrir && $linha->status_codigo === NfCompetenciasService::COMPETENCIA_ENCERRADA)
            {
                $grupo->add(self::linkAcao('Reabrir competência', 'aberta', 'onReabrir', $linha->id));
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
        return $rolagem;
    }

    private function estadoVazio(bool $temCompetencias): TElement
    {
        $vazio = new TElement('div');
        $vazio->class = 'nf-lista-vazia';
        $vazio->add(TElement::tag('span', self::icone('calendario'), ['class' => 'nf-vazio-icone']));
        if ($temCompetencias)
        {
            $vazio->add(TElement::tag('h3', 'Nenhum resultado encontrado'));
            $vazio->add(TElement::tag('p', 'Experimente alterar os filtros da pesquisa.'));
            $limpar = new TActionLink('Limpar filtros', new TAction([$this, 'onLimpar']));
            $limpar->addStyleClass('nf-botao nf-botao-neutro');
            $vazio->add($limpar);
        }
        else
        {
            $vazio->add(TElement::tag('h3', 'Nenhuma competência cadastrada'));
            if (NfCompetenciasService::usuarioAutorizado('onAbrir'))
            {
                $vazio->add(TElement::tag('p', 'Abra a primeira competência para iniciar o acompanhamento das notas fiscais.'));
                $vazio->add(self::botaoNova('Criar primeira competência'));
            }
            else
            {
                $vazio->add(TElement::tag('p', 'As competências cadastradas aparecerão neste painel.'));
            }
        }
        return $vazio;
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
            self::mostrarModal(self::formatarCompetencia($competencia['competencia']), $form);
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
            $competencia = new TEntry('competencia');
            $competencia->setProperty('type', 'month');
            $competencia->setProperty('placeholder', 'AAAA-MM');
            $competencia->setValue(date('Y-m'));
            $competencia->setSize('100%');
            $limite = new TEntry('data_limite');
            $limite->setProperty('type', 'date');
            $limite->setSize('100%');
            $observacao = self::area('observacao');
            $observacao->setProperty('placeholder', 'Inclua orientações sobre o período, se necessário.');
            self::campoModal($form, 'Competência', $competencia);
            self::campoModal($form, 'Data limite', $limite);
            self::campoModal($form, 'Observação (opcional)', $observacao);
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
            $mes = self::texto($_POST, 'mes');
            $ano = self::texto($_POST, 'ano');
            if (array_key_exists('competencia', $_POST))
            {
                preg_match('/^(\d{4})-(\d{2})$/D', self::texto($_POST, 'competencia'), $competencia);
                $ano = $competencia[1] ?? '';
                $mes = $competencia[2] ?? '';
            }
            $resultado = NfCompetenciasService::abrirCompetencia(
                (int) $mes,
                (int) $ano,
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
                self::campoModal($form, 'Observação (opcional)', self::area('observacao'));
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
            self::campoModal($form, 'Justificativa', self::area('justificativa'));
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
        $botao->addStyleClass('nf-botao nf-botao-neutro');
        return $form;
    }

    private static function acaoFormulario(BootstrapFormBuilder $form, string $rotulo, string $metodo, string $icone): void
    {
        $form->enableCSRFProtection();
        $form->addAction($rotulo, self::acaoModal($metodo), $icone)->addStyleClass('nf-botao nf-botao-principal');
    }

    private static function mostrarModal(string $titulo, BootstrapFormBuilder $form): void
    {
        $janela = TWindow::create($titulo, 520, null);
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
        $totais = $competencia['totais'];
        $resumo->add(self::progresso(
            $totais['percentual_resolvido'],
            $totais['resolvidas'],
            $totais['por_status'][NfCompetenciasService::OBRIGACAO_DISPENSADO] ?? 0,
            $totais['total']
        ));
        $resumo->add(self::totais($totais));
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

    private static function progresso(float $valor, int $resolvidas, int $dispensadas, int $total): TElement
    {
        $escala = 100 / max(1, $total);
        $larguraConcluidas = ($resolvidas - $dispensadas) * $escala;
        $larguraDispensadas = $dispensadas * $escala;
        return TElement::tag('div', [
            TElement::tag('div', [
                TElement::tag('strong', number_format($valor, 0, ',', '.') . '%'),
                TElement::tag('span', $resolvidas . '/' . $total),
            ], ['class' => 'nf-progresso-rotulo', 'aria-hidden' => 'true']),
            TElement::tag('div', [
                TElement::tag('span', '', ['class' => 'nf-progresso-concluidas', 'style' => "width:{$larguraConcluidas}%"]),
                TElement::tag('span', '', ['class' => 'nf-progresso-dispensadas', 'style' => "width:{$larguraDispensadas}%"]),
            ], [
                'class' => 'nf-progresso-barra', 'role' => 'progressbar', 'aria-label' => 'Progresso de conclusão',
                'aria-valuemin' => 0, 'aria-valuemax' => 100, 'aria-valuenow' => $valor,
                'aria-valuetext' => "$resolvidas de $total obrigações resolvidas",
            ]),
        ], ['class' => 'nf-progresso']);
    }

    private static function status(string $nome, ?string $codigo): TElement
    {
        $classe = $codigo === NfCompetenciasService::COMPETENCIA_ABERTA ? 'nf-status nf-status-aberta' : 'nf-status';
        return TElement::tag('span', self::escapar($nome), ['class' => $classe]);
    }

    private static function linkAcao(string $rotulo, string $icone, string $metodo, int $id): TActionLink
    {
        $link = new TActionLink(self::icone($icone), self::acaoModal($metodo, $id));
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

    private static function campoModal(BootstrapFormBuilder $form, string $rotulo, TField $campo): void
    {
        $label = new TLabel($rotulo);
        $label->setProperty('for', $campo->getId());
        $form->addFields([$label, $campo]);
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
        return (self::MESES[$mes] ?? '') . ' / ' . substr($data, 0, 4);
    }

    private static function icone(string $nome): string
    {
        return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . self::ICONES[$nome] . '</svg>';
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
