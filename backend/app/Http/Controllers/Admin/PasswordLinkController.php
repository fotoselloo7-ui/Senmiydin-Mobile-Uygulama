<?php

namespace App\Http\Controllers\Admin;

use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * Lets an administrator choose a password from a link made on the server (`php artisan admin:owner <e-mail> --link`).
 * The link is signed, lives 30 minutes and works once: its state is tied to the current password hash.
 */
class PasswordLinkController
{
    public static function link(Admin $admin): string
    {
        return rtrim(config('app.url'), '/').URL::temporarySignedRoute('admin.password.show', now()->addMinutes(30),
            ['admin' => $admin->id, 'state' => self::state($admin)], absolute: false);
    }

    public function show(Request $request, int $admin, string $state)
    {
        return response()->view('admin.set_password', ['admin' => $this->admin($admin, $state), 'action' => $request->getRequestUri()])
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request, int $admin, string $state)
    {
        $account = $this->admin($admin, $state);
        $data = $request->validate(['password' => ['required', 'string', 'min:10', 'confirmed', fn ($attribute, $value, $fail) =>
            strlen($value) > 72 ? $fail('Parola en fazla 72 bayt olabilir.') : null]], [
                'password.min' => 'Parola en az 10 karakter olmalı.', 'password.confirmed' => 'Parolalar aynı değil.',
            ]);
        $account->forceFill(['password' => $data['password']])->save();

        return redirect()->route('admin.login')->withInput(['email' => $account->email])
            ->with('status', 'Parolan kaydedildi. Şimdi giriş yapabilirsin.');
    }

    private function admin(int $id, string $state): Admin
    {
        $admin = Admin::where('is_active', true)->findOrFail($id);
        abort_unless(hash_equals(self::state($admin), $state), 403);

        return $admin;
    }

    private static function state(Admin $admin): string
    {
        return hash_hmac('sha256', $admin->id.'|'.$admin->email.'|'.$admin->password, config('app.key'));
    }
}
