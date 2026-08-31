<?php

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\QueryException;

test('social account can be created for a user', function () {
    $user = User::factory()->create();

    $socialAccount = SocialAccount::create([
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-123456',
    ]);

    expect($socialAccount)->not->toBeNull()
        ->and($socialAccount->user_id)->toBe($user->id)
        ->and($socialAccount->provider)->toBe('google')
        ->and($socialAccount->provider_id)->toBe('google-123456');

    $this->assertDatabaseHas('social_accounts', [
        'id' => $socialAccount->id,
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-123456',
    ]);
});

test('social account belongs to a user', function () {
    $user = User::factory()->create(['name' => 'John Doe']);
    $socialAccount = SocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-user-1',
    ]);

    expect($socialAccount->user)->toBeInstanceOf(User::class)
        ->and($socialAccount->user->id)->toBe($user->id)
        ->and($socialAccount->user->name)->toBe('John Doe');
});

test('user can have multiple social accounts', function () {
    $user = User::factory()->create();

    $googleAccount = SocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-999',
    ]);

    $githubAccount = SocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider' => 'github',
        'provider_id' => 'github-888',
    ]);

    $user->refresh();

    expect($user->socialAccounts)->toHaveCount(2)
        ->and($user->socialAccounts->pluck('provider')->all())->toEqualCanonicalizing(['google', 'github'])
        ->and($user->socialAccounts->pluck('provider_id')->all())->toEqualCanonicalizing(['google-999', 'github-888']);
});

test('provider and provider_id combination must be unique', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();

    SocialAccount::create([
        'user_id' => $user1->id,
        'provider' => 'google',
        'provider_id' => 'duplicate-google-id',
    ]);

    expect(fn () => SocialAccount::create([
        'user_id' => $user2->id,
        'provider' => 'google',
        'provider_id' => 'duplicate-google-id',
    ]))->toThrow(QueryException::class);
});

test('same provider_id can exist under different providers', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();

    $google = SocialAccount::create([
        'user_id' => $user1->id,
        'provider' => 'google',
        'provider_id' => 'common-id-123',
    ]);

    $github = SocialAccount::create([
        'user_id' => $user2->id,
        'provider' => 'github',
        'provider_id' => 'common-id-123',
    ]);

    expect($google)->not->toBeNull()
        ->and($github)->not->toBeNull();

    $this->assertDatabaseCount('social_accounts', 2);
});

test('deleting a user cascades and deletes associated social accounts', function () {
    $user = User::factory()->create();

    $account1 = SocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider' => 'google',
    ]);

    $account2 = SocialAccount::factory()->create([
        'user_id' => $user->id,
        'provider' => 'github',
    ]);

    $this->assertDatabaseHas('social_accounts', ['id' => $account1->id]);
    $this->assertDatabaseHas('social_accounts', ['id' => $account2->id]);

    $user->delete();

    $this->assertDatabaseMissing('social_accounts', ['id' => $account1->id]);
    $this->assertDatabaseMissing('social_accounts', ['id' => $account2->id]);
});
