@php
    $links = [
        'app' => ['https://developers.facebook.com/apps', 'Abrir os apps da Meta'],
        'keys' => ['https://developers.facebook.com/apps', 'Abrir os apps da Meta'],
        'token' => ['https://business.facebook.com/settings/system-users', 'Abrir os usuários do sistema'],
    ];
@endphp
<div class="text-sm" style="line-height: 1.9">
    <ol style="list-style: decimal; padding-left: 1.25rem">
        @if ($step === 'app')
            <li>Entre na Meta com a conta que administra a sua BM.</li>
            <li>Clique em <strong>Criar aplicativo</strong> e preencha o nome e o e-mail.</li>
            <li>Escolha o caso de uso <strong>Conectar-se com clientes pelo WhatsApp</strong>.</li>
            <li>Selecione a sua BM e conclua a criação.</li>
            <li>No app, clique em <strong>Começar a usar a API</strong> e ligue a conta do WhatsApp Business.</li>
            <li>Use um app novo, só para este site: o aviso imediato troca o endereço de webhook do app.</li>
        @elseif ($step === 'keys')
            <li>Abra o app que você criou.</li>
            <li>Vá em <strong>Configurações do app &gt; Básico</strong>.</li>
            <li>Copie o <strong>ID do aplicativo</strong>.</li>
            <li>Em <strong>Chave secreta do aplicativo</strong>, clique em Mostrar e copie.</li>
        @elseif ($step === 'token')
            <li>No app, em <strong>Configuração da API</strong>, copie o ID da conta do WhatsApp Business. Não é o ID do número de telefone.</li>
            <li>Na BM, abra <strong>Usuários do sistema</strong> e adicione um usuário administrador.</li>
            <li>Em <strong>Atribuir ativos</strong>, dê a ele controle total do app e da conta do WhatsApp.</li>
            <li>Clique em <strong>Gerar token</strong>, escolha o app e a maior validade disponível.</li>
            <li>Marque <code>business_management</code>, <code>whatsapp_business_management</code> e <code>whatsapp_business_messaging</code>.</li>
            <li>Copie o token na hora: a Meta não mostra de novo.</li>
        @else
            <li>Clique em <strong>Conectar</strong>. O sistema confere as chaves, traz os modelos que já existem e ativa o aviso imediato.</li>
            <li>Abra <strong>Modelos de mensagem</strong>, crie o modelo e envie para análise.</li>
            <li>Quando a Meta aprovar ou recusar, o aviso aparece no <strong>sino</strong>, no topo do painel.</li>
        @endif
    </ol>
    @isset($links[$step])
        <x-filament::link :href="$links[$step][0]" target="_blank" rel="noopener" icon="heroicon-o-arrow-top-right-on-square">{{ $links[$step][1] }}</x-filament::link>
    @endisset
</div>
