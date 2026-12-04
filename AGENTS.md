# Gestão de Rede

## Padrão visual

Consulte os componentes existentes antes de desenvolver ou alterar uma tela. Use classes com prefixo `rede-` e variáveis com prefixo `--rede-` para componentes compartilhados. Use classes próprias só para particularidades da tela.

- `lib/css/redeTokens.css` concentra a paleta, a tipografia, os espaçamentos e os temas. `redeUtils.css` oferece botões, ícones, status, badges e utilitários.
- `lib/css/redeList.css` fornece cabeçalhos, cards, filtros, tabela, paginação, estados vazios e progresso. `redeForm.css` padroniza campos e ações. `redeModal.css` adapta os modais nativos.
- `lib/js/redeSystem.js` inicializa componentes por container. `redeList.js` oferece pesquisa com debounce, linhas clicáveis e acesso às ordenações pelo teclado. `redeModal.js` delega o fechamento ao componente nativo.

Carregue as dependências compartilhadas antes dos arquivos da tela com `TPage::include_css()` e `TPage::include_js()`. Nas atualizações parciais, reutilize os recursos carregados e direcione a resposta ao container da instância. Consulte `NfCompetenciasList` como exemplo de integração.

Mantenha `.rede-page` transparente, sem borda, sem sombra e com toda a largura disponível. Aplique fundos nos componentes internos e mantenha os seletores restritos a containers que adotam o padrão.

Reutilize os componentes e os comportamentos do design system e do Adianti. Evite duplicar estilos, eventos ou funcionalidades nativas. Mantenha apresentação e interação nos componentes de interface e as regras de negócio e validações obrigatórias no backend.
