(function ($) {
    const linha = '.nf-competencias tr[data-nf-competencia]';
    const coluna = '.nf-competencias th[generator="adianti"]';

    $(document)
        .off('.nfCompetencias')
        .on('click.nfCompetencias', linha, function (event) {
            if (event.defaultPrevented || $(event.target).closest('a, button, .nf-acoes').length) {
                return;
            }

            const link = this.querySelector('.nf-link-competencia');
            if (link) link.click();
        })
        .on('keydown.nfCompetencias', coluna, function (event) {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                this.click();
            }
        });
})(jQuery);
