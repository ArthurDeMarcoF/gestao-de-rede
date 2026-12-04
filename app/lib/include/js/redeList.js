(window.RedeSystemQueue = window.RedeSystemQueue || []).push(function (system) {
    'use strict';

    if (system.list) {
        return;
    }

    function refresh(root, button, search) {
        const href = button.getAttribute('href');
        const action = new URL(href, document.baseURI);
        const target = document.getElementById(action.searchParams.get('target_container'));
        if (!target?.contains(root)) {
            return false;
        }
        if (button.getAttribute('aria-busy') === 'true') {
            return true;
        }

        const title = button.title;
        const submittedSearch = search?.value.trim();
        const url = href.includes('index.php') ? href.replace('index.php', 'engine.php') : `xhr-${href}`;
        button.setAttribute('aria-busy', 'true');
        button.setAttribute('aria-disabled', 'true');
        button.removeAttribute('data-rede-refresh-success');
        button.title = 'Atualizando...';

        function applyResponse(html, succeeded) {
            if (!root.isConnected || !target.contains(root)) {
                return;
            }

            const response = document.createElement('template');
            response.innerHTML = html || '';
            if (!succeeded || !response.content.querySelector('[data-rede-refresh-result="success"] [data-rede-refresh]')) {
                const message = Array.from(response.content.querySelectorAll('script:not([src])'))
                    .find(script => script.textContent.trimStart().startsWith('__adianti_error('));
                if (message) {
                    window.__adianti_parse_html(message.outerHTML);
                } else {
                    window.__adianti_error('Erro', window.__adianti_failure_message());
                }
                return;
            }
            if (search?.value.trim() !== submittedSearch) {
                return;
            }

            const restoreFocus = document.activeElement === button;
            // Render the partial response through Adianti without its page-wide loading overlay.
            window.__adianti_load_side_content(target.id, html);
            const refreshed = target.querySelector('[data-rede-refresh-result="success"] [data-rede-refresh]');
            if (refreshed) {
                refreshed.setAttribute('data-rede-refresh-success', '');
                if (restoreFocus) {
                    refreshed.focus({ preventScroll: true });
                }
                window.setTimeout(() => refreshed.removeAttribute('data-rede-refresh-success'), 1500);
            }
        }

        window.jQuery.get({ url, dataType: 'html' })
            .always(() => {
                button.title = title;
                button.removeAttribute('aria-busy');
                button.removeAttribute('aria-disabled');
            })
            .done(html => applyResponse(html, true))
            .fail(request => applyResponse(request.responseText, false));
        return true;
    }

    function connect(root, { searchField, searchDelay = 350 } = {}) {
        const form = root.querySelector('[data-rede-search]');
        const search = searchField && form?.elements.namedItem(searchField);
        const submit = form?.querySelector('[data-rede-search-submit]');
        const renderedSearch = search?.value.trim() ?? '';
        const debounce = system.debounce(() => {
            if (root.isConnected && root.getClientRects().length && search.value.trim() !== renderedSearch) {
                submit.click();
            }
        }, searchDelay);

        if (search && submit) {
            search.addEventListener('input', event => {
                if (!event.isComposing) {
                    debounce();
                }
            });
            search.addEventListener('compositionend', debounce);
            form.addEventListener('submit', event => {
                event.preventDefault();
                submit.click();
            });
            submit.addEventListener('click', event => {
                if (form.getAttribute('aria-busy') === 'true') {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    return;
                }
                // Track the native Adianti request dispatched by the button handler.
                const documentEvents = window.jQuery(document);
                const track = (_event, request) => {
                    form.setAttribute('aria-busy', 'true');
                    request.always(() => form.removeAttribute('aria-busy'));
                };
                documentEvents.one('ajaxSend.redeList', track);
                queueMicrotask(() => documentEvents.off('ajaxSend.redeList', track));
            }, true);

            // The Adianti response replaces the list after searching.
            if (search.hasAttribute('data-rede-search-focus') && root.getClientRects().length) {
                search.removeAttribute('data-rede-search-focus');
                search.focus({ preventScroll: true });
                search.setSelectionRange(search.value.length, search.value.length);
            }
        }

        root.addEventListener('click', event => {
            const link = event.target.closest('[data-rede-carry-search]');
            if (search && link && search.value.trim() !== renderedSearch) {
                const href = link.getAttribute('href');
                const action = new URL(href, document.baseURI);
                action.searchParams.set(searchField, search.value.trim());
                if (action.searchParams.has('offset')) {
                    action.searchParams.set('offset', '0');
                }
                link.setAttribute('href', href.split('?')[0] + action.search);
            }
            if (event.target.closest('a, button, th[generator="adianti"], [data-rede-row]')) {
                debounce.cancel();
            }

            const refreshButton = event.target.closest('[data-rede-refresh]');
            if (refreshButton && !event.defaultPrevented && refresh(root, refreshButton, search)) {
                event.preventDefault();
                event.stopPropagation();
                return;
            }

            const row = event.target.closest('[data-rede-row]');
            if (!row || event.defaultPrevented || event.target.closest('a, button, input, label, select, textarea, .rede-table-actions')) {
                return;
            }
            if (!window.getSelection()?.isCollapsed || event.ctrlKey || event.metaKey || event.shiftKey) {
                return;
            }
            row.querySelector('[data-rede-row-link]')?.click();
        });

        root.addEventListener('keydown', event => {
            const header = event.target.closest('th[generator="adianti"]');
            if (header && (event.key === 'Enter' || event.key === ' ')) {
                event.preventDefault();
                header.click();
            }
        });
    }

    system.list = { connect };
});
