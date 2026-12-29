<?php

namespace App\Http\Controllers\Api\Auth;

use App\Models\SpinRuns;
use App\Models\Setting;
use App\Models\Wallet;
use App\Traits\Affiliates\AffiliateHistoryTrait;
use App\Http\Controllers\Controller;
use App\Models\AffiliateHistory;
use App\Models\User;
use App\Services\Whatsapp\WhatsappOutbox;
use App\Support\Utm;
use Illuminate\Http\Request;
use Tymon\JWTAuth\Exceptions\JWTException;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    use AffiliateHistoryTrait;

    private const RESET_MINUTES = 15;

    /**
     * Create a new AuthController instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth.jwt', ['except' => ['login', 'register', 'submitForgetPassword', 'submitResetPassword']]);
    }

    /**
     * Get a JWT via given credentials.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function login()
    {
        try {
            $credentials = request()->validate(['email' => 'required|string|max:191', 'password' => 'required|string|max:191']);

            if (!$token = auth('api')->attempt($credentials)) {
                return response()->json(['error' => trans('Check credentials')], 400);
            }

            if (auth('api')->user()->banned) {
                auth('api')->logout();
                return response()->json(['error' => 'Conta bloqueada'], 403);
            }
            auth('api')->user()->recordLogin();

            return $this->respondWithToken($token);
        } catch (ValidationException) {
            return response()->json(['error' => trans('Check credentials')], 400);
        } catch (JWTException $e) {
            return response()->json([
                'error' => 'Could not create token'
            ], 400);
        }
    }

    /**
     * Register a new user.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function register(Request $request)
    {
        try {
            $setting = \Helper::getSetting();

            $rules = [
                'cpf'          => 'required|string|max:20',
                'phone'        => 'required|string|max:30',
                'email'        => 'required|string|email|max:191|unique:users',
                'password'     => ['required', 'string', 'max:191', Rules\Password::min(6)],
                'term_a'       => 'required',
            ];

            $validator = Validator::make($request->all(), $rules);

            if ($validator->fails()) {
                return response()->json($validator->errors(), 400);
            }

            $userData = $request->only(['cpf', 'phone', 'password', 'email']);
            $userData['name'] = $request->email;  // Usar um nome padrão ou adicionar campo no formulário

            if ($user = User::create($userData)) {
                if (is_string($request->reference_code) && $request->reference_code !== '') {
                    $checkAffiliate = User::where('inviter_code', $request->reference_code)->first();
                    if (!empty($checkAffiliate)) {
                        $user->update(['inviter' => $checkAffiliate->id]);
                        self::saveAffiliateHistory($user);
                    }
                }
                $this->createWallet($user);
                Utm::attach($user, $request);

                // Um erro no WhatsApp não pode impedir o cadastro
                try {
                    WhatsappOutbox::welcome($user);
                } catch (\Throwable $e) {
                    report($e);
                }

                if ($setting->disable_spin) {
                    if (is_string($request->spin_token)) {
                        $this->redeemSpin($user, $request->spin_token);
                    }
                }

                $credentials = $request->only(['email', 'password']);
                $token = auth('api')->attempt($credentials);
                if (!$token) {
                    return response()->json(['error' => 'Unauthorized'], 401);
                }
                $user->recordLogin();

                return $this->respondWithToken($token);
            }
        } catch (\Exception $e) {
            // O detalhe do erro vai para o log: pode ter dados do banco
            report($e);
            return response()->json(['error' => 'Não foi possível concluir o cadastro. Tente novamente.'], 400);
        }
    }

    /** Credita o prêmio da roleta. Apagar o giro antes de pagar garante que ele só vale uma vez. */
    private function redeemSpin(User $user, string $token): void
    {
        $data = json_decode((string) base64_decode($token), true);
        $key = $data['signature'] ?? null;
        $nonce = $data['nonce'] ?? null;
        if (!is_string($key) || !is_string($nonce)) {
            return;
        }

        $run = SpinRuns::where(['key' => $key, 'nonce' => $nonce])->first();
        $value = (float) (json_decode((string) $run?->prize, true)['value'] ?? 0);
        if ($value > 0 && SpinRuns::whereKey($run->id)->delete() === 1) {
            Wallet::where('user_id', $user->id)->increment('balance_bonus', $value);
        }
    }

    /**
     * @param $user
     * @return void
     */
    private function createWallet($user)
    {
        $setting = \Helper::getSetting();

        Wallet::create([
            'user_id'   => $user->id,
            'currency'  => $setting->currency_code,
            'symbol'    => $setting->prefix,
            'balance_bonus' => 0,
            'active'    => 1
        ]);
    }

    /**
     * Get the authenticated User.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function me()
    {
        return response()->json(auth('api')->user());
    }

    /**
     * Log the user out (Invalidate the token).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function logout()
    {
        auth('api')->logout();

        return response()->json(['message' => 'Successfully logged out']);
    }

    /**
     * Refresh a token.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function refresh()
    {
        return $this->respondWithToken(auth('api')->refresh());
    }

    public function submitForgetPassword(Request $request)
    {
        $request->validate(['email' => 'required|string|email|max:191']);

        // A resposta é a mesma com ou sem conta, para não revelar quem é cliente
        $answer = response()->json(['status' => true, 'message' => 'We have emailed your password reset link!'], 200);
        $user = User::where('email', $request->email)->first();
        if (!$user) {
            return $answer;
        }

        // No banco fica só o hash: quem ler a tabela não consegue usar o link
        $token = Str::random(60);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            ['token' => hash('sha256', $token), 'created_at' => now()]
        );

        // Endereço fixo do site: o cabeçalho Host vem do visitante e poderia levar o link para outro domínio
        $link = rtrim(config('app.url'), '/') . '/reset-password/' . $token;
        try {
            Mail::send('emails.forget-password', ['token' => $token, 'resetLink' => $link], function ($message) use ($user) {
                $message->to($user->email)->subject('Reset Password');
            });
        } catch (\Throwable $e) {
            report($e);
        }

        return $answer;
    }

    public function submitResetPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|string|email|max:191',
            'token' => 'required|string',
            'password' => 'required|string|min:6|max:191|confirmed'
        ]);

        // Apagar o token antes de trocar a senha garante um único uso
        $valid = DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->where('token', hash('sha256', $request->token))
            ->where('created_at', '>', now()->subMinutes(self::RESET_MINUTES))
            ->delete();
        $user = $valid ? User::where('email', $request->email)->first() : null;
        if (!$user) {
            return response()->json(['error' => 'Invalid or expired token.'], 400);
        }

        $user->update(['password' => $request->password]);

        return response()->json(['status' => true, 'message' => 'Your password has been changed!'], 200);
    }

    protected function respondWithToken(string $token)
    {
        return response()->json([
            'access_token' => $token,
            'token_type' => 'bearer',
            'user' => auth('api')->user(),
            'expires_in' => auth('api')->factory()->getTTL() * 60
        ]);
    }
}
