<?php

class NfCompetenciasList extends TPage
{
    private const PAGINA = 20;
    private const FORM_FILTROS = 'nf_competencias_filtros_avancados';
    private const FORM_ABERTURA = 'nf_competencias_abertura';
    private const FORM_ENCERRAMENTO = 'nf_competencias_encerramento';
    private const FORM_REABERTURA = 'nf_competencias_reabertura';
    private const FORM_EDICAO = 'nf_competencias_edicao';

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
    private const TONS_CONTAGEM = [
        NfCompetenciasService::OBRIGACAO_PENDENTE => 'rede-tone-warning',
        NfCompetenciasService::OBRIGACAO_ENTREGUE => 'rede-tone-info',
        NfCompetenciasService::OBRIGACAO_CORRECAO_NECESSARIA => 'rede-tone-danger',
        NfCompetenciasService::OBRIGACAO_CONCLUIDO => 'rede-tone-success',
        NfCompetenciasService::OBRIGACAO_DISPENSADO => 'rede-tone-muted',
    ];
    private const ICONES = [
        'calendario' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'aberta' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0"/>',
        'encerrada' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'mais' => '<path d="M12 5v14M5 12h14"/>',
        'busca' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4 4"/>',
        'lista' => '<path d="M9 6h12M9 12h12M9 18h12M3 6h1M3 12h1M3 18h1"/>',
        'usuarios' => '<circle cx="9" cy="8" r="3"/><path d="M3 20v-2a5 5 0 0 1 5-5h2a5 5 0 0 1 5 5v2M16 5a3 3 0 0 1 0 6m2 3a4 4 0 0 1 3 4v2"/>',
    ];

    private static function incluirRecursos(): void
    {
        foreach (['redeTokens', 'redeUtils', 'redeList', 'redeForm', 'redeModal', 'nfCompetencias'] as $arquivo)
        {
            self::include_css("app/lib/include/css/{$arquivo}.css");
        }
        foreach (['redeSystem', 'redeList', 'redeModal', 'nfCompetencias'] as $arquivo)
        {
            self::include_js("app/lib/include/js/{$arquivo}.js");
        }
    }

    public function onShow($param = [])
    {
        $this->onReload($param);
    }

    public function onFiltrar($param)
    {
        $param['offset'] = 0;
        if (($param['nf_avancado'] ?? '') === '1' && self::idVista($param) !== '')
        {
            self::fecharModal(self::nomeFormulario(self::FORM_FILTROS, $param));
        }
        $this->onReload($param);
    }

    public function onLimpar($param = [])
    {
        $this->onReload(array_intersect_key($param, ['nf_view' => true, 'target_container' => true]));
    }

    public function onReload($param = [])
    {
        $estado = self::estado($param);
        $atualizacao = ($param['rede_refresh'] ?? '') === '1';
        $tela = new TElement('section');
        $tela->class = 'rede-page rede-list-page nf-competencias';
        $tela->{'data-nf-competencias'} = $estado['nf_view'];
        $tela->{'data-rede-hide-tabs'} = '';
        $tela->{'aria-labelledby'} = 'nf-competencias-titulo-' . $estado['nf_view'];
        $this->montarCabecalho($tela, $estado);

        try
        {
            $competencias = NfCompetenciasService::listarCompetencias();
        }
        catch (Throwable $erro)
        {
            if ($atualizacao)
            {
                http_response_code(500);
                self::mostrarErro($erro);
                return;
            }

            $competencias = null;
            $tela->add(self::aviso(self::mensagemErro($erro), 'danger'));
        }

        if (($param['target_container'] ?? '') === $estado['target_container'])
        {
            parent::add($tela);
        }
        else
        {
            self::incluirRecursos();
            parent::add(TElement::tag('div', $tela, ['id' => $estado['target_container']]));
        }

        if ($competencias === null)
        {
            return;
        }

        $tela->add($this->criarIndicadores($competencias, $estado));
        $tela->add($this->criarBarra($estado, ($param['rede_focus'] ?? '') === '1'));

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
        $pagina = 1 + intdiv(min($estado['offset'], max(0, $total - 1)), self::PAGINA);
        $estado['offset'] = ($pagina - 1) * self::PAGINA;
        $tela->add($this->criarListagem(array_slice($linhas, $estado['offset'], self::PAGINA), $total, count($competencias), $pagina, $estado));

        if ($atualizacao)
        {
            $tela->{'data-rede-refresh-result'} = 'success';
            TToast::show('success', 'Listagem atualizada com sucesso.', 'topRight', 'fas:check');
        }
    }

