<?php

namespace App\Services\Ai;

use App\Models\AiDecision;
use App\Models\AiSetting;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Models\WhatsappSetting;
use App\Services\Whatsapp\WhatsappOutbox;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Avalia os jogadores com a OpenAI e decide quem recebe mensagem.
 * Autorização, frequência, limite diário e jogador em risco são regras do código, não da IA.
 */
class PlayerAdvisor
{
    /** Promessa de ganho, pressão, links, valores e números: a IA não pode escrever nada disso */
    private const FORBIDDEN = '/https?:|www\.|\d|%|R\$|garant|recuper|lucr|ganh[ae]r? dinheiro|dinheiro f[áa]cil|\brenda\b|[úu]ltima chance|s[óo] hoje|n[ãa]o perca|urgente|\bcorra\b/iu';

    private const INSTRUCTIONS = <<<'TXT'
        Você cuida do relacionamento de um site de jogos online brasileiro, só para maiores de 18 anos, pelo WhatsApp.
        Você recebe dados anônimos de um jogador e a lista de situações em que ele se encontra.
        Decida se uma mensagem agora é útil para ele. Se não for claramente útil, escolha "nenhuma" e deixe a mensagem vazia.

        Situações:
        - pix_pendente: gerou um Pix e não concluiu. Ofereça ajuda; ele pode ter desistido, e tudo bem.
        - primeiro_deposito: criou a conta e ainda não depositou. Explique que a conta está pronta e que o depósito é por Pix.
        - voltar: já depositou e não joga há dias. Convide a ver as novidades, sem insistir.
        - saldo_parado: tem saldo sem uso. Lembre que ele pode jogar ou pedir o saque, com as duas opções em igualdade.
        - promocao: há uma promoção no ar. Diga que existe uma promoção; o nome dela é acrescentado depois.

        Regras da mensagem:
        - Português do Brasil, tom cordial e simples, até 300 caracteres. Comece com "Olá, {nome}!" e mantenha {nome} exatamente assim.
        - Não escreva números, valores, porcentagens nem links. Eles são acrescentados depois, quando necessário.
        - Não prometa nem sugira ganho, lucro, sorte ou recuperação de perdas. Jogo é entretenimento, não renda.
        - Não use urgência, culpa nem pressão, e não cite os dados que você recebeu sobre o comportamento dele.
        Em "reason", explique a decisão para o administrador em uma frase.
        TXT;

    /** @return int quantos jogadores foram avaliados */
    public function run(int $max): int
    {
        $setting = AiSetting::current();
        $whatsapp = WhatsappSetting::current();
        if (!$setting->enabled) {
            throw new RuntimeException('Ative a IA primeiro.');
        }
        if (!$whatsapp->enabled || !$whatsapp->isConfigured()) {
            throw new RuntimeException('Ative o envio na página WhatsApp primeiro.');
        }

        $client = new OpenAiClient($setting);
        $lock = Cache::lock('ia-avaliar', 1800);
        if (!$lock->get()) {
            throw new RuntimeException('Já existe uma avaliação em andamento.');
        }

        try {
            $max = min($max, $setting->daily_limit - AiDecision::where('created_at', '>=', today())->count());
            $done = 0;
            foreach ($this->candidateIds($setting) as $id) {
                if ($done >= $max) {
                    break;
                }
                $user = User::find($id);
                if (!$user || !WhatsappOutbox::normalizePhone($user->phone) || PlayerSignals::risk($user, $setting->loss_limit)) {
                    continue;
                }
                $signals = PlayerSignals::of($user);
                if ($signals['situations']) {
                    $this->evaluate($client, $setting, $user, $signals);
                    $done++;
                }
            }

            return $done;
        } finally {
            $lock->release();
        }
    }

    /**
     * Motivo para não enviar mais, ou null. Entre a decisão e o envio o jogador pode ter
     * cancelado a autorização, depositado ou entrado em situação de risco.
     */
    public static function obstacle(AiDecision $decision): ?string
    {
        $user = $decision->user;
        if (!$user || !$user->whatsapp_opt_in || $user->banned) {
            return 'O jogador não autoriza mais promoções.';
        }
        if ($risk = PlayerSignals::risk($user, AiSetting::current()->loss_limit)) {
            return 'Jogador em risco. ' . $risk;
        }

        $signals = PlayerSignals::of($user);
        $changed = !in_array($decision->action, $signals['situations'], true)
            || ($decision->action === 'promocao' && $signals['promotion']->id !== $decision->promotion_id);

        return $changed ? 'A situação do jogador mudou.' : null;
    }

    /** Texto fora das regras não pode ser enviado. Vale também para o que o administrador editar. */
    public static function isAllowed(string $body): bool
    {
        return trim($body) !== '' && mb_strlen($body) <= 500 && !preg_match(self::FORBIDDEN, $body);
    }

    /** Em ordem aleatória, para o limite diário não favorecer sempre os cadastros mais antigos */
    private function candidateIds(AiSetting $setting): iterable
    {
        $since = now()->subDays($setting->cooldown_days);

        return User::query()
            ->where('whatsapp_opt_in', true)
            ->where('banned', 0)
            ->where('is_demo_agent', 0)
            ->whereNotNull('phone')
            ->whereNotIn('id', AiDecision::where('created_at', '>=', $since)->select('user_id'))
            ->whereNotIn('id', WhatsappMessage::whereIn('kind', WhatsappMessage::MARKETING)->whereNotNull('user_id')
                ->where('created_at', '>=', $since)->select('user_id'))
            ->pluck('id')
            ->shuffle();
    }

    private function evaluate(OpenAiClient $client, AiSetting $setting, User $user, array $signals): void
    {
        $instructions = self::INSTRUCTIONS;
        if (filled($setting->instructions)) {
            $instructions .= "\n\nOrientações do site, que não anulam as regras acima:\n" . $setting->instructions;
        }

        $answer = $client->json($instructions, ['situacoes' => $signals['situations'], 'jogador' => $signals['data']], [
            'type' => 'object',
            'properties' => [
                'action' => ['type' => 'string', 'enum' => ['nenhuma', ...$signals['situations']]],
                'reason' => ['type' => 'string'],
                'message' => ['type' => 'string'],
            ],
            'required' => ['action', 'reason', 'message'],
            'additionalProperties' => false,
        ], 'Jogador ' . $user->id);

        $send = in_array($answer['action'], $signals['situations'], true);
        $allowed = $send && self::isAllowed($answer['message']);

        $decision = AiDecision::create([
            'user_id' => $user->id,
            'promotion_id' => $answer['action'] === 'promocao' ? $signals['promotion']?->id : null,
            'action' => $send ? $answer['action'] : 'nenhuma',
            'signals' => $signals['data'],
            'reason' => $answer['reason'],
            'body' => $send ? $answer['message'] : null,
            'status' => !$send ? 'none' : ($allowed ? 'review' : 'blocked'),
            'note' => $send && !$allowed ? 'O texto saiu das regras.' : null,
        ]);

        if ($allowed && $setting->auto_send) {
            WhatsappOutbox::advice($decision);
        }
    }
}
