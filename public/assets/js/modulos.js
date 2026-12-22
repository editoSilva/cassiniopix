(() => {
    'use strict';
    const module = document.body.dataset.module;
    const $ = (id) => document.getElementById(id);
    const esc = (v) => String(v).replace(/[&<>"']/g, (c) => '&#' + c.charCodeAt(0) + ';');
    const money = (cents) => (cents / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    const odd = (v) => v.toFixed(2);
    const cents = (v) => Math.round(parseFloat(String(v).replace(/\./g, (m, i, s) => (s.includes(',') ? '' : m)).replace(',', '.')) * 100) || 0;
    const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const state = { events: [], sport: null, slip: [], bets: [], stake: '10,00', busy: false };

    let timer;
    const toast = (text) => {
        $('toast').textContent = text;
        $('toast').classList.add('show');
        clearTimeout(timer);
        timer = setTimeout(() => $('toast').classList.remove('show'), 3500);
    };

    // Devolve os dados ou null (o erro já é mostrado ao usuário)
    async function api(path, body) {
        if (body && state.busy) return null;
        if (body) state.busy = true;
        try {
            const response = await fetch('/modulos/api/' + path, {
                method: body ? 'POST' : 'GET',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                body: body && JSON.stringify(body),
            });
            const data = await response.json().catch(() => ({}));
            if (response.ok) return data;
            toast(response.status === 419 ? 'Sua sessão expirou. Atualize a página.'
                : response.status === 429 ? 'Muitas tentativas. Aguarde um minuto.'
                : Object.values(data.errors || {})[0]?.[0] || 'Não foi possível concluir. Tente de novo.');
        } catch {
            toast('Sem conexão. Tente de novo.');
        } finally {
            if (body) state.busy = false;
        }
        return null;
    }

    function sync(data, showBalance = true) {
        if (showBalance) $('balance').textContent = money(data.balance);
        state.bets = data.bets;
        $('bets').innerHTML = state.bets.map((bet) => `<div class="bet">
            <div class="row"><b>${bet.selections ? (bet.selections.length > 1 ? 'Múltipla' : 'Simples') + ' @ ' + odd(bet.odd) : esc(bet.label)}</b><span class="tag ${esc(bet.status)}">${esc(bet.status)}</span></div>
            ${(bet.selections || []).map((s) => `<small>${s.won === true ? '✓ ' : s.won === false ? '✗ ' : ''}${esc(s.event)}: ${esc(s.pick)}</small>`).join('')}
            <small>Apostou ${money(bet.stake)} · ${bet.status === 'aberta' ? 'pode ganhar ' + money(bet.potential) : 'recebeu ' + money(bet.payout)}</small>
            ${bet.status === 'aberta' ? `<button type="button" class="ghost" data-settle="${esc(bet.id)}">Simular resultado</button>` : ''}
        </div>`).join('') || '<p class="empty">Nenhuma aposta ainda.</p>';
    }

    /* ---------- Esportes e vaquejada ---------- */
    const when = (iso) => {
        const date = new Date(iso);
        const day = date.toDateString() === new Date().toDateString() ? 'Hoje' : date.toLocaleDateString('pt-BR', { weekday: 'short', day: '2-digit', month: '2-digit' });
        return day + ', ' + date.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    };

    function renderEvents() {
        const sports = [...new Set(state.events.map((e) => e.sport))];
        const list = state.events.filter((e) => !state.sport || e.sport === state.sport);
        $('app').innerHTML = `<div class="chips">${['', ...sports].map((s) => `<button type="button" class="chip ${(state.sport || '') === s ? 'on' : ''}" data-sport="${esc(s)}">${esc(s || 'Todos')}</button>`).join('')}</div>` +
            (list.map((e) => `<article class="event"><div class="meta"><span>${esc(e.sport)} · ${esc(e.league)}</span><span>${when(e.starts_at)}</span></div><h3>${esc(e.title)}</h3>
            ${e.markets.map((m) => `<div class="market"><span>${esc(m.name)}</span><div class="odds">${m.picks.map((p) => {
                const on = state.slip.some((s) => s.event === e.id && s.market === m.key && s.pick === p.key);
                return `<button type="button" class="odd ${on ? 'on' : ''}" aria-pressed="${on}" data-event="${esc(e.id)}" data-market="${esc(m.key)}" data-pick="${esc(p.key)}"><span>${esc(p.name)}</span><b>${odd(p.odd)}</b></button>`;
            }).join('')}</div></div>`).join('')}</article>`).join('') || '<p class="empty">Nenhum evento aberto agora.</p>');
    }

    const slipOdd = () => state.slip.reduce((total, s) => total * s.odd, 1);
    const updateReturn = () => { const el = $('return'); if (el) el.textContent = money(Math.round(cents(state.stake) * +slipOdd().toFixed(2))); };

    function renderSlip() {
        $('slip').innerHTML = '<h2>Cupom de aposta</h2>' + (state.slip.length ? state.slip.map((s, i) => `<div class="pick"><div><b>${esc(s.name)}</b><small>${esc(s.title)}</small></div><div><b>${odd(s.odd)}</b><button type="button" class="x" data-remove="${i}" aria-label="Remover">✕</button></div></div>`).join('') +
            `<label for="stake">Valor da aposta (R$)</label><input id="stake" inputmode="decimal" value="${esc(state.stake)}">
            <div class="total"><span>Odd total</span><b>${odd(slipOdd())}</b></div><div class="total"><span>Retorno possível</span><b id="return"></b></div>
            <button type="button" class="go" id="place">Apostar</button>` : '<p class="empty">Toque em uma odd para montar sua aposta.</p>');
        updateReturn();
    }

    function togglePick(d) {
        const event = state.events.find((e) => e.id === d.event);
        const market = event.markets.find((m) => m.key === d.market);
        const pick = market.picks.find((p) => p.key === d.pick);
        const same = state.slip.some((s) => s.event === d.event && s.market === d.market && s.pick === d.pick);
        const rest = state.slip.filter((s) => s.event !== d.event);
        if (!same && rest.length >= 10) return toast('O cupom aceita até 10 seleções.');
        state.slip = same ? rest : [...rest, { event: d.event, market: d.market, pick: d.pick, name: pick.name, title: event.title, odd: pick.odd }];
        renderEvents();
        renderSlip();
    }

    async function placeBet() {
        const data = await api(module + '/apostas', { stake: cents(state.stake), selections: state.slip.map(({ event, market, pick }) => ({ event, market, pick })) });
        if (!data) return;
        state.slip = [];
        renderEvents();
        renderSlip();
        sync(data);
        toast('Aposta de demonstração registrada.');
    }

    /* ---------- Bingo ---------- */
    function renderBingo(config) {
        $('app').innerHTML = `<div class="panel"><div class="form">
            <div><label>Cartelas</label><div class="chips" data-group="cards">${Array.from({ length: config.max_cards }, (_, i) => `<button type="button" class="chip ${i ? '' : 'on'}" data-value="${i + 1}">${i + 1}</button>`).join('')}</div></div>
            <div><label>Valor por cartela</label><div class="chips" data-group="price">${config.prices.map((p, i) => `<button type="button" class="chip ${i ? '' : 'on'}" data-value="${p}">${money(p)}</button>`).join('')}</div></div>
            </div><button type="button" class="go" id="bingo-play">Jogar bingo</button>
            <p class="rules">São ${config.balls} bolas por rodada. 1 linha paga ${config.prizes['1']}x, 2 linhas ${config.prizes['2']}x, 3 ou mais ${config.prizes['3']}x e cartela cheia ${config.prizes.full}x o valor da cartela. Valem linhas, colunas e diagonais.</p></div>
            <div class="balls" id="balls"></div><div class="cards" id="cards"></div><div id="result"></div>`;
    }
    const group = (name) => +document.querySelector(`[data-group="${name}"] .on`).dataset.value;

    async function playBingo(button) {
        const data = await api('bingo/jogar', { cards: group('cards'), price: group('price') });
        if (!data) return;
        button.disabled = true;
        const { balls, cards, payout } = data.round;
        $('result').innerHTML = $('balls').innerHTML = '';
        $('cards').innerHTML = cards.map((card, n) => `<div class="card"><div class="grid">${[...'BINGO'].map((l) => `<b>${l}</b>`).join('')}${[0, 1, 2, 3, 4].map((row) => card.numbers.map((col) => `<span data-card="${n}" data-n="${col[row]}" class="${col[row] ? '' : 'hit'}">${col[row] || '★'}</span>`).join('')).join('')}</div></div>`).join('');
        for (const ball of balls) {
            $('balls').insertAdjacentHTML('beforeend', `<span class="ball">${ball}</span>`);
            document.querySelectorAll(`#cards [data-n="${ball}"]`).forEach((el) => el.classList.add('hit'));
            if (!calm) await new Promise((r) => setTimeout(r, 110));
        }
        $('result').innerHTML = `<div class="msg ${payout ? 'win' : ''}">${payout ? 'Bingo! Você recebeu ' + money(payout) : 'Não foi dessa vez.'} (${cards.map((c, i) => `cartela ${i + 1}: ${c.lines} linha(s)`).join(', ')})</div>`;
        sync(data);
        button.disabled = false;
    }

    /* ---------- Jogo do bicho ---------- */
    const bicho = { config: null, type: 'grupo', range: 'primeiro', animal: 0 };
    const digits = { dezena: 2, centena: 3, milhar: 4 };

    function renderBicho() {
        const { payouts, animals, icons } = bicho.config;
        $('app').innerHTML = `<div class="panel"><div class="chips">${Object.keys(payouts).map((t) => `<button type="button" class="chip ${t === bicho.type ? 'on' : ''}" data-type="${t}">${t[0].toUpperCase() + t.slice(1)} · ${payouts[t]}x</button>`).join('')}</div>
            ${bicho.type === 'grupo' ? `<div class="animals">${animals.map((a, i) => `<button type="button" class="animal ${bicho.animal === i + 1 ? 'on' : ''}" data-animal="${i + 1}"><i>${icons[i]}</i>${esc(a)}<br><small>${[1, 2, 3, 4].map((k) => String((i * 4 + k) % 100).padStart(2, '0')).join(' ')}</small></button>`).join('')}</div>`
                : `<label for="number">Número (${digits[bicho.type]} dígitos)</label><input id="number" inputmode="numeric" maxlength="${digits[bicho.type]}" placeholder="${'0'.repeat(digits[bicho.type])}">`}
            <label>Onde vale</label><div class="chips">${[['primeiro', '1º prêmio'], ['cinco', '1º ao 5º']].map(([v, n]) => `<button type="button" class="chip ${v === bicho.range ? 'on' : ''}" data-range="${v}">${n}</button>`).join('')}</div>
            <label for="stake">Valor da aposta (R$)</label><input id="stake" inputmode="decimal" value="${esc(state.stake)}">
            <p class="rules">Do 1º ao 5º, o valor é dividido entre os cinco prêmios.</p><br><button type="button" class="go" id="bicho-play">Apostar e simular sorteio</button></div><div id="result"></div>`;
    }

    async function playBicho() {
        const number = bicho.type === 'grupo' ? String(bicho.animal) : $('number').value.trim();
        const data = await api('bicho/jogar', { type: bicho.type, range: bicho.range, number, stake: cents(state.stake) });
        if (!data) return;
        const { draw, payout } = data.round;
        $('result').innerHTML = `<div class="msg ${payout ? 'win' : ''}">${payout ? 'Deu! Você recebeu ' + money(payout) : 'Não foi dessa vez.'}</div><div class="draw">${draw.map((d, i) => `<div class="prize"><span>${i + 1}º</span><b>${esc(d.number)}</b><span>${bicho.config.icons[d.group - 1]} ${esc(bicho.config.animals[d.group - 1])}</span></div>`).join('')}</div>`;
        $('result').scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'nearest' });
        sync(data);
    }

    /* ---------- Eventos da tela ---------- */
    document.addEventListener('click', async (e) => {
        const el = e.target.closest('button');
        if (!el) return;
        const d = el.dataset;
        if (el.id === 'reset') { const r = await api('reiniciar', {}); if (r) { sync(r); toast('Saldo de demonstração reiniciado.'); } }
        else if (el.id === 'place') placeBet();
        else if (el.id === 'bingo-play') playBingo(el);
        else if (el.id === 'bicho-play') playBicho();
        else if (d.settle) { const r = await api(`apostas/${d.settle}/simular`, {}); if (r) sync(r); }
        else if (d.sport !== undefined) { state.sport = d.sport || null; renderEvents(); }
        else if (d.event) togglePick(d);
        else if (d.remove) { state.slip.splice(+d.remove, 1); renderEvents(); renderSlip(); }
        else if (d.value) { el.parentElement.querySelector('.on').classList.remove('on'); el.classList.add('on'); }
        else if (d.type) { bicho.type = d.type; renderBicho(); }
        else if (d.range) { bicho.range = d.range; el.parentElement.querySelector('.on').classList.remove('on'); el.classList.add('on'); }
        else if (d.animal) { bicho.animal = +d.animal; document.querySelector('.animal.on')?.classList.remove('on'); el.classList.add('on'); }
    });
    document.addEventListener('input', (e) => { if (e.target.id === 'stake') { state.stake = e.target.value; updateReturn(); } });

    (async () => {
        const data = await api(module);
        if (!data) { $('app').innerHTML = '<p class="empty">Não foi possível carregar. Atualize a página.</p>'; return; }
        sync(data);
        if (module === 'bingo') renderBingo(data.config);
        else if (module === 'bicho') { bicho.config = data.config; renderBicho(); }
        else { state.events = data.events; renderEvents(); renderSlip(); }
    })();
})();
