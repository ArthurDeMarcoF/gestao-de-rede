(function (system) {
    'use strict';

    system.register('nfCompetencias', '[data-nf-competencias]', root => {
        system.list.connect(root, { searchField: 'busca' });
    });
})(window.RedeSystem);
