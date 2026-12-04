(window.RedeSystemQueue = window.RedeSystemQueue || []).push(function (system) {
    'use strict';

    if (system.modal) {
        return;
    }

    system.modal = {
        close(origin) {
            const modal = origin?.closest('.rede-modal');
            if (!modal) {
                return;
            }
            if (modal.classList.contains('ui-dialog')) {
                window.jQuery(modal.querySelector('.ui-dialog-content')).dialog('close');
            } else if (modal.classList.contains('modal')) {
                const instance = window.bootstrap?.Modal?.getInstance(modal);
                if (instance) {
                    instance.hide();
                } else if (window.jQuery?.fn.modal) {
                    window.jQuery(modal).modal('hide');
                }
            }
        },
    };

    window.addEventListener('resize', system.debounce(() => {
        const contents = window.jQuery('.rede-modal.ui-dialog.rede-modal-lg > .ui-dialog-content');
        contents.dialog('option', 'position', { my: 'center', at: 'center', of: window, collision: 'fit' });
    }, 80));
});
