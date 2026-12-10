<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    config(['services.google.enabled' => '1', 'services.facebook.enabled' => '1']);
});

function fakeSocialUser(string $provider, string $email, bool $verified = true): void
{
    $user = (new SocialiteUser)
        ->setRaw(['email_verified' => $verified])
        ->map(['id' => "{$provider}-1", 'name' => 'Social Person', 'email' => $email]);

    Socialite::shouldReceive('driver->user')->andReturn($user);
}

test('a new google account is created, verified and signed in', function () {
    fakeSocialUser('google', 'new@example.com');

    $this->get('/auth/google/callback')->assertRedirect(route('dashboard'));

    $user = User::query()->sole();
    expect($user->google_id)->toBe('google-1')
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->username)->not->toBeEmpty();
    $this->assertAuthenticatedAs($user);
});

test('google links to an unverified account and discards its password', function () {
    $squatter = User::factory()->unverified()->create(['email' => 'victim@example.com']);
    fakeSocialUser('google', 'victim@example.com');

    $this->get('/auth/google/callback');

    $this->assertAuthenticatedAs($squatter->fresh());
    expect(Hash::check('password', $squatter->fresh()->password))->toBeFalse();
});

test('unsafe social sign-ins are refused', function (string $provider, bool $verified, Closure $existing) {
    $existing();
    fakeSocialUser($provider, 'person@example.com', $verified);

    $this->get("/auth/{$provider}/callback")
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('username');

    $this->assertGuest();
})->with([
    'unverified google email' => ['google', false, fn () => null],
    'facebook onto an existing email' => ['facebook', true, fn () => User::factory()->create(['email' => 'person@example.com'])],
    'staff account' => ['google', true, fn () => User::factory()->create(['email' => 'person@example.com'])
        ->roles()->attach(Role::query()->where('name', 'superadmin')->value('id'))],
    'two-factor account' => ['google', true, fn () => User::factory()->withTwoFactor()->create(['email' => 'person@example.com'])],
]);

test('a disabled provider is not reachable', function () {
    config(['services.google.enabled' => '0']);

    $this->get('/auth/google')->assertNotFound();
});
