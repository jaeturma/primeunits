<?php

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(RbacSeeder::class));

function staffWithRole(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::query()->where('name', $role)->value('id'));

    return $user;
}

test('only a superadmin can reach site settings', function () {
    $this->actingAs(staffWithRole('admin'))->get('/adm/settings')->assertForbidden();
    $this->actingAs(staffWithRole('superadmin'))->get('/adm/settings')->assertOk();
});

test('secrets are encrypted, never sent back, and kept when left blank', function () {
    $admin = staffWithRole('superadmin');

    $this->actingAs($admin)->post('/adm/settings/google', [
        'enabled' => true, 'client_id' => 'abc', 'client_secret' => 'top-secret',
    ])->assertSessionHasNoErrors();
    $this->actingAs($admin)->post('/adm/settings/google', [
        'enabled' => true, 'client_id' => 'abc', 'client_secret' => '',
    ]);

    expect(Setting::get('google.client_secret'))->toBe('top-secret')
        ->and(DB::table('settings')->where('key', 'google.client_secret')->value('value'))->not->toContain('top-secret')
        ->and(config('services.google.enabled'))->toBe('1');

    $this->actingAs($admin)->get('/adm/settings')->assertOk()->assertDontSee('top-secret');
});

test('connection test reports whether google accepted the credentials', function () {
    Http::fakeSequence()
        ->push(['error' => 'invalid_grant'], 400)
        ->push(['error' => 'invalid_client'], 401);
    $admin = staffWithRole('superadmin');

    $this->actingAs($admin)->post('/adm/settings/google/test')->assertSessionHas('settingsResult.ok', true);
    $this->actingAs($admin)->post('/adm/settings/google/test')->assertSessionHas('settingsResult.ok', false);
});

test('legal pages show the draft until edited and strip raw html', function () {
    $this->get('/terms')->assertOk()->assertSee('Acceptance of these terms');

    $this->actingAs(staffWithRole('superadmin'))->post('/adm/settings/legal', [
        'terms' => "## Our terms\n<script>alert(1)</script>",
        'privacy' => 'Privacy text',
    ])->assertSessionHasNoErrors();

    $this->get('/terms')->assertOk()->assertSee('Our terms')->assertDontSee('<script>alert(1)', false);
});
