@php($header = $template->component('HEADER'))
<div class="text-sm rounded-xl bg-gray-50 dark:bg-white/5" style="padding: 1rem; max-width: 26rem; overflow-wrap: anywhere">
    @if ($header)
        <strong>{{ $header['text'] ?? '[' . ($header['format'] ?? 'Mídia') . ']' }}</strong>
    @endif
    <p style="white-space: pre-line; margin: .5rem 0">{{ $template->component('BODY')['text'] ?? '' }}</p>
    @if ($footer = $template->component('FOOTER')['text'] ?? null)
        <p class="text-gray-500 dark:text-gray-400">{{ $footer }}</p>
    @endif
    @foreach ($template->component('BUTTONS')['buttons'] ?? [] as $button)
        <div style="margin-top: .5rem; text-align: center">
            <strong>{{ $button['text'] ?? $button['type'] }}</strong>
            <div class="text-gray-500 dark:text-gray-400">{{ $button['url'] ?? $button['phone_number'] ?? '' }}</div>
        </div>
    @endforeach
</div>
