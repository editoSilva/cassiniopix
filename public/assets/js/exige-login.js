/* Visitante que clica em um jogo, modalidade ou na página de afiliado vê o modal de entrar/cadastrar. O front Vue só existe compilado, por isso é feito por fora. */
(() => {
    const targets = '.item-game.group, a[href^="/games/play/"], a[href^="/modulos/"], a[href="/sports"], a[href="/casino/provider/all/category/sports"], a[href="/profile/affiliate"]';
    const store = (id) => document.getElementById('EclipeGaming')?.__vue_app__?.config.globalProperties.$pinia?._s.get(id);

    // No computador o menu lateral é fixo
    const closeSidebar = () => {
        if (window.innerWidth >= 1024) return;
        const app = document.getElementById('EclipeGaming')?.__vue_app__?.config.globalProperties;
        app?.$pinia?._s.forEach((item) => item.setSidebarStatus?.(false));
    };

    // Precisa rodar antes do modulos-menu.js, que também captura o clique em "Esportes"
    document.addEventListener('click', (e) => {
        if (!e.target.closest?.(targets)) return;
        const auth = store('auth');
        if (auth ? auth.isAuth : localStorage.getItem('token')) return;
        const modal = store('modal');
        if (!modal) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        closeSidebar();
        modal.setLoginModalStatus(true);
    }, true);

    // O menu do celular só fecha ao trocar de rota; clicar no item da página atual parecia não fazer nada
    document.addEventListener('click', (e) => {
        const link = e.target.closest?.('a.site-menu-item');
        if (link?.getAttribute('href') === location.pathname) closeSidebar();
    });
})();
