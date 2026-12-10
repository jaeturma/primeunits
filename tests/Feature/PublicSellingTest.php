<?php

use App\Models\Category;
use App\Models\Listing;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
    $this->seed(CategorySeeder::class);
    Storage::fake('local');
    Storage::fake('public');
});

/** @return array<string, mixed> */
function sellPayload(): array
{
    $category = Category::query()->where('is_active', true)->whereDoesntHave('accessRule')->firstOrFail();
    $category->specFields()->update(['required' => false]);

    return [
        'title' => 'Family sedan',
        'category_id' => $category->id,
        'price' => '250000',
        'condition' => Listing::ConditionUsed,
        'valid_id_file' => UploadedFile::fake()->image('id.jpg'),
        'or_cr_file' => UploadedFile::fake()->image('orcr.jpg'),
    ];
}

test('guests can open the sell form but cannot publish', function () {
    $this->get(route('listings.sell'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('sell'));

    $this->post(route('listings.sell.store'), sellPayload())->assertRedirect(route('login'));

    expect(Listing::query()->count())->toBe(0);
});

test('unverified accounts cannot publish', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->post(route('listings.sell.store'), sellPayload())
        ->assertRedirect(route('verification.notice'));

    expect(Listing::query()->count())->toBe(0);
});

test('any verified account can publish with ID and OR/CR, pending approval', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('listings.sell.store'), sellPayload())
        ->assertSessionHasNoErrors()
        ->assertRedirect('/my/listings');

    $listing = Listing::query()->sole();

    expect($listing->status)->toBe(Listing::StatusPending)
        ->and($listing->user_id)->toBe($user->id);
    Storage::disk('local')->assertExists($listing->or_cr_file);

    $this->actingAs($user)->get('/my/listings')->assertOk();
    $this->actingAs($user)->get("/my/listings/{$listing->id}/edit")->assertOk();
    $this->actingAs(User::factory()->create())->get("/my/listings/{$listing->id}/edit")->assertForbidden();
});

test('publishing without ownership documents is refused', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('listings.sell.store'), [...sellPayload(), 'valid_id_file' => null, 'or_cr_file' => null])
        ->assertSessionHasErrors(['valid_id_file', 'or_cr_file']);
});

test('recaptcha is enforced on registration and new listings when enabled', function () {
    config([
        'services.recaptcha.enabled' => '1',
        'services.recaptcha.site_key' => 'site',
        'services.recaptcha.secret_key' => 'secret',
    ]);
    Http::fake(['www.google.com/*' => Http::response(['success' => false])]);

    $this->post(route('register.store'), [
        'name' => 'Bot', 'username' => 'bot_user', 'email' => 'bot@example.com',
        'password' => 'password', 'password_confirmation' => 'password',
    ])->assertSessionHasErrors('g-recaptcha-response');

    $this->actingAs(User::factory()->create())
        ->post(route('listings.sell.store'), [...sellPayload(), 'g-recaptcha-response' => 'bad'])
        ->assertSessionHasErrors('g-recaptcha-response');

    expect(Listing::query()->count())->toBe(0);
});
