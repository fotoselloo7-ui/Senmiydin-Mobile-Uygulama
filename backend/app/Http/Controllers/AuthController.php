<?php

namespace App\Http\Controllers;

use App\Auth\ResetCode;
use App\Notifications\Inbox;

use App\Http\ApiResponse;
use App\Http\Resources\ProfileResource;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        self::normalize($request, 'username');
        self::normalize($request, 'email');
        // A Google / Apple identity that was just verified needs no password: the provider is the proof of identity,
        // and the app never sees (or asks for) the provider password. Older app versions still send an app password
        // of their own with a social sign-up; it is kept, so those accounts work exactly as before.
        $social = $request->attributes->get('social_identity');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'username' => [...self::usernameRules(), Rule::unique('users')],
            'email' => ['required', 'email', 'max:254', Rule::unique('users')],
            'password' => $social ? ['nullable', ...array_slice(self::newPasswordRules(), 1)] : self::newPasswordRules(),
            'birth_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01',
                'before_or_equal:'.now('Europe/Istanbul')->subYearsNoOverflow(app(\App\Administration\Settings::class)->get('minimum_age'))->toDateString()],
            ...PlaceController::rules(),
            'accepted_terms' => ['accepted'],
        ], self::validationMessages());
        PlaceController::apply($data);

        try {
            return DB::transaction(function () use ($data, $social) {
                unset($data['accepted_terms']);
                // Without an app password the account gets a random secret nobody knows; `has_password` records that.
                $passwordless = $social && blank($data['password'] ?? null);
                $data['password'] = Hash::make($passwordless ? Str::random(64) : $data['password']);
                $user = User::create($data);
                if ($passwordless) {
                    $user->forceFill(['has_password' => false])->save();
                }
                if ($identity = $social) {
                    DB::table('social_identities')->insert($identity + ['user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
                }

                return $this->issueToken($user, 201);
            });
        } catch (UniqueConstraintViolationException $exception) {
            foreach (['email', 'username'] as $field) {
                if (User::where($field, $data[$field])->exists()) {
                    throw ValidationException::withMessages([$field => self::validationMessages()[$field.'.unique']]);
                }
            }
            throw $exception;
        }
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string', 'max:72', self::bcryptInput()],
        ], self::validationMessages());

        $identifier = Str::lower(trim($data['identifier']));
        $field = str_contains($identifier, '@') ? 'email' : 'username';

        return DB::transaction(function () use ($field, $identifier, $data) {
            $user = User::where($field, $identifier)->lockForUpdate()->first();
            $hash = $user?->password ?? '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
            $valid = Hash::check($data['password'], $hash);
            if (! $user || ! $valid || $user->account_status !== 'active') {
                return ApiResponse::error(__('api.login_failed'), 401);
            }
            if (Hash::needsRehash($user->password)) {
                $user->password = Hash::make($data['password']);
            }

            return $this->issueToken($user);
        });
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        DB::transaction(function () use ($token): void {
            DB::table('user_devices')->where('personal_access_token_id', $token->id)->update(['is_active' => false]);
            $token->delete();
        });

        return ApiResponse::ok(message: __('api.logged_out'));
    }

    public function forgot(Request $request): JsonResponse
    {
        self::normalize($request, 'email');
        $data = $request->validate(['email' => ['required', 'email', 'max:254']], self::validationMessages());
        // Above the limit the answer stays the same; only no further mail is sent.
        if (ResetCode::maySend($data['email'])
            && Password::sendResetLink([...$data, 'account_status' => 'active']) !== Password::RESET_THROTTLED) {
            ResetCode::sent($data['email']);
        }

        return ApiResponse::ok(message: __('api.forgot_sent'));
    }

    public function reset(Request $request): JsonResponse
    {
        self::normalize($request, 'email');
        if (is_string($request->input('token'))) {
            $request->merge(['token' => preg_replace('/[\s-]+/u', '', $request->input('token'))]);
        }
        $data = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'token' => ['required', 'string', 'max:64'],
            'password' => [...self::newPasswordRules(), 'confirmed'],
            'password_confirmation' => ['required', 'string'],
        ], self::validationMessages());

        $status = DB::transaction(function () use ($data) {
            $account = User::where('email', $data['email'])->lockForUpdate()->first();
            if ($account && ! ResetCode::attempt($account)) {
                return Password::INVALID_TOKEN;
            }

            return Password::reset([...$data, 'account_status' => 'active'], function (User $user, string $password): void {
                $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60), 'has_password' => true])->save();
                $user->tokens()->delete();
                event(new PasswordReset($user));
                \Illuminate\Support\Facades\Mail::to($user->email)->queue((new \App\Mail\SecurityNotice('Hesabının şifresi sıfırlandı.'))->afterCommit());
            });
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => 'Sıfırlama kodu geçersiz veya süresi dolmuş.']);
        }

        return ApiResponse::ok(message: 'Şifren güncellendi.');
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:72', self::bcryptInput()],
            'password' => [...self::newPasswordRules(), 'confirmed', 'different:current_password'],
            'password_confirmation' => ['required', 'string'],
        ], self::validationMessages());

        DB::transaction(function () use ($request, $data): void {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            if (! Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'Mevcut şifren hatalı.']);
            }
            $user->forceFill(['password' => Hash::make($data['password']), 'remember_token' => Str::random(60), 'has_password' => true])->save();
            $user->tokens()->whereKeyNot($request->user()->currentAccessToken()->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            Inbox::add($user->id, null, 'system');
            \Illuminate\Support\Facades\Mail::to($user->email)->queue((new \App\Mail\SecurityNotice('Hesabının şifresi değiştirildi.'))->afterCommit());
        });

        return ApiResponse::ok(message: 'Şifren güncellendi.');
    }

    public function issueToken(User $user, int $status = 200): JsonResponse
    {
        $user->forceFill(['last_seen_at' => now()])->save();

        return ApiResponse::ok([
            'token' => $user->createToken('mobile')->plainTextToken,
            'user' => new ProfileResource($user->fresh(['city', 'place', 'interests'])),
        ], $status === 201 ? 'Hesabın oluşturuldu.' : 'Giriş yapıldı.', $status);
    }

    public static function usernameRules(): array
    {
        return ['required', 'string', 'min:3', 'max:24', 'regex:/\A[a-z0-9_.]+\z/'];
    }

    private static function newPasswordRules(): array
    {
        return ['required', 'string', PasswordRule::min(10)->letters()->numbers(), self::bcryptInput()];
    }

    private static function normalize(Request $request, string $key): void
    {
        $value = $request->input($key);
        if (is_string($value)) {
            $request->merge([$key => Str::lower(trim($value))]);
        }
    }

    public static function currentPasswordRules(): array
    {
        return ['required', 'string', 'max:72', self::bcryptInput()];
    }

    private static function bcryptInput(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_string($value)) {
                return;
            }
            if (strlen($value) > 72) {
                $fail(__('api.password_max_bytes'));
            } elseif (str_contains($value, "\0")) {
                $fail(__('api.password_invalid_char'));
            }
        };
    }

    public static function validationMessages(): array
    {
        return trans('api.validation', ['age' => app(\App\Administration\Settings::class)->get('minimum_age')]);
    }
}
