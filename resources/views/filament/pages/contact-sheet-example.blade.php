@php
    $header = \App\Services\Whatsapp\ContactSheet::HEADER;
    $rows = \App\Services\Whatsapp\ContactSheet::EXAMPLE;
@endphp
<div @class(['fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10' => $section ?? false]) style="{{ ($section ?? false) ? 'padding: 1.5rem' : '' }}">
    <strong>Como a planilha deve ficar</strong>
    <div class="overflow-x-auto" style="margin: .75rem 0">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 dark:bg-white/5">
                <tr>
                    @foreach ($header as $name)
                        <th style="padding: .5rem .75rem; text-align: left; white-space: nowrap">{{ $name }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                @foreach ($rows as $row)
                    <tr>
                        @foreach ($row as $cell)
                            <td style="padding: .5rem .75rem; white-space: nowrap">{{ $cell }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <ul class="text-sm text-gray-500 dark:text-gray-400" style="list-style: disc; padding-left: 1.25rem; line-height: 1.8">
        <li>Só a coluna <strong>telefone</strong> é obrigatória, com DDD. O 55 é opcional.</li>
        <li>As colunas <strong>variavel_1</strong> a <strong>variavel_3</strong> servem para trocar partes do modelo por pessoa.</li>
        <li>No Excel, deixe o telefone como <strong>Texto</strong>, para ele não virar 5,51E+12.</li>
    </ul>
</div>
