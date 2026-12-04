(window.RedeSystemQueue = window.RedeSystemQueue || []).push(function (system) {
    'use strict';

    if (system.list) {
        return;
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
