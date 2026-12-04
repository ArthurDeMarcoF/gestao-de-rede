# Gestão de Rede

## Estrutura

Antes de criar ou modificar um arquivo, confirme sua localização real no projeto. Não crie cópias em diretórios alternativos.

- CSS: `app/lib/include/css/`. JavaScript: `app/lib/include/js/`.
- Telas do módulo de notas fiscais: `app/control/nf_e/` (`NfCompetenciasList`, `NfCooperadosList`).
- Serviços do módulo: `app/service/` (`NfCompetenciasService`, `NfNotasService`, `NfIntegracaoService`, `NfStatus`).
- O Builder gera `app/model/`, os scripts de `app/database/` e `app/templates/*/libraries_user.html`. Não altere esses arquivos sem necessidade.

## Padrão visual

Consulte os componentes existentes antes de desenvolver ou alterar uma tela. Use classes com prefixo `rede-` e variáveis com prefixo `--rede-` para componentes compartilhados. Use classes próprias só para particularidades da tela.

- `redeTokens.css` concentra a paleta, a tipografia, os espaçamentos e os temas claro e escuro. `redeUtils.css` oferece botões, ícones, status, badges e utilitários.
- `redeList.css` fornece cabeçalhos, cards, filtros, tabela, paginação, estados vazios e progresso. `redeForm.css` padroniza campos e ações. `redeModal.css` adapta os modais nativos.
- `redeSystem.js` inicializa componentes por container e oculta a barra de abas das telas marcadas com `data-rede-hide-tabs`. `redeList.js` oferece pesquisa com debounce, linhas clicáveis e acesso às ordenações pelo teclado. `redeModal.js` delega o fechamento ao componente nativo.

O Builder já inclui todos os arquivos de `app/lib/include/` no layout, em ordem própria. Por isso, scripts que dependem de `RedeSystem` devem se registrar com `(window.RedeSystemQueue = window.RedeSystemQueue || []).push(function (system) { ... })`. Nas telas, carregue as dependências compartilhadas antes dos arquivos da tela com `TPage::include_css('app/lib/include/css/...')` e `TPage::include_js('app/lib/include/js/...')`. Nas atualizações parciais, reutilize os recursos carregados e direcione a resposta ao container da instância. Consulte `NfCompetenciasList` como exemplo.

Mantenha `.rede-page` transparente, sem borda, sem sombra e com toda a largura disponível. Aplique fundos nos componentes internos e mantenha os seletores restritos a containers que adotam o padrão.

Reutilize os componentes e os comportamentos do design system e do Adianti. Evite duplicar estilos, eventos ou funcionalidades nativas. Mantenha apresentação e interação nos componentes de interface e as regras de negócio e validações obrigatórias no backend.

## Notas fiscais

- Não use tabelas de domínio nem `DMService`. Os ids de status ficam em `NfStatus` e precisam coincidir com os registros das tabelas `nf_*_status`.
- Os usuários reais ficam na conexão `permission`. Grave em `system_users_id` o id da sessão (`TSession::getValue('userid')`) e consulte nomes de usuário só pela conexão `permission`. Não recrie chaves estrangeiras nem JOINs com `system_users` no banco `databaserede`.
- Restrições e índices que o Builder não exporta ficam em `app/database/databaserede-nf-restricoes-mysql.sql`, para aplicação manual.
