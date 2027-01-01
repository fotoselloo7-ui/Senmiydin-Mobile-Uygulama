<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\City;
use App\Models\User;
use App\Website\MemberCount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class MemberCountTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function member(string $username, string $email, array $state = []): User
    {
        $user = User::create(['name' => 'Üye', 'username' => $username, 'email' => $email, 'password' => 'Member123!',
            'birth_date' => '1990-01-01', 'city_id' => City::where('slug', 'alanya')->value('id')]);
        $user->forceFill($state)->save();

        return $user;
    }

    public function test_the_home_page_shows_the_real_member_count_in_both_languages(): void
    {
        $this->get('/')->assertOk()->assertDontSee('Kayıtlı Mobil Kullanıcı');

        $real = $this->member('deniz', 'deniz@mail.test');
        $this->member('elif', 'elif@mail.test');
        $real->createToken('mobile');
        $real->createToken('mobile');
        $this->member('review', 'review@senmiydin.tr');
        $this->member('demo', 'demo@senmiydin.local');
        $this->member('robot', 'robot@cloudtestlabaccounts.com');
        $this->member('gone', 'gone@deleted.invalid', ['account_status' => 'deleted', 'erased_at' => now()]);
        $this->member('boss', 'boss@mail.test');
        Admin::create(['name' => 'Yönetici', 'email' => 'boss@mail.test', 'password' => 'Secret1234!', 'role' => 'super_admin']);
        $this->member('playtester', 'tester@mail.test');
        config(['website.counter_excluded' => ['playtester']]);

        // The previous figure is served from the cache for two minutes, then the new accounts appear by themselves.
        $this->get('/')->assertDontSee('Kayıtlı Mobil Kullanıcı');
        $this->travel(3)->minutes();
        $this->get('/')->assertSee('<b>2</b> Kayıtlı Mobil Kullanıcı', false)->assertSee('Sen de yarım kalan hikâyelerin bir parçası ol.')
            ->assertDontSee('deniz@mail.test');
        $this->get('/en')->assertSee('<b>2</b> Registered Mobile Users', false)->assertDontSee('Kayıtlı Mobil');
        $this->get('/ozellikler')->assertDontSee('Kayıtlı Mobil Kullanıcı');
    }

    public function test_the_administrator_can_hide_the_figure_and_show_it_again(): void
    {
        $this->member('deniz', 'deniz@mail.test');
        $admin = Admin::create(['name' => 'Yönetici', 'email' => 'boss@mail.test', 'password' => 'Secret1234!', 'role' => 'super_admin']);
        $this->actingAs($admin, 'admin')->get('/admin/settings')->assertOk()->assertSee('name="member_count_enabled"', false);

        $this->post('/admin/settings', ['member_count_enabled' => '0'])->assertSessionHasNoErrors();
        $this->get('/')->assertOk()->assertDontSee('Kayıtlı Mobil Kullanıcı');
        $this->get('/en')->assertOk()->assertDontSee('Registered Mobile User');

        $this->post('/admin/settings', ['member_count_enabled' => '1'])->assertSessionHasNoErrors();
        $this->get('/')->assertSee('<b>1</b> Kayıtlı Mobil Kullanıcı', false);
        $this->get('/en')->assertSee('<b>1</b> Registered Mobile User', false);
    }

    public function test_large_figures_follow_the_page_language(): void
    {
        Cache::put(MemberCount::CACHE_KEY, 12345, 60);
        $this->get('/')->assertSee('<b>12.345</b>', false);
        $this->get('/en')->assertSee('<b>12,345</b>', false);
    }
}
