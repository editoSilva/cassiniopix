<?php

namespace App\Services\Whatsapp;

use App\Helpers\Core as Helper;
use App\Models\Promotion;
use App\Models\PromotionUse;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Models\WhatsappSetting;
use Illuminate\Database\Eloquent\Builder;

/**
 * Fila de mensagens. Nada é enviado aqui: o comando whatsapp:enviar faz isso a cada minuto.
 */
class WhatsappOutbox
{
    public static function depositConfirmed(Transaction $transaction): void
    {
        $setting = WhatsappSetting::current();
        $user = User::find($transaction->user_id);
        $phone = self::normalizePhone($user?->phone);
        if (!$setting->enabled || !$setting->deposit_enabled || !$phone) {
            return;
        }

        $body = self::fill($setting->deposit_template, $user, ['{valor}' => Helper::amountFormatDecimal($transaction->price)]);

        $bonus = PromotionUse::where('transaction_id', $transaction->id)->value('bonus_amount');
        if ($bonus > 0) {
            $body .= "\n\nVocê também recebeu " . Helper::amountFormatDecimal($bonus) . ' de bônus.';
        }
        if ($setting->invite_enabled && !$user->whatsapp_opt_in) {
            $body .= "\n\nPara receber nossas promoções por aqui, responda PROMO.";
        }

        WhatsappMessage::firstOrCreate(['dedupe_key' => 'deposit:' . $transaction->id], [
            'user_id' => $user->id,
            'kind' => 'deposit',
            'phone' => $phone,
            'body' => $body,
        ]);
    }

    /** Coloca a promoção na fila, no máximo uma vez por jogador e por número. Devolve quantas entraram. */
    public static function promotion(Promotion $promotion): int
    {
        $phones = WhatsappMessage::where('promotion_id', $promotion->id)->pluck('phone', 'phone')->all();
        $queued = 0;

        foreach (self::recipients($promotion)->lazyById(500) as $user) {
            $phone = self::normalizePhone($user->phone);
            if (!$phone || isset($phones[$phone])) {
                continue;
            }
            $phones[$phone] = $phone;

            $message = WhatsappMessage::firstOrCreate(['dedupe_key' => "promotion:{$promotion->id}:{$user->id}"], [
                'user_id' => $user->id,
                'promotion_id' => $promotion->id,
                'kind' => 'promotion',
                'phone' => $phone,
                'body' => self::fill($promotion->message, $user) . "\n\nPara não receber mais promoções, responda SAIR.",
                'image' => $promotion->image,
            ]);
            $queued += (int) $message->wasRecentlyCreated;
        }

        return $queued;
    }

    /** Só quem autorizou, tem telefone e não está banido */
    public static function recipients(Promotion $promotion): Builder
    {
        $paid = fn ($query) => $query->selectRaw('1')->from('deposits')
            ->whereColumn('deposits.user_id', 'users.id')->where('deposits.status', 1);

        return User::query()
            ->where('whatsapp_opt_in', true)
            ->where('banned', 0)
            ->whereNotNull('phone')
            ->when($promotion->audience === 'depositors', fn ($query) => $query->whereExists($paid))
            ->when($promotion->audience === 'no_deposit', fn ($query) => $query->whereNotExists($paid))
            ->when($promotion->audience === 'inactive', fn ($query) => $query->whereNotExists(
                fn ($sub) => $sub->selectRaw('1')->from('orders')->whereColumn('orders.user_id', 'users.id')
                    ->where('orders.created_at', '>=', now()->subDays(15))
            ));
    }

    public static function reply(User $user, string $phone, string $body): void
    {
        WhatsappMessage::create(['user_id' => $user->id, 'kind' => 'system', 'phone' => $phone, 'body' => $body]);
    }

    /** Número brasileiro com 55, só dígitos; null se não parecer um telefone */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = ltrim(preg_replace('/\D/', '', (string) $phone), '0');

        return match (true) {
            in_array(strlen($digits), [10, 11], true) => '55' . $digits,
            in_array(strlen($digits), [12, 13], true) && str_starts_with($digits, '55') => $digits,
            default => null,
        };
    }

    /** Usuários donos do número. O WhatsApp pode omitir o nono dígito, então compara DDD + 8 finais. */
    public static function usersByPhone(string $phone): iterable
    {
        $key = fn (?string $number) => $number ? substr($number, 2, 2) . substr($number, -8) : null;
        $wanted = $key(self::normalizePhone($phone));
        if (!$wanted) {
            return [];
        }

        return User::whereRaw("REGEXP_REPLACE(phone, '[^0-9]', '') LIKE ?", ['%' . substr($wanted, -8)])
            ->get()
            ->filter(fn (User $user) => $key(self::normalizePhone($user->phone)) === $wanted);
    }

    private static function fill(string $template, User $user, array $values = []): string
    {
        $firstName = strtok(trim((string) $user->name), ' ') ?: 'jogador';

        return strtr($template, $values + ['{nome}' => $firstName]);
    }
}
