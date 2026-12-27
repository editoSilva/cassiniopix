/* Filtro por provedor em "Todos os jogos". O front Vue só existe compilado, por isso é feito por fora.
   A página já carrega os jogos pelo provedor da URL, então o filtro só troca a rota. */
(() => {
    const router = () => document.getElementById('EclipeGaming')?.__vue_app__?.config.globalProperties.$router;
    const cache = {};
    const load = (category) => cache[category] ??= fetch('/api/casinos/providers?category=' + encodeURIComponent(category), { headers: { Accept: 'application/json' } })
        .then((response) => response.ok ? response.json() : Promise.reject(response.status))
        .then((data) => data.providers)
        .catch(() => { delete cache[category]; return null; });

    const create = () => {
        const select = document.createElement('select');
        select.className = 'sbb-provider';
        select.setAttribute('aria-label', 'Filtrar por provedor');
        select.append(new Option('Todos os provedores', 'all'));
        select.addEventListener('change', () => {
            const category = router().currentRoute.value.params.category || 'all';
            router().push({ name: 'casinosAll', params: { provider: select.value, category } });
        });
        return select;
    };

    const place = async () => {
        const route = router()?.currentRoute.value;
        if (route?.name !== 'casinosAll') return;
        const form = document.querySelector('header.mb-8 form');
        if (!form) return;

        // A página refaz o cabeçalho a cada troca de provedor ou categoria
        let select = form.parentElement.querySelector('.sbb-provider');
        if (!select) form.after(select = create());

        const category = route.params.category || 'all';
        const provider = route.params.provider || 'all';
        const state = category + '|' + provider;
        if (select.dataset.state === state) return;
        select.dataset.state = state;

        const providers = await load(category);
        if (!providers || select.dataset.state !== state) return;
        select.replaceChildren(select.options[0], ...providers.map(({ id, name }) => {
            const option = new Option(name, id);
            option.translate = false;
            return option;
        }));
        select.value = provider;
    };

    let queued = false;
    const queue = () => { if (!queued) { queued = true; setTimeout(() => { queued = false; place(); }, 60); } };
    document.addEventListener('DOMContentLoaded', () => { new MutationObserver(queue).observe(document.body, { childList: true, subtree: true }); queue(); });
})();
