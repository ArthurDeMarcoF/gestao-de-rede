(function (system, window) {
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
})(window.RedeSystem, window);
