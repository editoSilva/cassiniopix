/* Bandeiras e tradução do site. O front Vue só existe compilado e tem textos fixos em português,
   por isso eles são trocados na tela, com o dicionário de /assets/lang/{en,es}.js. */
(() => {
    const { current, all } = window.SBB_LANG;

    /* ---------- Tradução ---------- */
    const source = window.SBB_I18N;
    const dict = new Map(Object.entries(source?.dict || {}).map(([from, to]) => [from.toLowerCase(), to]));
    const patterns = (source?.patterns || []).map(([from, to]) => [new RegExp(from), to]);

    const translate = (text) => {
        const clean = text.trim().replace(/\s+/g, ' ');
        if (!/\p{L}/u.test(clean)) return null;
        let to = dict.get(clean.toLowerCase());
        if (to !== undefined) {
            if (clean.length > 3 && clean === clean.toUpperCase()) to = to.toUpperCase();
        } else {
            const match = patterns.find(([from]) => from.test(clean));
            if (!match) return null;
            to = clean.replace(match[0], match[1]);
        }
        return to === clean ? null : text.match(/^\s*/)[0] + to + text.match(/\s*$/)[0];
    };

    const ATTRIBUTES = ['placeholder', 'title', 'aria-label', 'alt'];
    const SKIP = 'script,style,textarea,.sbb-lang,[translate="no"]';
    const text = (node) => {
        if (node.parentElement?.closest(SKIP)) return;
        const to = translate(node.data);
        if (to !== null) node.data = to;
    };
    const attributes = (el) => ATTRIBUTES.forEach((name) => {
        const to = el.hasAttribute(name) ? translate(el.getAttribute(name)) : null;
        if (to !== null) el.setAttribute(name, to);
    });
    const walk = (root) => {
        if (root.nodeType === Node.TEXT_NODE) return text(root);
        if (root.nodeType !== Node.ELEMENT_NODE) return;
        attributes(root);
        const walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT);
        while (walker.nextNode()) walker.currentNode.nodeType === Node.TEXT_NODE ? text(walker.currentNode) : attributes(walker.currentNode);
    };

    /* ---------- Bandeiras ---------- */
    const flag = (code) => {
        const img = document.createElement('img');
        img.src = all[code].flag;
        img.alt = '';
        return img;
    };
    const selector = () => {
        const box = document.createElement('div');
        box.className = 'sbb-lang';
        const button = document.createElement('button');
        button.type = 'button';
        button.setAttribute('aria-label', { pt: 'Idioma', en: 'Language', es: 'Idioma' }[current] + ': ' + all[current].name);
        button.setAttribute('aria-expanded', 'false');
        button.append(flag(current));
        const list = document.createElement('ul');
        list.hidden = true;
        Object.keys(all).forEach((code) => {
            const a = document.createElement('a');
            a.lang = code;
            a.append(flag(code), all[code].name);
            if (code === current) a.setAttribute('aria-current', 'true');
            const li = document.createElement('li');
            li.append(a);
            list.append(li);
        });
        const toggle = (open) => {
            // A página muda sem recarregar, então o link é montado na hora
            if (open) list.querySelectorAll('a').forEach((a) => {
                const url = new URL(location.href);
                url.searchParams.set('lang', a.lang);
                a.href = url.pathname + url.search;
            });
            list.hidden = !open;
            button.setAttribute('aria-expanded', String(open));
        };
        button.addEventListener('click', () => toggle(list.hidden));
        document.addEventListener('click', (e) => { if (!box.contains(e.target)) toggle(false); });
        box.addEventListener('keydown', (e) => { if (e.key === 'Escape') { toggle(false); button.focus(); } });
        box.append(button, list);
        return box;
    };
    let box;
    const place = () => {
        if (box?.isConnected) return;
        // Topo do site (ao lado de Entrar ou da carteira) ou topo dos módulos
        const side = document.querySelector('nav.navbar .nav-menu .mx-auto.justify-between')?.lastElementChild || document.querySelector('body[data-module] > header');
        if (side) side[side.matches('header') ? 'append' : 'prepend'](box ??= selector());
    };

    if (dict.size) walk(document.body);
    place();
    // O observador roda antes de o navegador desenhar, então o português não chega a piscar
    new MutationObserver((changes) => {
        if (dict.size) changes.forEach((change) => {
            if (change.type === 'characterData') text(change.target);
            else if (change.type === 'attributes') attributes(change.target);
            else change.addedNodes.forEach(walk);
        });
        place();
    }).observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATTRIBUTES });
})();
