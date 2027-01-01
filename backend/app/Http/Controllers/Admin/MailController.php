<?php

namespace App\Http\Controllers\Admin;

use App\Administration\Audit;
use App\Administration\MailSettings;
use App\Mail\SmtpTest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class MailController
{
    public function index(MailSettings $mail)
    {
        return view('admin.mail', ['title' => RecordsController::SECTIONS['mail'], 'section' => 'mail', 'smtp' => $mail->visible()]);
    }

    public function update(Request $request, MailSettings $mail)
    {
        $data = $request->validate([
            'host' => ['required', 'string', 'max:253', 'regex:/\A[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\z/i'],
            'port' => 'required|integer|between:1,65535',
            'encryption' => ['required', Rule::in(array_keys(MailSettings::ENCRYPTION))],
            'username' => 'required|string|max:254',
            'password' => [Rule::requiredIf(! $mail->visible()['has_password']), 'nullable', 'string', 'max:200'],
            'from_address' => 'required|email|max:254',
            'from_name' => 'required|string|max:80',
        ], attributes: [
            'host' => 'SMTP sunucusu', 'port' => 'port', 'encryption' => 'güvenlik', 'username' => 'kullanıcı adı',
            'password' => 'şifre', 'from_address' => 'gönderici adresi', 'from_name' => 'gönderici adı',
        ]);
        $data['port'] = (int) $data['port'];
        $changed = filled($data['password'] ?? null);
        DB::transaction(function () use ($request, $mail, $data, $changed): void {
            $mail->save($data);
            Audit::record($request, 'mail.update', 'settings', null,
                ['password_changed' => $changed] + collect($data)->except('password')->all());
        });

        return back()->with('status', 'E-posta ayarları kaydedildi. Test e-postası göndererek doğrula.');
    }

    public function test(Request $request, MailSettings $mail)
    {
        $data = $request->validate(['test_email' => 'required|email|max:254'], attributes: ['test_email' => 'alıcı adresi']);
        try {
            Mail::to($data['test_email'])->send(new SmtpTest);
        } catch (\Throwable $error) {
            $message = $mail->sanitize($error->getMessage());
            logger()->warning('SMTP test failed.', ['error' => $message]);

            return back()->withInput()->withErrors(['test_email' => 'Gönderilemedi. Sunucunun yanıtı: '.$message]);
        }
        Audit::record($request, 'mail.test', 'settings', null);

        return back()->withInput()->with('status', 'Test e-postası SMTP sunucusuna teslim edildi. Gelen kutusunu (ve spam klasörünü) kontrol et.');
    }
}