    private static function correspondeBusca(string $competencia, string $busca): bool
    {
        return mb_stripos(self::formatarCompetencia($competencia), $busca, 0, 'UTF-8') !== false
            || strpos($competencia, $busca) !== false;
    }

    private static function estado(array $param): array
    {
        $mes = (int) self::texto($param, 'mes');
        $ordem = self::texto($param, 'order');
        $status = self::texto($param, 'status');
        $vista = self::idVista($param) ?: bin2hex(random_bytes(8));
        return [
            'nf_view' => $vista,
            'target_container' => 'nf-competencias-view-' . $vista,
            'register_state' => 'false',
            'busca' => self::texto($param, 'busca'),
            'mes' => isset(self::MESES[$mes]) ? $mes : 0,
            'ano' => max(0, (int) self::texto($param, 'ano')),
            'status' => isset(self::STATUS[$status]) ? $status : '',
            'order' => isset(self::COLUNAS[$ordem]) ? $ordem : 'competencia',
            'direction' => ($param['direction'] ?? '') === 'asc' ? 'asc' : 'desc',
            'offset' => max(0, (int) self::texto($param, 'offset')),
        ];
    }

    private static function idVista(array $param): string
    {
        $vista = self::texto($param, 'nf_view');
        return preg_match('/^[a-f0-9]{16}$/D', $vista) ? $vista : '';
    }

    private function montarCabecalho(TElement $tela, array $estado): void
    {
        $titulo = TElement::tag('div', [
            TElement::tag('span', self::icone('calendario'), ['class' => 'rede-hero-icon']),
            TElement::tag('div', [
                TElement::tag('h1', 'Competências', ['id' => 'nf-competencias-titulo-' . $estado['nf_view']]),
                TElement::tag('p', 'Gerencie os períodos de entrega das notas fiscais dos cooperados.'),
            ]),
        ], ['class' => 'rede-hero-title']);
        $cabecalho = TElement::tag('header', $titulo, ['class' => 'rede-hero']);
        if (NfCompetenciasService::usuarioAutorizado('onAbrir'))
        {
            $cabecalho->add(TElement::tag('div', self::botaoNova('Nova competência', $estado), ['class' => 'rede-hero-actions']));
        }
        $tela->add($cabecalho);
    }

    private static function botaoNova(string $texto, array $estado): TActionLink
    {
        $link = new TActionLink(self::icone('mais') . $texto, self::acaoModal('onNova', null, $estado));
        $link->addStyleClass('rede-btn rede-btn-primary');
        return $link;
    }

    private function criarIndicadores(array $competencias, array $estado): TElement
    {
        $contagens = array_count_values(array_filter(array_column($competencias, 'status_codigo'), 'is_string'));
        $aberta = NfCompetenciasService::COMPETENCIA_ABERTA;
        $encerrada = NfCompetenciasService::COMPETENCIA_ENCERRADA;
        $indicadores = TElement::tag('section', [], ['class' => 'rede-grid-resumo', 'aria-label' => 'Resumo das competências']);
        foreach ([
            '' => ['Total de competências', count($competencias), 'calendario', 'Períodos cadastrados', 'rede-tone-info'],
            $aberta => ['Competências abertas', $contagens[$aberta] ?? 0, 'aberta', 'Recebendo notas', 'rede-tone-success'],
            $encerrada => ['Competências encerradas', $contagens[$encerrada] ?? 0, 'encerrada', 'Períodos finalizados', 'rede-tone-muted'],
        ] as $status => [$rotulo, $total, $icone, $complemento, $tom])
        {
            $card = new TActionLink('', $this->acaoStatus($estado, $status));
            $card->addStyleClass('rede-card-resumo rede-card-filtro ' . $tom);
            $card->{'aria-current'} = $estado['status'] === $status ? 'true' : 'false';
            $card->{'data-rede-carry-search'} = '';
            $card->add(TElement::tag('span', self::icone($icone), ['class' => 'rede-card-icon']));
            $card->add(TElement::tag('span', [
                TElement::tag('span', $rotulo, ['class' => 'rede-card-title']),
                TElement::tag('strong', number_format($total, 0, ',', '.'), ['class' => 'rede-card-value']),
                TElement::tag('small', $complemento, ['class' => 'rede-card-description']),
            ], ['class' => 'rede-card-copy']));
            $indicadores->add($card);
        }
        return $indicadores;
    }

    private function acaoStatus(array $estado, string $status): TAction
    {
        return new TAction([$this, 'onReload'], ['status' => $status, 'offset' => 0] + $estado);
    }

