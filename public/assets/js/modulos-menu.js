/* Coloca os módulos no menu lateral e na home. O front Vue só existe compilado, por isso é feito por fora. */
(() => {
    const modules = window.SBB_MODULOS || {};
    const slugs = Object.keys(modules);

    // Com esportes desligado no painel, some com os links "Esportes" do front antigo
    if (!modules.esportes) {
        const style = document.createElement('style');
        style.textContent = 'a[href="/sports"], a[href="/casino/provider/all/category/sports"] { display: none !important; }';
        document.head.append(style);
    }
    if (!slugs.length) return;

    const link = (slug, className) => {
        const a = document.createElement('a');
        a.href = '/modulos/' + slug;
        a.className = className;
        const icon = document.createElement('i');
        icon.textContent = modules[slug].icon;
        const name = document.createElement('span');
        name.textContent = modules[slug].name;
        a.append(icon, name);
        return a;
    };
    const block = (className, itemClass) => {
        const div = document.createElement('div');
        div.className = className;
        slugs.forEach((slug) => div.append(link(slug, itemClass)));
        return div;
    };

    let queued = false;
    const place = () => {
        queued = false;
        const item = document.querySelector('a.site-menu-item[href^="/casino/provider/"]');
        const side = item?.parentElement?.parentElement;
        if (side && !side.querySelector('.sbb-side')) side.append(block('sbb-side', 'site-menu-item sbb-side-item'));

        // Fica acima da fileira de ícones, fora da área que rola na horizontal
        let row = document.querySelector('a[href="/casino/provider/all/category/sports"]')?.parentElement;
        while (row?.parentElement && getComputedStyle(row.parentElement).display === 'flex' && row.parentElement.clientWidth <= innerWidth && getComputedStyle(row.parentElement).flexDirection === 'row') row = row.parentElement;
        if (row && !document.querySelector('.sbb-home')) row.before(block('sbb-home', 'sbb-home-item'));
    };
    const queue = () => { if (!queued) { queued = true; setTimeout(place, 60); } };
    document.addEventListener('DOMContentLoaded', () => { new MutationObserver(queue).observe(document.body, { childList: true, subtree: true }); queue(); });

    // "Esportes" do topo, do rodapé do celular e da home abre o módulo
    if (modules.esportes) document.addEventListener('click', (e) => {
        const a = e.target.closest('a[href="/sports"], a[href="/casino/provider/all/category/sports"]');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
        e.preventDefault();
        e.stopPropagation();
        location.href = '/modulos/esportes';
    }, true);
})();
