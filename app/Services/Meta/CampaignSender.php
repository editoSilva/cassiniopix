<?php

namespace App\Services\Meta;

use App\Models\Contact;
use App\Models\MetaCampaign;
use App\Models\MetaMessage;
use App\Models\MetaSetting;
use App\Models\MetaTemplate;
use App\Models\User;
use App\Models\WhatsappOptOut;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Monta a fila de um disparo e envia aos poucos. Quem chama o envio é o comando meta:enviar. */
class CampaignSender
{
    /** De onde vem o valor de cada variável do modelo */
    public const SOURCES = [
        'nome' => 'Coluna nome',
        'variavel_1' => 'Coluna variavel_1',
        'variavel_2' => 'Coluna variavel_2',
        'variavel_3' => 'Coluna variavel_3',
        'fixo' => 'Texto igual para todos',
    ];

    /** Problema da conta ou do modelo: insistir só repetiria o erro para a lista toda */
    private const STOP = [10, 190, 368, 131005, 131008, 131031, 131042, 131045, 131048, 132000, 132001, 132005, 132007, 132012, 132015, 132016, 133010];

    /** Limite de velocidade da Meta: tenta de novo no próximo minuto */
    private const SLOW_DOWN = [4, 80007, 130429];

    /** A pessoa bloqueou as promoções desta conta no WhatsApp */
    private const OPTED_OUT = 131050;

    private const SECONDS_PER_RUN = 45;

    /** @param array<int, array{source: string, text: ?string}> $values valor de cada variável do modelo */
    public static function create(array $attributes, array $values): MetaCampaign
    {
        $template = MetaTemplate::findOrFail($attributes['meta_template_id']);
        if ($template->status !== 'APPROVED' || !TemplateComponents::isEditable($template)) {
            throw new RuntimeException('Escolha um modelo aprovado e só de texto.');
        }

        return DB::transaction(function () use ($attributes, $values) {
            $campaign = MetaCampaign::create($attributes + ['status' => 'running']);
            $blocked = self::blockedKeys();
            $queued = 0;

            Contact::where('contact_list_id', $campaign->contact_list_id)->chunkById(500, function ($contacts) use ($campaign, $values, $blocked, &$queued) {
                $rows = [];
                foreach ($contacts as $contact) {
                    $params = self::params($contact, $values);
                    $error = match (true) {
                        isset($blocked[WhatsappOptOut::key($contact->phone)]) => 'Pediu para não receber ou tem conta bloqueada.',
                        in_array('', $params, true) => 'Falta o valor de uma variável na planilha.',
                        default => null,
                    };
                    $rows[] = [
                        'meta_campaign_id' => $campaign->id,
                        'phone' => $contact->phone,
                        'params' => json_encode($params, JSON_UNESCAPED_UNICODE),
                        'status' => $error ? 'skipped' : 'pending',
                        'error' => $error,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                    $queued += $error ? 0 : 1;
                }
                MetaMessage::insert($rows);
            });

            if (!$queued) {
                throw new RuntimeException('Ninguém desta lista pode receber: confira os pedidos de saída e as variáveis da planilha.');
            }

            return $campaign;
        });
    }

    /** Envia um lote do disparo. Devolve quantas mensagens a Meta aceitou. */
    public static function run(MetaCampaign $campaign): int
    {
        if ($campaign->template?->status !== 'APPROVED') {
            self::pause($campaign, 'O modelo não está mais aprovado.');
            return 0;
        }

        $client = new MetaClient(MetaSetting::current());
        $deadline = microtime(true) + self::SECONDS_PER_RUN;
        $accepted = 0;

        $ids = $campaign->messages()->where('status', 'pending')->orderBy('id')->limit($campaign->per_minute)->pluck('id');
        foreach ($ids as $id) {
            // Pausar ou cancelar no painel vale na hora
            if (microtime(true) > $deadline || MetaCampaign::whereKey($campaign->id)->value('status') !== 'running') {
                break;
            }
            // Só um processo consegue pegar a mensagem
            if (!MetaMessage::whereKey($id)->where('status', 'pending')->update(['status' => 'sending'])) {
                continue;
            }
            $message = MetaMessage::find($id);
            if (WhatsappOptOut::has($message->phone)) {
                $message->update(['status' => 'skipped', 'error' => 'Pediu para não receber.']);
                continue;
            }

            try {
                $wamid = $client->sendTemplate($campaign->phone_number_id, $message->phone, $campaign->template, $message->params ?? []);
                $message->update(['status' => 'sent', 'wamid' => $wamid, 'sent_at' => now()]);
                $accepted++;
            } catch (\Throwable $e) {
                $code = (int) $e->getCode();
                if (in_array($code, self::SLOW_DOWN, true)) {
                    $message->update(['status' => 'pending']);
                    break;
                }
                if (in_array($code, self::STOP, true) || ($code >= 200 && $code < 300)) {
                    $message->update(['status' => 'pending']);
                    self::pause($campaign, $e->getMessage());
                    break;
                }
                if ($code === self::OPTED_OUT) {
                    WhatsappOptOut::set($message->phone, true);
                }
                $message->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 700)]);
            }
        }

        if (!$campaign->messages()->whereIn('status', ['pending', 'sending'])->exists()) {
            MetaCampaign::whereKey($campaign->id)->where('status', 'running')->update(['status' => 'finished']);
        }

        return $accepted;
    }

    /** Aviso de entrega da Meta. Pode chegar repetido ou fora de ordem, então a situação só avança. */
    public static function track(string $wamid, string $status, ?int $code, ?string $error): void
    {
        $message = MetaMessage::firstWhere('wamid', $wamid);
        if (!$message) {
            return;
        }

        if ($status === 'failed') {
            MetaMessage::whereKey($message->id)->where('status', 'sent')
                ->update(['status' => 'failed', 'error' => mb_substr(trim("Meta: {$error} ({$code})"), 0, 700)]);
            if ($code === self::OPTED_OUT) {
                WhatsappOptOut::set($message->phone, true);
            }
            return;
        }

        $step = array_search($status, MetaMessage::DELIVERY, true);
        if ($step) {
            MetaMessage::whereKey($message->id)->whereIn('status', array_slice(MetaMessage::DELIVERY, 0, $step))->update(['status' => $status]);
        }
    }

    /** @return string[] */
    private static function params(Contact $contact, array $values): array
    {
        return array_map(fn ($value) => trim((string) match ($value['source']) {
            'fixo' => $value['text'] ?? '',
            'nome' => $contact->name,
            default => $contact->variables[$value['source']] ?? '',
        }), array_values($values));
    }

    /** Quem pediu para sair e os jogadores com conta bloqueada. @return array<string, int> */
    private static function blockedKeys(): array
    {
        $banned = User::where('banned', 1)->whereNotNull('phone')->pluck('phone')->map(fn ($phone) => WhatsappOptOut::key($phone))->filter();

        return WhatsappOptOut::pluck('phone_key')->merge($banned)->flip()->all();
    }

    private static function pause(MetaCampaign $campaign, string $note): void
    {
        MetaCampaign::whereKey($campaign->id)->where('status', 'running')->update(['status' => 'paused', 'note' => mb_substr($note, 0, 700)]);
    }
}
