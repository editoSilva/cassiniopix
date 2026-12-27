/* "Depósito" do menu do perfil abre o modal, em vez de só ir para a carteira. O front Vue só existe compilado, por isso é feito por fora. */
(() => {
    const modal = () => document.getElementById('EclipeGaming')?.__vue_app__?.config.globalProperties.$pinia?._s.get('modal');

    // O item é achado pelo ícone: o texto muda com o idioma e "Saque" e "Minha Carteira" têm o mesmo link
    document.addEventListener('click', (e) => {
        const link = e.target.closest?.('a[href="/profile/wallet"]');
        if (!link?.querySelector('.fa-money-bill-trend-up') || e.ctrlKey || e.metaKey || e.shiftKey) return;
        const store = modal();
        if (!store) return;
        e.preventDefault();
        e.stopPropagation();
        store.setDepositModalStatus(true);
    }, true);
})();
