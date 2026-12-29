<?php

namespace App\Http\Controllers;

use App\Models\WhatsappOptOut;
use App\Models\WhatsappSetting;
use App\Services\Whatsapp\WhatsappOutbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Mensagens recebidas pela Evolution API: PROMO autoriza promoções e SAIR cancela.
 */
class WhatsappWebhookController extends Controller
{
    public function __invoke(Request $request, string $token): JsonResponse
    {
        abort_unless(hash_equals(WhatsappSetting::current()->webhook_token, $token), 404);

        $data = $request->input('data');
        $event = strtolower(str_replace('_', '.', (string) $request->string('event')));
        if ($event !== 'messages.upsert' || !is_array($data) || data_get($data, 'key.fromMe')) {
            return response()->json([]);
        }

        $text = data_get($data, 'message.conversation') ?? data_get($data, 'message.extendedTextMessage.text');
        $optIn = match (is_string($text) ? mb_strtoupper(trim($text, " \t\r\n.!")) : null) {
            'PROMO' => true,
            'SAIR' => false,
            default => null,
        };
        $phone = $this->phone($data);
        if ($optIn === null || !$phone) {
            return response()->json([]);
        }

        WhatsappOptOut::set($phone, !$optIn);
        $changed = null;
        foreach (WhatsappOutbox::usersByPhone($phone) as $user) {
            if ((bool) $user->whatsapp_opt_in !== $optIn) {
                $user->update(['whatsapp_opt_in' => $optIn]);
                $changed = $user;
            }
        }
        if ($changed) {
            WhatsappOutbox::reply($changed, $phone, $optIn
                ? 'Pronto! Você vai receber nossas promoções por aqui. Para parar, responda SAIR.'
                : 'Pronto! Você não vai mais receber promoções. Para voltar, responda PROMO.');
        }

        return response()->json([]);
    }

    /** O remoteJid pode vir como identificador interno (@lid); nesse caso o número vem em outro campo */
    private function phone(array $data): ?string
    {
        foreach (['key.remoteJid', 'key.remoteJidAlt', 'key.senderPn'] as $field) {
            $jid = data_get($data, $field);
            if (is_string($jid) && preg_match('/^(\d+)(:\d+)?@s\.whatsapp\.net$/', $jid, $match)) {
                return $match[1];
            }
        }

        return null;
    }
}
