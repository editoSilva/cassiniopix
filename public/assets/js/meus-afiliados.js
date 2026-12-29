/* "Meus resultados" e "Meus afiliados" na página de afiliado: comissão gerada, quem o usuário indicou e os depósitos pagos de cada um.
   O front Vue só existe compilado, por isso é feito por fora. */
(() => {
    const money = (value) => value.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    const api = (path) => fetch('/api/profile/affiliates/referrals' + path, {
        headers: { Accept: 'application/json', Authorization: 'Bearer ' + localStorage.getItem('token') },
    }).then((response) => response.ok ? response.json() : Promise.reject(response.status));
    const el = (tag, className, ...children) => {
        const node = document.createElement(tag);
        node.className = className;
        node.append(...children);
        return node;
    };
    const retry = (action) => {
        const button = el('button', 'sbb-ref-more', 'Não foi possível carregar. Toque para tentar de novo.');
        button.type = 'button';
        button.addEventListener('click', () => { button.remove(); action(); });
        return button;
    };
    const literal = (node) => { node.translate = false; return node; };

    const row = (referral) => {
        const info = el('span', 'sbb-ref-info', literal(el('strong', '', referral.name)));
        if (referral.commission) info.append(el('small', 'sbb-ref-commission', el('span', '', 'Comissão'), ' ', el('span', '', money(referral.commission))));
        if (referral.date) info.append(el('small', '', el('span', '', 'Desde'), ' ', el('span', '', referral.date)));
        if (!referral.deposits_count) {
            return el('div', 'sbb-ref-row', el('div', 'sbb-ref-head', info, el('span', 'sbb-ref-none', 'Sem depósitos')));
        }

        const list = el('div', 'sbb-ref-deposits');
        const head = el('summary', 'sbb-ref-head', info,
            el('span', 'sbb-ref-value', el('strong', '', money(referral.deposits_total)), el('small', '', referral.deposits_count + '×')));
        const details = el('details', 'sbb-ref-row', head, list);
        const load = () => api(`/${referral.id}/deposits`)
            .then(({ deposits }) => list.replaceChildren(...deposits.map((deposit) =>
                el('div', '', el('span', '', deposit.date), el('span', '', money(deposit.amount))))))
            .catch(() => list.replaceChildren(retry(load)));
        details.addEventListener('toggle', () => { if (details.open && !list.childElementCount) load(); });
        return details;
    };

    const create = () => {
        const results = el('div', 'sbb-ref-totals');
        const totals = el('div', 'sbb-ref-totals');
        const cards = (items) => items.map(([label, value]) => el('div', '', el('span', '', label), el('strong', '', String(value))));
        const list = el('div', '');
        const section = el('section', 'sbb-ref', el('h2', '', 'Meus resultados'), results, el('h2', '', 'Meus afiliados'), totals, list);
        const load = (page) => api('?page=' + page).then((data) => {
            if (page === 1) {
                // A página mostra a comissão salva no login; troca pela atual
                const auth = document.getElementById('EclipeGaming').__vue_app__.config.globalProperties.$pinia._s.get('auth');
                if (auth?.user && Object.entries(data.rates).some(([key, value]) => Number(auth.user[key]) !== Number(value))) {
                    auth.setUser({ ...auth.user, ...data.rates });
                }
                const { commission, revshare, cpa, bets, today_signups, today_deposits } = data.results;
                results.replaceChildren(...cards([['Comissão por revshare', money(revshare)], ['Comissão por CPA', money(cpa)],
                    ['Cadastros hoje', today_signups], ['Depósitos hoje', money(today_deposits)],
                    ['Apostas perdidas', money(bets)], ['Comissão total gerada', money(commission)]]));
                totals.replaceChildren(...cards([['Afiliados', data.total], ['Depositaram', data.depositors], ['Total depositado', money(data.deposits_total)]]));
                if (!data.total) list.append(el('p', '', 'Você ainda não tem afiliados. Compartilhe seu link de referência.'));
            }
            list.append(...data.referrals.map(row));
            if (data.next_page) {
                const more = el('button', 'sbb-ref-more', 'Ver mais');
                more.type = 'button';
                more.addEventListener('click', () => { more.remove(); load(data.next_page); });
                list.append(more);
            }
        }).catch(() => list.append(retry(() => load(page))));
        load(1);
        return section;
    };

    const place = () => {
        // A grade da página só existe depois que a carteira carrega
        const wrapper = document.getElementById('referenceRewardsEl')?.previousElementSibling;
        if (!wrapper?.firstElementChild?.classList.contains('grid') || wrapper.querySelector('.sbb-ref')) return;
        wrapper.append(create());
    };

    let queued = false;
    const queue = () => { if (!queued) { queued = true; setTimeout(() => { queued = false; place(); }, 60); } };
    document.addEventListener('DOMContentLoaded', () => { new MutationObserver(queue).observe(document.body, { childList: true, subtree: true }); queue(); });
})();
