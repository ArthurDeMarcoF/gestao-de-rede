(function (window, document) {
    'use strict';

    if (window.RedeSystem) {
        return;
    }

    const components = new Map();

    // Telas marcadas com [data-rede-hide-tabs] ocultam a barra de abas do Adianti
    // enquanto estão ativas. As abas não são fechadas: ao abrir outra tela o
    // conteúdo marcado sai de #adianti_div_content e a barra volta a ser exibida.
    function syncTabsBar() {
        const bar = document.querySelector('#adianti_content > .adianti_tabs_container');
        if (!bar) {
            return;
        }
        const hide = document.querySelector('#adianti_div_content [data-rede-hide-tabs]') !== null;
        if (hide !== bar.hasAttribute('data-rede-tabs-hidden')) {
            bar.toggleAttribute('data-rede-tabs-hidden', hide);
            bar.style.display = hide ? 'none' : '';
        }
    }

    function mount(node, component) {
        function initialize(element) {
            if (!component.mounted.has(element)) {
                component.mounted.add(element);
                component.initialize(element);
            }
        }

        if (node.matches?.(component.selector)) {
            initialize(node);
        }
        node.querySelectorAll(component.selector).forEach(initialize);
    }

    const observer = new MutationObserver(records => {
        for (const record of records) {
            for (const node of record.addedNodes) {
                if (node.nodeType === Node.ELEMENT_NODE) {
                    components.forEach(component => mount(node, component));
                }
            }
        }
        syncTabsBar();
    });

    window.RedeSystem = {
        register(name, selector, initialize) {
            if (components.has(name)) {
                return;
            }
            const component = { selector, initialize, mounted: new WeakSet() };
            components.set(name, component);
            mount(document, component);
        },

        debounce(callback, delay) {
            let timer;
            const cancel = () => window.clearTimeout(timer);
            const run = (...args) => {
                cancel();
                timer = window.setTimeout(() => callback(...args), delay);
            };
            run.cancel = cancel;
            return run;
        },
    };

    observer.observe(document.documentElement, { childList: true, subtree: true });
    syncTabsBar();
})(window, document);
