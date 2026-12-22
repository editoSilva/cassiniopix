<?php

namespace App\Http\Controllers\Modulos;

use App\Http\Controllers\Controller;
use App\Services\Betting\BettingProvider;
use App\Services\Betting\DemoWallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ModuloController extends Controller
{
    public function __construct(private BettingProvider $provider, private DemoWallet $wallet)
    {
        // Só existe carteira de demonstração. Uma API real exige antes ligar a carteira de verdade.
        abort_unless($provider->isDemo(), 503, 'Módulo ainda sem carteira real integrada.');
    }

    public function show(string $module)
    {
        $this->ensureEnabled($module);

        return view('modulos.index', ['module' => $module, 'modules' => $this->enabledModules()]);
    }

    public function data(string $module): JsonResponse
    {
        $this->ensureEnabled($module);

        $data = match ($module) {
            'bingo' => ['config' => config('betting.bingo')],
            'bicho' => ['config' => config('betting.bicho')],
            default => ['events' => $this->provider->events($module)],
        };

        return $this->respond($module, $data);
    }

    /** Aposta simples ou múltipla em esportes e vaquejada */
    public function bet(Request $request, string $module): JsonResponse
    {
        $this->ensureEnabled($module);

        $input = $request->validate([
            'stake' => $this->stakeRules(),
            'selections' => ['required', 'array', 'min:1', 'max:10'],
            'selections.*.event' => ['required', 'string', 'distinct'],
            'selections.*.market' => ['required', 'string'],
            'selections.*.pick' => ['required', 'string'],
        ], ['selections.*.event.distinct' => 'Escolha só uma opção por evento.']);

        $events = collect($this->provider->events($module))->keyBy('id');

        // A odd vem sempre do provedor, nunca da tela
        $selections = array_map(function ($item) use ($events) {
            $event = $events->get($item['event']);
            $market = collect($event['markets'] ?? [])->firstWhere('key', $item['market']);
            $pick = collect($market['picks'] ?? [])->firstWhere('key', $item['pick']);

            if (!$pick) {
                throw ValidationException::withMessages(['selections' => 'Um dos eventos já começou ou saiu do ar. Atualize a página.']);
            }

            return ['event' => $event['title'], 'market' => $market['name'], 'pick' => $pick['name'], 'odd' => $pick['odd'], 'won' => null];
        }, array_values($input['selections']));

        $odd = round(array_product(array_column($selections, 'odd')), 2);

        $this->wallet->debit($input['stake']);
        $this->wallet->saveBet([
            'id' => (string) Str::uuid(),
            'module' => $module,
            'stake' => $input['stake'],
            'odd' => $odd,
            'potential' => min((int) round($input['stake'] * $odd), config('betting.max_payout')),
            'status' => 'aberta',
            'payout' => 0,
            'selections' => $selections,
            'created_at' => now()->toIso8601String(),
        ]);

        return $this->respond($module);
    }

    /** Encerra uma aposta aberta com o resultado do provedor */
    public function settle(string $id): JsonResponse
    {
        $bet = collect($this->wallet->bets())->firstWhere('id', $id);
        abort_unless($bet && $bet['status'] === 'aberta', 404, 'Aposta não encontrada ou já encerrada.');

        foreach ($bet['selections'] as &$selection) {
            $selection['won'] = $this->provider->result($selection);
        }
        unset($selection);

        $results = array_column($bet['selections'], 'won');
        if (in_array(false, $results, true)) {
            $bet['status'] = 'perdida';
        } elseif (!in_array(null, $results, true)) {
            $bet['status'] = 'ganha';
            $bet['payout'] = $bet['potential'];
            $this->wallet->credit($bet['payout']);
        }
        $this->wallet->saveBet($bet);

        return $this->respond($bet['module']);
    }

    public function bingo(Request $request): JsonResponse
    {
        $this->ensureEnabled('bingo');
        $config = config('betting.bingo');

        $input = $request->validate([
            'cards' => ['required', 'integer', 'min:1', 'max:' . $config['max_cards']],
            'price' => ['required', 'integer', Rule::in($config['prices'])],
        ]);

        $stake = $input['cards'] * $input['price'];
        $this->wallet->debit($stake);

        $balls = $this->provider->bingoBalls($config['balls']);
        $cards = [];
        for ($i = 0; $i < $input['cards']; $i++) {
            $card = $this->bingoCard();
            $lines = $this->bingoLines($card, $balls);
            $prize = $lines === 12 ? 'full' : (string) min($lines, 3);
            $cards[] = ['numbers' => $card, 'lines' => $lines, 'payout' => $input['price'] * ($config['prizes'][$prize] ?? 0)];
        }

        $payout = array_sum(array_column($cards, 'payout'));
        $this->wallet->credit($payout);
        $this->saveInstant('bingo', $stake, $payout, $input['cards'] . ' cartela(s)');

        return $this->respond('bingo', ['round' => compact('balls', 'cards', 'payout')]);
    }

    public function bicho(Request $request): JsonResponse
    {
        $this->ensureEnabled('bicho');
        $config = config('betting.bicho');
        $digits = ['dezena' => 2, 'centena' => 3, 'milhar' => 4];

        $input = $request->validate([
            'type' => ['required', Rule::in(array_keys($config['payouts']))],
            'range' => ['required', Rule::in(['primeiro', 'cinco'])],
            'stake' => $this->stakeRules(),
            'number' => ['required', 'string', function ($attribute, $value, $fail) use ($request, $digits) {
                $type = is_string($request->input('type')) ? $request->input('type') : '';
                $valid = $type === 'grupo'
                    ? ctype_digit($value) && (int) $value >= 1 && (int) $value <= 25
                    : isset($digits[$type]) && preg_match('/^\d{' . $digits[$type] . '}$/D', $value);
                if (!$valid) {
                    $fail($type === 'grupo' ? 'Escolha um bicho.' : 'Número inválido para esse tipo de aposta.');
                }
            }],
        ]);

        $this->wallet->debit($input['stake']);

        $draw = array_map(fn ($number) => ['number' => $number, 'group' => $this->bichoGroup($number)], $this->provider->bichoDraw());
        $prizes = $input['range'] === 'primeiro' ? array_slice($draw, 0, 1) : $draw;
        $hits = count(array_filter($prizes, fn ($prize) => $input['type'] === 'grupo'
            ? $prize['group'] === (int) $input['number']
            : str_ends_with($prize['number'], $input['number'])));

        // Do 1º ao 5º, o valor apostado é dividido entre os cinco prêmios
        $payout = min(intdiv($input['stake'] * $config['payouts'][$input['type']] * $hits, count($prizes)), config('betting.max_payout'));
        $this->wallet->credit($payout);

        $label = $input['type'] === 'grupo' ? $config['animals'][$input['number'] - 1] : ucfirst($input['type']) . ' ' . $input['number'];
        $this->saveInstant('bicho', $input['stake'], $payout, $label . ($input['range'] === 'cinco' ? ' (1º ao 5º)' : ' (1º prêmio)'));

        return $this->respond('bicho', ['round' => compact('draw', 'hits', 'payout')]);
    }

    public function reset(): JsonResponse
    {
        $this->wallet->reset();

        return response()->json(['balance' => $this->wallet->balance(), 'bets' => []]);
    }

    private function respond(string $module, array $data = []): JsonResponse
    {
        $bets = array_values(array_filter($this->wallet->bets(), fn ($bet) => $bet['module'] === $module));

        return response()->json($data + ['balance' => $this->wallet->balance(), 'bets' => $bets]);
    }

    private function saveInstant(string $module, int $stake, int $payout, string $label): void
    {
        $this->wallet->saveBet([
            'id' => (string) Str::uuid(), 'module' => $module, 'stake' => $stake, 'payout' => $payout,
            'status' => $payout > 0 ? 'ganha' : 'perdida', 'label' => $label, 'created_at' => now()->toIso8601String(),
        ]);
    }

    /** 5 colunas (B-I-N-G-O) de 5 números; 0 é o centro livre */
    private function bingoCard(): array
    {
        $card = [];
        for ($column = 0; $column < 5; $column++) {
            $numbers = range($column * 15 + 1, $column * 15 + 15);
            shuffle($numbers);
            $numbers = array_slice($numbers, 0, 5);
            sort($numbers);
            $card[] = $numbers;
        }
        $card[2][2] = 0;

        return $card;
    }

    private function bingoLines(array $card, array $balls): int
    {
        $hit = fn ($column, $row) => $card[$column][$row] === 0 || in_array($card[$column][$row], $balls, true);
        $lines = [];
        for ($i = 0; $i < 5; $i++) {
            $lines[] = array_map(fn ($j) => $hit($i, $j), range(0, 4));
            $lines[] = array_map(fn ($j) => $hit($j, $i), range(0, 4));
        }
        $lines[] = array_map(fn ($j) => $hit($j, $j), range(0, 4));
        $lines[] = array_map(fn ($j) => $hit($j, 4 - $j), range(0, 4));

        return count(array_filter($lines, fn ($line) => !in_array(false, $line, true)));
    }

    private function bichoGroup(string $number): int
    {
        $tens = (int) substr($number, -2);

        return $tens === 0 ? 25 : (int) ceil($tens / 4);
    }

    private function stakeRules(): array
    {
        return ['required', 'integer', 'min:' . config('betting.min_stake'), 'max:' . config('betting.max_stake')];
    }

    private function enabledModules(): array
    {
        return array_intersect_key(config('betting.modules'), array_flip(config('betting.enabled')));
    }

    private function ensureEnabled(string $module): void
    {
        abort_unless(isset($this->enabledModules()[$module]), 404);
    }
}
