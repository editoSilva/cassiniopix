{{-- $columns: chave => [rótulo, tipo], tipo: text, int, money ou percent. $rows: lista de arrays --}}
<div class="overflow-x-auto">
    <table class="w-full table-auto divide-y divide-gray-200 text-start dark:divide-white/5">
        <thead class="bg-gray-50 dark:bg-white/5">
            <tr>
                @foreach ($columns as [$label, $type])
                    <th class="px-3 py-3.5 text-sm font-semibold text-gray-950 dark:text-white" style="text-align: {{ $type === 'text' ? 'left' : 'right' }}; white-space: nowrap">{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-200 dark:divide-white/5">
            @forelse ($rows as $row)
                <tr>
                    @foreach ($columns as $key => [$label, $type])
                        @php($value = $row[$key] ?? null)
                        <td class="px-3 py-3 text-sm text-gray-950 dark:text-white"
                            style="text-align: {{ $type === 'text' ? 'left' : 'right' }}; white-space: nowrap; {{ in_array($type, ['money', 'percent']) && $value < 0 ? 'color: #dc2626' : '' }}">
                            @if ($value === null)
                                -
                            @elseif ($type === 'money')
                                {{ \Helper::amountFormatDecimal($value) }}
                            @elseif ($type === 'percent')
                                {{ number_format($value, 2, ',', '.') }}%
                            @elseif ($type === 'int')
                                {{ number_format($value, 0, ',', '.') }}
                            @else
                                {{ $value }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($columns) }}" class="px-3 py-6 text-sm text-gray-500 dark:text-gray-400" style="text-align: center">
                        {{ $empty ?? 'Nenhum dado no período.' }}
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
