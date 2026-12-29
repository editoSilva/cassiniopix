<?php

namespace App\Services\Whatsapp;

use App\Models\Contact;
use App\Models\ContactList;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\CSV;
use OpenSpout\Reader\XLSX;
use OpenSpout\Writer;
use RuntimeException;

/** Lê a planilha de contatos (Excel ou CSV) e gera a planilha modelo */
class ContactSheet
{
    public const HEADER = ['telefone', 'nome', 'variavel_1', 'variavel_2', 'variavel_3'];

    public const EXAMPLE = [
        ['11900000001', 'Maria', 'VIP', '15/01', ''],
        ['(21) 90000-0002', 'João', 'Ouro', '16/01', ''],
        ['5531900000003', 'Ana', 'Prata', '17/01', ''],
    ];

    public const MAX_ROWS = 50000;

    private const PHONE = ['telefone', 'celular', 'whatsapp', 'numero', 'phone', 'fone', 'contato'];

    private const NAME = ['nome', 'name', 'cliente', 'primeiro_nome'];

    /** Guarda a lista, ou nada, se a planilha não puder ser lida */
    public static function import(string $path, string $extension, array $attributes): ContactList
    {
        return DB::transaction(function () use ($path, $extension, $attributes) {
            $list = ContactList::create($attributes);
            $columns = null;
            $seen = $batch = $errors = [];
            $invalid = $repeated = 0;

            foreach (self::rows($path, strtolower($extension)) as $line => $cells) {
                if ($columns === null) {
                    $columns = self::columns($cells);
                    continue;
                }
                if (implode('', $cells) === '') {
                    continue;
                }

                $value = $cells[$columns['phone']] ?? '';
                $phone = self::phone($value);
                if (!$phone) {
                    $invalid++;
                    if (count($errors) < 20) {
                        $errors[] = "Linha {$line}: " . ($value === '' ? 'sem telefone' : 'telefone inválido (' . Str::limit($value, 30) . ')');
                    }
                    continue;
                }
                if (isset($seen[$phone])) {
                    $repeated++;
                    continue;
                }
                if (count($seen) >= self::MAX_ROWS) {
                    throw new RuntimeException('A planilha passa de ' . number_format(self::MAX_ROWS, 0, ',', '.') . ' contatos. Divida em mais de uma lista.');
                }
                $seen[$phone] = true;

                $variables = [];
                foreach ($columns['variables'] as $number => $index) {
                    $variables["variavel_{$number}"] = mb_substr($cells[$index] ?? '', 0, 200);
                }
                $batch[] = [
                    'contact_list_id' => $list->id,
                    'phone' => $phone,
                    'name' => ($columns['name'] === null ? '' : mb_substr($cells[$columns['name']] ?? '', 0, 100)) ?: null,
                    'variables' => $variables ? json_encode($variables, JSON_UNESCAPED_UNICODE) : null,
                ];
                if (count($batch) === 500) {
                    Contact::insert($batch);
                    $batch = [];
                }
            }

            if (!$seen) {
                throw new RuntimeException($errors ? 'Nenhum telefone válido. ' . $errors[0] : 'A planilha não tem contatos.');
            }
            Contact::insert($batch);
            $list->update(['import' => compact('invalid', 'repeated', 'errors')]);

            return $list;
        });
    }

    /** Planilha modelo, para baixar */
    public static function writeExample(string $extension): void
    {
        if ($extension === 'csv') {
            $options = new Writer\CSV\Options();
            $options->FIELD_DELIMITER = ';'; // o Excel em português separa por ponto e vírgula
            $writer = new Writer\CSV\Writer($options);
        } else {
            $writer = new Writer\XLSX\Writer();
        }

        $path = tempnam(sys_get_temp_dir(), 'modelo');
        try {
            $writer->openToFile($path);
            foreach ([self::HEADER, ...self::EXAMPLE] as $row) {
                $writer->addRow(Row::fromValues($row)); // telefone como texto, para o Excel não mudar o número
            }
            $writer->close();
            readfile($path);
        } finally {
            @unlink($path);
        }
    }

    /** @return iterable<int, string[]> linha da planilha => células como texto */
    private static function rows(string $path, string $extension): iterable
    {
        $temporary = null;
        if ($extension === 'csv') {
            [$temporary, $delimiter] = self::prepareCsv($path);
            $options = new CSV\Options();
            $options->FIELD_DELIMITER = $delimiter;
            $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
            $reader = new CSV\Reader($options);
        } elseif ($extension === 'xlsx') {
            $options = new XLSX\Options();
            $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
            $reader = new XLSX\Reader($options);
        } else {
            throw new RuntimeException('Use um arquivo .xlsx ou .csv. Se for .xls, abra no Excel e salve como .xlsx.');
        }

        try {
            try {
                $reader->open($temporary ?? $path);
            } catch (\Throwable) {
                throw new RuntimeException('Não foi possível abrir o arquivo. Confira se ele não está protegido por senha.');
            }
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $line => $row) {
                    yield $line => array_map(self::text(...), array_values($row->toArray()));
                }
                break; // só a primeira aba
            }
        } catch (OpenSpoutException) {
            throw new RuntimeException('A planilha tem uma célula que não pode ser lida, como uma data impossível. Selecione tudo, mude o formato para Texto e salve de novo.');
        } finally {
            $reader->close();
            if ($temporary) {
                @unlink($temporary);
            }
        }
    }

    /** O Excel em português salva CSV com ";" e fora do UTF-8. @return array{string, string} */
    private static function prepareCsv(string $path): array
    {
        $content = (string) file_get_contents($path);
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $first = strtok($content, "\r\n") ?: '';
        $counts = array_map(fn ($delimiter) => substr_count($first, $delimiter), [';' => ';', ',' => ',', "\t" => "\t"]);
        arsort($counts);

        $temporary = tempnam(sys_get_temp_dir(), 'lista');
        file_put_contents($temporary, $content);

        return [$temporary, (string) array_key_first($counts)];
    }

    private static function columns(array $cells): array
    {
        $names = array_map(fn ($cell) => trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(Str::ascii($cell))), '_'), $cells);
        $find = function (array $options) use ($names) {
            foreach ($options as $option) {
                if (($index = array_search($option, $names, true)) !== false) {
                    return $index;
                }
            }

            return null;
        };

        $variables = [];
        for ($number = 1; $number <= 3; $number++) {
            if (($index = $find(["variavel_{$number}", "variavel{$number}"])) !== null) {
                $variables[$number] = $index;
            }
        }

        return [
            'phone' => $find(self::PHONE) ?? throw new RuntimeException('A primeira linha precisa ter o nome das colunas, e uma delas deve ser "telefone". Baixe a planilha modelo para ver.'),
            'name' => $find(self::NAME),
            'variables' => $variables,
        ];
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            is_float($value) => $value == floor($value) ? number_format($value, 0, '', '') : (string) $value,
            $value instanceof \DateTimeInterface => $value->format('d/m/Y'),
            is_scalar($value) => trim(preg_replace('/\s+/u', ' ', (string) $value) ?? ''),
            default => '',
        };
    }

    /** Só dígitos com 55, ou null. "5,51E+12" é um número que o Excel cortou: não dá para recuperar. */
    private static function phone(string $value): ?string
    {
        if (preg_match('/[a-z]/i', $value)) {
            return null;
        }
        $phone = WhatsappOutbox::normalizePhone($value);

        // DDD de 11 a 99, sem zero; celular com 9 dígitos começa em 9
        return $phone && preg_match('/^55[1-9][1-9](9\d{8}|[2-9]\d{7})$/', $phone) ? $phone : null;
    }
}
