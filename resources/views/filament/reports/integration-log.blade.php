<div style="display: grid; gap: 1rem">
    <p>
        {{ $log->created_at->format('d/m/Y H:i:s') }} | HTTP {{ $log->http_status ?? 'sem resposta' }} | {{ $log->duration_ms }} ms
        @if($log->ip) | IP {{ $log->ip }} @endif
    </p>
    @if($log->reference)<p>{{ $log->reference }}</p>@endif
    @if($log->message)<p><strong>{{ $log->message }}</strong></p>@endif
    @foreach(($log->ip ? ['Recebido no webhook' => $log->request, 'Nossa resposta' => $log->response] : ['Enviado' => $log->request, 'Resposta' => $log->response]) as $title => $content)
        <div>
            <strong>{{ $title }}</strong>
            <pre style="white-space: pre-wrap; overflow-wrap: anywhere; font-size: .8rem; padding: .75rem; border: 1px solid rgba(128, 128, 128, .3); border-radius: .5rem">{{ $content ?? '(vazio)' }}</pre>
        </div>
    @endforeach
</div>
