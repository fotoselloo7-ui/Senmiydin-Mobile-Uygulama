<?php

namespace Tests\Feature;

use App\Auth\ResetCode;
use App\Models\City;
use App\Models\User;
use App\Notifications\PasswordResetCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class ResetCodeTest extends TestCase
{
    use RefreshDatabase;

    private const NEW = 'BrandNewPass42';

    private int $address = 0;

    private function member(): User
    {
        $this->seed();

        return User::create(['name' => 'Deniz & Kaya', 'username' => 'denizk', 'email' => 'denizk@example.test', 'password' => 'Account12345!',
            'birth_date' => '1995-01-01', 'city_id' => City::first()->id]);
    }

    /** Every call comes from another address, so only the per-code and per-account limits are at work. */
    private function send(string $path, array $body)
    {
        $ip = '10.1.'.intdiv(++$this->address, 250).'.'.($this->address % 250 + 1);

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/auth/'.$path, $body);
    }

    private function reset(string $code, string $password = self::NEW)
    {
        return $this->send('reset-password', ['email' => 'denizk@example.test', 'token' => $code,
            'password' => $password, 'password_confirmation' => $password]);
    }

    private function wrong(string $code): string
    {
        return str_pad((string) (((int) $code + 1) % 100000), 5, '0', STR_PAD_LEFT);
    }

    public function test_the_code_is_five_digits_and_only_its_hash_is_stored(): void
    {
        $user = $this->member();
        for ($i = 0; $i < 20; $i++) {
            $code = Password::broker()->createToken($user);
            $this->assertMatchesRegularExpression('/^\d{5}$/', $code);
        }
        $this->assertTrue(Hash::check($code, DB::table('password_reset_tokens')->value('token')));
    }

    public function test_a_code_with_leading_zeros_and_pasted_spaces_works_once(): void
    {
        $user = $this->member();
        DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => Hash::make('00042'), 'created_at' => now()]);
        $this->reset(' 00 042 ')->assertOk();
        $this->assertTrue(Hash::check(self::NEW, $user->fresh()->password));
        $this->reset('00042')->assertUnprocessable()->assertJsonValidationErrors('token');
    }

    public function test_five_wrong_tries_kill_the_code_and_a_new_code_works(): void
    {
        $user = $this->member();
        $code = Password::broker()->createToken($user);
        $this->reset($code, 'short')->assertUnprocessable()->assertJsonValidationErrors('password');
        for ($i = 0; $i < ResetCode::TRIES; $i++) {
            $this->reset($this->wrong($code))->assertUnprocessable()->assertJsonValidationErrors('token');
        }
        $this->reset($code)->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->assertTrue(Hash::check('Account12345!', $user->fresh()->password));

        $this->reset(Password::broker()->createToken($user))->assertOk();
    }

    public function test_the_fifth_try_still_works(): void
    {
        $code = Password::broker()->createToken($this->member());
        for ($i = 1; $i < ResetCode::TRIES; $i++) {
            $this->reset($this->wrong($code))->assertUnprocessable();
        }
        $this->reset($code)->assertOk();
    }

    public function test_a_code_expires_after_fifteen_minutes(): void
    {
        $code = Password::broker()->createToken($this->member());
        $this->travel(16)->minutes();
        $this->reset($code)->assertUnprocessable()->assertJsonValidationErrors('token');
    }

    public function test_an_address_gets_a_limited_number_of_codes_without_saying_so(): void
    {
        Notification::fake();
        $user = $this->member();
        $first = $this->send('forgot-password', ['email' => $user->email])->assertOk();
        $this->send('forgot-password', ['email' => $user->email])->assertOk();
        Notification::assertSentToTimes($user, PasswordResetCode::class, 1);
        for ($i = 1; $i < ResetCode::PER_HOUR + 3; $i++) {
            $this->travel(61)->seconds();
            $this->send('forgot-password', ['email' => $user->email])->assertOk()->assertExactJson($first->json());
        }
        Notification::assertSentToTimes($user, PasswordResetCode::class, ResetCode::PER_HOUR);
        $this->travel(61)->minutes();
        $this->send('forgot-password', ['email' => $user->email])->assertOk();
        Notification::assertSentToTimes($user, PasswordResetCode::class, ResetCode::PER_HOUR + 1);
    }

    public function test_the_mail_is_in_the_members_language_and_links_to_the_copy_page(): void
    {
        $user = $this->member();
        $html = (string) (new PasswordResetCode('00042'))->toMail($user)->render();
        $this->assertStringContainsString('Kodu kopyala', $html);
        $this->assertStringContainsString('/kod#00042"', $html);
        $this->assertStringContainsString('15 dakika', $html);
        $this->assertStringContainsString('Merhaba Deniz &amp; Kaya,', $html);
        $this->assertStringNotContainsString('Regards', $html);

        $user->preferred_locale = 'en';
        $mail = (new PasswordResetCode('00042'))->toMail($user);
        $this->assertSame('Your SenMiydin? password reset code', $mail->subject);
        $this->assertStringContainsString('/en/code#00042"', (string) $mail->render());
        $text = view($mail->view[1], $mail->viewData)->render();
        $this->assertStringContainsString('Hi Deniz & Kaya,', $text);
        $this->assertStringContainsString("\n00042\n", str_replace("\r\n", "\n", $text));
    }

    public function test_the_copy_page_is_private_and_bilingual(): void
    {
        foreach (['/kod' => 'Kodu kopyala', '/en/code' => 'Copy code'] as $path => $label) {
            $this->get($path)->assertOk()->assertSee($label)
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
    }
}