    private function criarBarra(array $estado, bool $focarBusca): TElement
    {
        $form = new TForm('nf_competencias_busca_' . $estado['nf_view']);
        $form->class = 'rede-search';
        $form->{'data-rede-search'} = '';
        $form->{'role'} = 'search';
        $busca = new TEntry('busca');
        $busca->setProperty('placeholder', 'Pesquisar competência');
        $busca->setProperty('autocomplete', 'off');
        $busca->setProperty('aria-label', 'Pesquisar competência');
        $busca->setValue($estado['busca']);
        $busca->setSize('100%');
        if ($focarBusca)
        {
            $busca->setProperty('data-rede-search-focus', '1');
        }
        $filtrar = new TButton('nf_buscar_' . $estado['nf_view']);
        $filtrar->setAction(new TAction([$this, 'onFiltrar'], ['rede_focus' => '1'] + array_diff_key($estado, ['busca' => ''])), 'Pesquisar');
        $filtrar->setProperty('type', 'submit');
        $filtrar->setProperty('data-rede-search-submit', '1');
        $filtrar->addStyleClass('rede-visually-hidden');
        $form->setFields([$busca, $filtrar]);
        $form->add(TElement::tag('span', self::icone('busca'), ['class' => 'rede-search-icon']));
        $form->add($busca);
        $form->add($filtrar);

        $filtros = TElement::tag('div', [], ['class' => 'rede-filters', 'role' => 'group', 'aria-label' => 'Filtros da listagem']);
        foreach ([
            '' => 'Todos',
            NfCompetenciasService::COMPETENCIA_ABERTA => 'Abertas',
            NfCompetenciasService::COMPETENCIA_ENCERRADA => 'Encerradas',
        ] as $status => $rotulo)
        {
            $link = new TActionLink($rotulo, $this->acaoStatus($estado, $status));
            $link->addStyleClass('rede-filter');
            $link->{'aria-current'} = $estado['status'] === $status ? 'true' : 'false';
            $link->{'data-rede-carry-search'} = '';
            $filtros->add($link);
        }
        $limpar = new TActionLink('<i class="fas fa-eraser" aria-hidden="true"></i> Limpar', $this->acaoLimpar($estado));
        $limpar->addStyleClass('rede-filter');
        $filtros->add($limpar);
        $quantidade = (int) ($estado['mes'] > 0) + (int) ($estado['ano'] > 0) + (int) ($estado['status'] !== '');
        $filtrosAvancados = new TActionLink('<i class="fas fa-filter" aria-hidden="true"></i> Filtros', self::acaoModal('onFiltros', null, $estado));
        $filtrosAvancados->addStyleClass('rede-filter');
        $filtrosAvancados->{'aria-haspopup'} = 'dialog';
        $filtrosAvancados->{'data-rede-carry-search'} = '';
        if ($quantidade)
        {
            $filtrosAvancados->add(TElement::tag('span', (string) $quantidade, ['class' => 'rede-filter-count', 'aria-label' => "$quantidade filtros ativos"]));
        }
        $filtros->add($filtrosAvancados);
        return TElement::tag('div', [$form, $filtros], ['class' => 'rede-toolbar']);
    }

    private function acaoLimpar(array $estado): TAction
    {
        return new TAction([$this, 'onLimpar'], array_intersect_key($estado, [
            'nf_view' => true, 'target_container' => true, 'register_state' => true,
        ]));
    }

