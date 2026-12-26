/* Visitante que clica em um jogo ou modalidade vê o modal de entrar/cadastrar. O front Vue só existe compilado, por isso é feito por fora. */
(() => {
    const targets = '.item-game.group, a[href^="/games/play/"], a[href^="/modulos/"], a[href="/sports"], a[href="/casino/provider/all/category/sports"]';
    const store = (id) => document.getElementById('EclipeGaming')?.__vue_app__?.config.globalProperties.$pinia?._s.get(id);

    // Precisa rodar antes do modulos-menu.js, que também captura o clique em "Esportes"
    document.addEventListener('click', (e) => {
        if (!e.target.closest?.(targets)) return;
        const auth = store('auth');
        if (auth ? auth.isAuth : localStorage.getItem('token')) return;
        const modal = store('modal');
        if (!modal) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        modal.setLoginModalStatus(true);
    }, true);
})();
