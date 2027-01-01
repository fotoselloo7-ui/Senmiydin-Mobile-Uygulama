<?php

namespace Tests\Feature;

use App\Administration\MailSettings;
use App\Administration\Settings;
use App\Mail\SmtpTest;
use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const FORM = ['host' => 'mail.senmiydin.tr', 'port' => 465, 'encryption' => 'ssl', 'username' => 'destek@senmiydin.tr',
        'password' => 'mailbox-Secret-77', 'from_address' => 'destek@senmiydin.tr', 'from_name' => 'SenMiydin?'];

    private function admin(string $role = 'super_admin'): Admin
    {
        return Admin::create(['name' => 'Yönetici', 'email' => $role.'@example.test', 'password' => 'Secret1234!', 'role' => $role]);
    }

    public function test_saved_smtp_settings_are_encrypted_hidden_and_used_by_the_mailer(): void
    {
        $this->actingAs($this->admin(), 'admin')->post('/admin/mail', self::FORM)->assertSessionHasNoErrors();

        $this->assertStringNotContainsString('mailbox-Secret-77', DB::table('system_settings')->where('key', 'smtp')->value('value'));
        $this->assertStringNotContainsString('mailbox-Secret-77', DB::table('admin_audit_logs')->pluck('metadata')->implode(' '));
        $this->assertArrayNotHasKey('smtp', app(Settings::class)->all());
        $this->get('/admin/mail')->assertOk()->assertSee('mail.senmiydin.tr')->assertDontSee('mailbox-Secret-77');
        $this->getJson('/api/v1/app-config')->assertOk()->assertDontSee('mail.senmiydin.tr');

        $this->app->forgetInstance('mail.manager');
        $transport = app('mail.manager')->mailer()->getSymfonyTransport();
        $this->assertSame('smtps://mail.senmiydin.tr', (string) $transport);
        $this->assertSame('mailbox-Secret-77', $transport->getPassword());
        $this->assertSame(['address' => 'destek@senmiydin.tr', 'name' => 'SenMiydin?'], config('mail.from'));
    }

    public function test_a_blank_password_keeps_the_saved_one_and_starttls_is_enforced(): void
    {
        $this->actingAs($this->admin(), 'admin')->post('/admin/mail', self::FORM);
        $this->post('/admin/mail', ['port' => 587, 'encryption' => 'tls', 'password' => ''] + self::FORM)->assertSessionHasNoErrors();
        app(MailSettings::class)->apply();
        $this->assertSame('mailbox-Secret-77', config('mail.mailers.smtp.password'));
        $this->assertTrue(config('mail.mailers.smtp.require_tls'));
        $this->app->forgetInstance('mail.manager');
        $this->assertTrue(app('mail.manager')->mailer()->getSymfonyTransport()->isTlsRequired());
    }

    public function test_the_server_env_password_is_kept_until_it_is_replaced(): void
    {
        config(['mail.mailers.smtp.password' => 'from-env-only']);
        $this->actingAs($this->admin(), 'admin')->get('/admin/mail')->assertOk()->assertDontSee('from-env-only');
        $this->post('/admin/mail', ['password' => ''] + self::FORM)->assertSessionHasNoErrors();
        app(MailSettings::class)->apply();
        $this->assertSame('from-env-only', config('mail.mailers.smtp.password'));
    }

    public function test_invalid_values_and_moderators_are_refused(): void
    {
        $this->actingAs($this->admin(), 'admin')->from('/admin/mail')
            ->post('/admin/mail', ['host' => 'http://x/', 'encryption' => 'none', 'password' => ''] + self::FORM)
            ->assertSessionHasErrors(['host', 'encryption', 'password']);
        $this->assertNull(session()->getOldInput('password'));
        $this->actingAs($this->admin('moderator'), 'admin')->get('/admin/mail')->assertForbidden();
        $this->post('/admin/mail', self::FORM)->assertForbidden();
        $this->post('/admin/mail/test', ['test_email' => 'a@example.test'])->assertForbidden();
    }

    public function test_the_test_mail_is_sent_at_once_and_a_failure_is_reported_without_the_password(): void
    {
        $this->actingAs($this->admin(), 'admin');
        Mail::fake();
        $this->post('/admin/mail/test', ['test_email' => 'owner@example.com'])->assertSessionHasNoErrors()->assertSessionHas('status');
        Mail::assertSent(SmtpTest::class, fn ($mail) => $mail->hasTo('owner@example.com'));
        Mail::assertNotQueued(SmtpTest::class);

        app(MailSettings::class)->save(self::FORM);
        Mail::shouldReceive('to->send')->andThrow(new \RuntimeException('535 rejected mailbox-Secret-77 '.base64_encode('mailbox-Secret-77')));
        $this->post('/admin/mail/test', ['test_email' => 'owner@example.com'])->assertSessionHasErrors('test_email');
        $error = session('errors')->first('test_email');
        $this->assertStringContainsString('535 rejected', $error);
        $this->assertStringNotContainsString('mailbox-Secret-77', $error);
        $this->assertStringNotContainsString(base64_encode('mailbox-Secret-77'), $error);
    }

    public function test_the_owner_command_creates_then_updates_a_super_administrator(): void
    {
        $ask = ['Yeni parola (en az 10 karakter, yazarken görünmez)', 'Parolayı doğrula'];
        $this->artisan('admin:owner', ['email' => 'owner@example.test'])->expectsQuestion($ask[0], 'short')->expectsQuestion($ask[1], 'short')->assertFailed();
        $this->assertDatabaseCount('admins', 0);
        $this->artisan('admin:owner', ['email' => 'Owner@example.test'])->expectsQuestion($ask[0], 'first-pass-1')->expectsQuestion($ask[1], 'first-pass-1')->assertSuccessful();
        Admin::query()->update(['role' => 'moderator', 'is_active' => false]);
        $this->artisan('admin:owner', ['email' => 'new@example.test', '--from' => 'owner@example.test'])
            ->expectsQuestion($ask[0], 'second-pass-2')->expectsQuestion($ask[1], 'second-pass-2')->assertSuccessful();
        $admin = Admin::sole();
        $this->assertSame(['new@example.test', 'super_admin', true], [$admin->email, $admin->role, $admin->is_active]);
        $this->assertTrue(Hash::check('second-pass-2', $admin->password));
    }
}
