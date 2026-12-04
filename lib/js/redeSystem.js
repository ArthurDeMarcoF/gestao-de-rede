(function (window, document) {
    'use strict';

    if (window.RedeSystem) {
        return;
    }

    const components = new Map();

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
})(window, document);
