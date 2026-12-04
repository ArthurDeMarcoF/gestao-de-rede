(function ($) {
    const linha = '.nf-cooperados tr[data-nf-obrigacao]';
    const coluna = '.nf-cooperados th[generator="adianti"]';
    const card = '.nf-cooperados .nf-indicador[role="button"]';

    $(document)
        .off('.nfCooperados')
        // Clique na linha abre a conferência de notas (exceto sobre links e botões).
        .on('click.nfCooperados', linha, function (event) {
            if (event.defaultPrevented || $(event.target).closest('a, button, .nf-acoes').length) {
                return;
            }

            const link = this.querySelector('.nf-link-cooperado');
            if (link) link.click();
        })
        // Cabeçalhos ordenáveis e cards de filtro respondem a Enter e Espaço.
        .on('keydown.nfCooperados', coluna + ', ' + card, function (event) {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                this.click();
            }
        });
})(jQuery);