    public static function onFiltros($param = [])
    {
        try
        {
            $estado = self::estado($param);
            $anos = array_unique(array_column(NfCompetenciasService::listarCompetencias(), 'ano'));
            rsort($anos, SORT_NUMERIC);
            $form = self::formModal(self::nomeFormulario(self::FORM_FILTROS, $estado));
            self::campoModal($form, 'Mês', self::combo('mes', self::MESES, 'Todos os meses'));
            self::campoModal($form, 'Ano', self::combo('ano', array_combine($anos, $anos), 'Todos os anos'));
            self::campoModal($form, 'Status', self::combo('status', self::STATUS, 'Todos os status'));
            $form->setData((object) $estado);
            $parametros = ['nf_avancado' => '1'] + array_diff_key($estado, array_fill_keys(['mes', 'ano', 'status'], true));
            // A ação de listagem é não estática para o Adianti atualizar a página ativa.
            $action = new TAction([self::class, 'onFiltrar'], $parametros);
            $form->addAction('Aplicar filtros', $action, 'fas:filter')->addStyleClass('rede-btn rede-btn-primary');
            self::mostrarModal('Filtros', $form);
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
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
        ] + $competencia['totais']['por_status']);
    }

    private function criarListagem(array $linhas, int $total, int $totalGeral, int $pagina, array $estado): TElement
    {
        $painel = new TElement('section');
        $painel->class = 'rede-table-card';
        $tituloId = 'nf-competencias-listagem-' . $estado['nf_view'];
        $painel->{'aria-labelledby'} = $tituloId;
        $titulo = TElement::tag('div', [
            TElement::tag('h2', self::icone('lista') . 'Lista de competências', ['id' => $tituloId]),
        ], ['class' => 'rede-table-heading']);
        $painel->add(TElement::tag('header', [
            $titulo,
            $this->criarPaginacao($total, $pagina, $estado),
        ], ['class' => 'rede-table-header']));
        $painel->add($total ? $this->criarTabela($linhas, $estado) : $this->estadoVazio($totalGeral > 0, $estado));
        return $painel;
    }

    private function criarPaginacao(int $total, int $pagina, array $estado): TElement
    {
        $paginas = max(1, intdiv($total + self::PAGINA - 1, self::PAGINA));
        $atualizar = new TActionLink(
            '<i class="fas fa-sync-alt rede-refresh-icon" aria-hidden="true"></i>' .
            '<i class="fas fa-check rede-refresh-check" aria-hidden="true"></i>',
            new TAction([$this, 'onReload'], ['rede_refresh' => '1'] + $estado)
        );
        $atualizar->addStyleClass('rede-btn rede-btn-secondary rede-btn-sm rede-btn-icon');
        $atualizar->title = 'Atualizar lista';
        $atualizar->{'aria-label'} = 'Atualizar lista';
        $atualizar->{'data-rede-refresh'} = '';
        $atualizar->{'data-rede-carry-search'} = '';

        return TElement::tag('nav', [
            $atualizar,
            $this->botaoPagina('<i class="fas fa-chevron-left" aria-hidden="true"></i> Anterior', $estado['offset'] - self::PAGINA, $pagina === 1, $estado),
            TElement::tag('span', "Página {$pagina} de {$paginas} · " . number_format($total, 0, ',', '.') . ' registro(s)', ['class' => 'rede-paginacao-info']),
            $this->botaoPagina('Próxima <i class="fas fa-chevron-right" aria-hidden="true"></i>', $estado['offset'] + self::PAGINA, $pagina === $paginas, $estado),
        ], ['class' => 'rede-paginacao rede-paginacao-top', 'aria-label' => 'Paginação da lista']);
    }

    private function botaoPagina(string $conteudo, int $offset, bool $desabilitado, array $estado): TElement
    {
        $classe = 'rede-btn rede-btn-secondary rede-btn-sm';
        if ($desabilitado)
        {
            return TElement::tag('button', $conteudo, ['type' => 'button', 'disabled' => 'disabled', 'class' => $classe]);
        }
        $link = new TActionLink($conteudo, new TAction([$this, 'onReload'], ['offset' => $offset] + $estado));
        $link->addStyleClass($classe);
        $link->{'data-rede-carry-search'} = '';
        return $link;
    }

    private function criarTabela(array $linhas, array $estado): TElement
    {
        $rolagem = new TElement('div');
        $rolagem->class = 'rede-table-wrap';
        $rolagem->{'aria-label'} = 'Listagem de competências';
        $rolagem->tabindex = 0;

        $grade = new BootstrapDatagridWrapper(new TDataGrid);
        $grade->class = 'table rede-table';
        $grade->{'aria-label'} = 'Competências de notas fiscais';
        $grade->style = 'width:100%';
        $formatos = [
            'competencia' => static function ($valor, $linha) use ($estado) {
                $link = new TActionLink('', self::acaoModal('onDetalhes', $linha->id, $estado));
                $link->addStyleClass('rede-cell-link');
                $link->{'data-rede-row-link'} = '';
                $link->add(TElement::tag('span', self::icone('calendario'), ['class' => 'rede-cell-icon']));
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
            $coluna->setAction(new TAction([$this, 'onReload'], ['order' => $campo, 'offset' => 0] + $estado));
            $coluna->setProperty('data-rede-carry-search', '1');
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
                $classe = self::TONS_CONTAGEM[$campo] ?? '';
                $coluna->setTransformer(static function ($valor) use ($classe) {
                    return TElement::tag('span', number_format((int) $valor, 0, ',', '.'), [
                        'class' => $classe && (int) $valor !== 0 ? 'rede-badge rede-badge-count ' . $classe : 'rede-count',
                    ]);
                });
            }
            $grade->addColumn($coluna);
        }
        $grade->createModel();

        foreach ($linhas as $linha)
        {
            $grade->addItem($linha)->{'data-rede-row'} = $linha->id;
        }
        $rolagem->add($grade);
        return $rolagem;
    }

    private function estadoVazio(bool $temCompetencias, array $estado): TElement
    {
        $vazio = new TElement('div');
        $vazio->class = 'rede-empty-state';
        $vazio->add(TElement::tag('span', self::icone('calendario'), ['class' => 'rede-empty-icon']));
        if ($temCompetencias)
        {
            $vazio->add(TElement::tag('h3', 'Nenhum resultado encontrado'));
            $vazio->add(TElement::tag('p', 'Experimente alterar os filtros da pesquisa.'));
            $limpar = new TActionLink('Limpar filtros', $this->acaoLimpar($estado));
            $limpar->addStyleClass('rede-btn rede-btn-secondary');
            $vazio->add($limpar);
        }
        else
        {
            $vazio->add(TElement::tag('h3', 'Nenhuma competência cadastrada'));
            if (NfCompetenciasService::usuarioAutorizado('onAbrir'))
            {
                $vazio->add(TElement::tag('p', 'Abra a primeira competência para iniciar o acompanhamento das notas fiscais.'));
                $vazio->add(self::botaoNova('Criar primeira competência', $estado));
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
            if (self::idVista($param) !== '')
            {
                self::fecharModal(self::nomeFormulario(self::FORM_EDICAO, $param));
            }
            TApplication::loadPage('NfCooperadosList', 'onShow', ['nf_competencias_id' => (int) ($param['id'] ?? 0)]);
            return;
        }
        TToast::show('info', 'O acompanhamento de entregas estará disponível na próxima etapa.', 'topRight', 'fas:info-circle');
    }

    public static function onDetalhes($param)
    {
        try
        {
            $id = (int) self::texto($param, 'id');
            if ($id <= 0)
            {
                throw new Exception('Selecione uma competência.');
            }
            $estado = self::estado($param);
            $competencia = NfCompetenciasService::obterCompetencia($id);
            $codigo = $competencia['status_codigo'];
            $aberta = $codigo === NfCompetenciasService::COMPETENCIA_ABERTA;
            $editavel = $aberta && NfCompetenciasService::usuarioAutorizado(NfCompetenciasService::PERMISSAO_EDITAR);
            $form = self::formModal(self::nomeFormulario(self::FORM_EDICAO, $estado));

            $periodo = new TEntry('competencia');
            $periodo->setValue(self::formatarCompetencia($competencia['competencia']));
            $periodo->setEditable(false);
            $periodo->setSize('100%');
            $limite = new TEntry('data_limite');
            $limite->setProperty('type', 'date');
            $limite->setValue($competencia['data_limite']);
            $limite->setEditable($editavel);
            $limite->setSize('100%');
            $status = new TEntry('status_atual');
            $status->setValue($competencia['status_nome'] ?? self::STATUS[$codigo] ?? '—');
            $status->setEditable(false);
            $status->setSize('100%');

            $campos = $form->addFields(
                [self::rotuloCampo('Competência', $periodo), $periodo],
                [self::rotuloCampo('Data limite', $limite), $limite],
                [self::rotuloCampo('Status atual', $status), $status]
            );
            $campos->class = 'rede-form-stacked-fields';
            $campos->layout = ['col-12 col-sm-4', 'col-12 col-sm-4', 'col-12 col-sm-4'];

            $observacao = self::area('observacao');
            $observacao->setValue($competencia['observacao']);
            $observacao->setEditable($editavel);
            $linha = $form->addFields([self::rotuloCampo('Observação (opcional)', $observacao), $observacao]);
            $linha->class = 'rede-form-stacked-fields';
            $linha->layout = ['col-12'];

            $resumo = TElement::tag('section', [
                TElement::tag('h2', 'Resumo da competência'),
                self::totais($competencia['totais']),
            ], ['class' => 'nf-edicao-resumo']);
            $form->addContent([$resumo])->layout = ['col-12'];

            $form->addActionLink('Acompanhar entregas', self::acaoModal('onAcompanhar', $id, $estado), 'fas:list')
                ->addStyleClass('rede-btn rede-btn-secondary');
            if ($aberta && NfCompetenciasService::usuarioAutorizado('onEncerrar'))
            {
                $form->addActionLink('Encerrar competência', self::acaoModal('onConfirmarEncerramento', $id, $estado), 'fas:lock')
                    ->addStyleClass('rede-btn rede-btn-secondary');
            }
            elseif ($codigo === NfCompetenciasService::COMPETENCIA_ENCERRADA
                && NfCompetenciasService::usuarioAutorizado(NfCompetenciasService::PERMISSAO_REABRIR))
            {
                $form->addActionLink('Reabrir competência', self::acaoModal('onReabrir', $id, $estado), 'fas:lock-open')
                    ->addStyleClass('rede-btn rede-btn-primary');
            }
            if ($editavel)
            {
                self::campoOculto($form, 'id', $id);
                self::acaoFormulario($form, 'Salvar alterações', 'onSalvarEdicao', 'fas:save', $estado);
            }

            $descricao = $editavel
                ? 'Atualize o prazo de entrega e a observação da competência.'
                : 'Consulte o prazo, a observação e os indicadores da competência.';
            self::mostrarModal('Editar competência', $form, $descricao, true, 'nf-competencias-edicao');
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
    }

    public static function onSalvarEdicao($param = [])
    {
        try
        {
            self::exigirPermissao(NfCompetenciasService::PERMISSAO_EDITAR);
            $formulario = self::nomeFormulario(self::FORM_EDICAO, $param);
            self::validarEnvio($formulario);
            $alterada = NfCompetenciasService::atualizarCompetencia(
                (int) self::texto($_POST, 'id'),
                self::texto($_POST, 'data_limite'),
                self::texto($_POST, 'observacao')
            );
            self::concluir($formulario, $alterada ? 'Competência atualizada.' : 'Nenhuma alteração para salvar.', $param);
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
            $form = self::formModal(self::nomeFormulario(self::FORM_ABERTURA, $param));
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

            $periodo = $form->addFields(
                [self::rotuloCampo('Competência', $competencia), $competencia],
                [self::rotuloCampo('Data limite', $limite), $limite]
            );
            $periodo->class = 'rede-form-stacked-fields';
            $periodo->layout = ['col-12 col-sm-6', 'col-12 col-sm-6'];

            $observacoes = $form->addFields([self::rotuloCampo('Observação (opcional)', $observacao), $observacao]);
            $observacoes->class = 'rede-form-stacked-fields';
            $observacoes->layout = ['col-12'];
            $form->addContent([self::resumoAbertura($previa)])->layout = ['col-12'];

            self::acaoFormulario($form, 'Abrir competência', 'onAbrir', 'fas:plus', $param);
            self::mostrarModal(
                'Nova competência',
                $form,
                'Defina o período e o prazo limite para recebimento das notas fiscais.',
                true,
                'nf-competencias-abertura'
            );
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
            $formulario = self::nomeFormulario(self::FORM_ABERTURA, $param);
            self::validarEnvio($formulario);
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
            self::concluir($formulario, 'Competência aberta. Obrigações geradas: ' . $resultado['obrigacoes_geradas'] . '.', $param);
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
            $form = self::formModal(self::nomeFormulario(self::FORM_ENCERRAMENTO, $param));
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
                self::acaoFormulario($form, 'Confirmar encerramento', $metodo, 'fas:lock', $param);
            }
            self::fecharModal(self::nomeFormulario(self::FORM_EDICAO, $param));
            self::mostrarModal('Encerrar ' . self::formatarCompetencia($previa['competencia']), $form);
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
    }

    public static function onEncerrar($param = [])
    {
        self::encerrar(false, $param);
    }

    public static function onEncerrarComPendencias($param = [])
    {
        self::encerrar(true, $param);
    }

    private static function encerrar(bool $comPendencias, array $param): void
    {
        try
        {
            self::exigirPermissao('onEncerrar');
            if ($comPendencias)
            {
                self::exigirPermissao(NfCompetenciasService::PERMISSAO_ENCERRAR_COM_PENDENCIAS);
            }
            $formulario = self::nomeFormulario(self::FORM_ENCERRAMENTO, $param);
            self::validarEnvio($formulario);
            NfCompetenciasService::encerrarCompetencia(
                (int) self::texto($_POST, 'id'),
                true,
                $comPendencias ? (int) self::texto($_POST, 'pendencias') : 0,
                self::texto($_POST, 'observacao')
            );
            self::concluir($formulario, 'Competência encerrada.', $param);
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
            $form = self::formModal(self::nomeFormulario(self::FORM_REABERTURA, $param));
            self::campoOculto($form, 'id', $competencia['id']);
            self::campoModal($form, 'Justificativa', self::area('justificativa'));
            self::acaoFormulario($form, 'Confirmar reabertura', 'onSalvarReabertura', 'fas:lock-open', $param);
            self::fecharModal(self::nomeFormulario(self::FORM_EDICAO, $param));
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
            $formulario = self::nomeFormulario(self::FORM_REABERTURA, $param);
            self::validarEnvio($formulario);
            NfCompetenciasService::reabrirCompetencia((int) self::texto($_POST, 'id'), self::texto($_POST, 'justificativa'));
            self::concluir($formulario, 'Competência reaberta.', $param);
        }
        catch (Throwable $erro)
        {
            self::mostrarErro($erro);
        }
    }

    private static function formModal(string $nome, string $fechar = 'Cancelar'): BootstrapFormBuilder
    {
        $form = new BootstrapFormBuilder($nome);
        $form->setProperty('class', 'rede-form');
        $botao = $form->addButton($fechar, 'RedeSystem.modal.close(this)', '');
        $botao->setTagName('button');
        $botao->setProperty('type', 'button');
        $botao->addStyleClass('rede-btn rede-btn-secondary');
        return $form;
    }

    private static function acaoFormulario(BootstrapFormBuilder $form, string $rotulo, string $metodo, string $icone, array $param): void
    {
        $form->enableCSRFProtection();
        $estado = ['nf_view' => self::idVista($param)] + self::estado($param);
        $form->addAction($rotulo, self::acaoModal($metodo, null, $estado), $icone)->addStyleClass('rede-btn rede-btn-primary');
    }

    private static function mostrarModal(
        string $titulo,
        BootstrapFormBuilder $form,
        string $descricao = '',
        bool $largo = false,
        string $classe = ''
    ): void
    {
        $janela = TWindow::create($titulo, $largo ? 850 : 520, null);
        if (!$largo)
        {
            $janela->setMinWidth(0.94, 520);
        }
        $tamanho = $largo ? ' rede-modal-lg' : '';
        $janela->setDialogClass(trim('rede-modal nf-competencias-modal' . $tamanho . ' ' . $classe));
        $janela->window_name = $form->getName();
        $janela->setProperty('name', $form->getName());
        if ($descricao !== '')
        {
            $janela->add(TElement::tag('p', self::escapar($descricao), ['class' => 'rede-modal-description']));
        }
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

    private static function concluir(string $formulario, string $mensagem, array $param): void
    {
        TSession::setValue('csrf_token_' . $formulario, null);
        self::fecharModal($formulario);
        TToast::show('success', $mensagem, 'topRight', 'fas:check');
        $estado = self::estado($param);
        if (self::idVista($param) === '')
        {
            unset($estado['target_container']);
        }
        TApplication::loadPage(__CLASS__, 'onReload', $estado);
    }

    private static function nomeFormulario(string $base, array $param): string
    {
        $vista = self::idVista($param);
        return $vista === '' ? $base : $base . '_' . $vista;
    }

    private static function fecharModal(string $formulario): void
    {
        TScript::create('RedeSystem.modal.close(document.getElementById(' . json_encode($formulario) . '));');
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

    private static function resumoAbertura(array $previa): TElement
    {
        $indicadores = [
            [
                'Cooperados obrigatórios',
                $previa['obrigatorios'],
                'Receberão automaticamente uma pendência de nota fiscal.',
                'rede-tone-success',
            ],
            [
                'Cooperados não obrigatórios',
                $previa['nao_obrigatorios'],
                'Não serão incluídos na competência de notas fiscais.',
                'rede-tone-muted',
            ],
        ];
        $lista = TElement::tag('dl', [], ['class' => 'nf-abertura-indicadores']);
        foreach ($indicadores as [$rotulo, $valor, $descricao, $tom])
        {
            $lista->add(TElement::tag('div', [
                TElement::tag('dt', [
                    TElement::tag('span', self::icone('usuarios'), ['class' => 'nf-abertura-resumo-icone']),
                    TElement::tag('span', $rotulo),
                ]),
                TElement::tag('dd', [
                    TElement::tag('strong', number_format($valor, 0, ',', '.')),
                    TElement::tag('span', $descricao),
                ]),
            ], ['class' => 'nf-abertura-card ' . $tom]));
        }

        return TElement::tag('section', [
            TElement::tag('h2', 'Resumo da abertura'),
            $lista,
            TElement::tag('p', [
                'Total de cooperados ativos · ',
                TElement::tag('strong', number_format($previa['total_ativos'], 0, ',', '.')),
            ], ['class' => 'rede-note rede-text-muted']),
        ], ['class' => 'nf-abertura-resumo']);
    }

    private static function progresso(float $valor, int $resolvidas, int $dispensadas, int $total): TElement
    {
        $escala = 100 / max(1, $total);
        $larguraConcluidas = ($resolvidas - $dispensadas) * $escala;
        $larguraDispensadas = $dispensadas * $escala;
        return TElement::tag('div', [
            TElement::tag('div', [
                TElement::tag('strong', number_format($valor, 0, ',', '.') . '%'),
            ], ['class' => 'rede-progress-label', 'aria-hidden' => 'true']),
            TElement::tag('div', [
                TElement::tag('span', '', ['class' => 'rede-progress-segment rede-tone-success', 'style' => "width:{$larguraConcluidas}%"]),
                TElement::tag('span', '', ['class' => 'rede-progress-segment rede-tone-muted', 'style' => "width:{$larguraDispensadas}%"]),
            ], [
                'class' => 'rede-progress-track', 'role' => 'progressbar', 'aria-label' => 'Progresso de conclusão',
                'aria-valuemin' => 0, 'aria-valuemax' => 100, 'aria-valuenow' => $valor,
                'aria-valuetext' => "$resolvidas de $total obrigações resolvidas",
            ]),
        ], ['class' => 'rede-progress']);
    }

    private static function status(string $nome, ?string $codigo): TElement
    {
        $tom = $codigo === NfCompetenciasService::COMPETENCIA_ABERTA ? 'rede-tone-success' : 'rede-tone-muted';
        return TElement::tag('span', self::escapar($nome), ['class' => 'rede-badge rede-badge-status ' . $tom]);
    }

    private static function acaoModal(string $metodo, ?int $id = null, array $estado = []): TAction
    {
        $param = ['register_state' => 'false'];
        if ($id !== null)
        {
            $param['id'] = $id;
        }
        return new TAction([self::class, $metodo], $param + $estado);
    }

    private static function campoOculto(BootstrapFormBuilder $form, string $nome, int $valor): void
    {
        $campo = new THidden($nome);
        $campo->setValue($valor);
        $form->addFields([$campo]);
    }

    private static function campoModal(BootstrapFormBuilder $form, string $rotulo, TField $campo): void
    {
        $form->addFields([self::rotuloCampo($rotulo, $campo)], [$campo])->layout = ['col-12 rede-field-label', 'col-12 rede-field-control'];
    }

    private static function rotuloCampo(string $rotulo, TField $campo): TLabel
    {
        $label = new TLabel($rotulo);
        $label->setProperty('for', $campo->getId());
        return $label;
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
        return TElement::tag('p', self::escapar($mensagem), ['class' => 'rede-alert rede-tone-' . $tipo]);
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
        return '<svg class="rede-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . self::ICONES[$nome] . '</svg>';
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
        if (!$erro instanceof PDOException)
        {
            return $erro->getMessage();
        }

        self::registrarErroTecnico($erro);
        $mensagem = 'Não foi possível consultar ou atualizar as competências.';
        $config = AdiantiApplicationConfig::get();
        if (!empty($config['general']['debug']))
        {
            $mensagem .= ' Detalhe técnico: ' . $erro->getMessage();
        }
        return $mensagem;
    }

    /**
     * Registra a exceção original no log de erros do PHP (visível em
     * Administração > Logs). A pilha é montada sem os argumentos das chamadas,
     * para não gravar credenciais de conexão nem dados enviados pelo usuário.
     */
    private static function registrarErroTecnico(Throwable $erro): void
    {
        $pilha = [];
        foreach ($erro->getTrace() as $indice => $quadro)
        {
            $pilha[] = sprintf('#%d %s(%s): %s%s%s()', $indice, $quadro['file'] ?? '[interno]', $quadro['line'] ?? '?',
                $quadro['class'] ?? '', $quadro['type'] ?? '', $quadro['function'] ?? '');
        }
        $info = $erro instanceof PDOException ? ($erro->errorInfo ?? []) : [];
        $anterior = $erro->getPrevious();

        error_log('[NfCompetenciasList] ' . json_encode([
            'usuario_id' => TSession::getValue('userid'),
            'excecao' => get_class($erro),
            'sqlstate' => $info[0] ?? (string) $erro->getCode(),
            'codigo_driver' => $info[1] ?? null,
            'mensagem' => $erro->getMessage(),
            'origem' => $erro->getFile() . ':' . $erro->getLine(),
            'anterior' => $anterior ? get_class($anterior) . ': ' . $anterior->getMessage() : null,
            'pilha' => $pilha,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private static function mostrarErro(Throwable $erro): void
    {
        new TMessage('error', self::escapar(self::mensagemErro($erro)));
    }
}
