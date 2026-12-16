<?php

use App\Models\Listing;
use App\Models\ListingPhoto;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

test('demo homes get credited photos', function () {
    Storage::fake('public');

    $this->seed(DatabaseSeeder::class);

    expect(Listing::count())->toBe(33);

    Listing::with('photos')->get()->each(function (Listing $listing) {
        expect($listing->photos)->toHaveCount(2)
            ->and($listing->description)->toContain('CC BY-SA 4.0');
        Storage::disk('public')->assertExists($listing->photos->pluck('path')->all());
    });
});

test('seeding again fills in missing photos without duplicating anything', function () {
    Storage::fake('public');
    $this->seed(DatabaseSeeder::class);
    ListingPhoto::where('listing_id', Listing::min('id'))->delete();

    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(5)
        ->and(Listing::count())->toBe(33)
        ->and(ListingPhoto::count())->toBe(66);
});

test('seeded accounts can use the site straight away', function () {
    Storage::fake('public');

    $this->seed(DatabaseSeeder::class);

    $accounts = User::with('verification')->get()->toBase()->keyBy('email');

    expect($accounts->every->hasVerifiedEmail())->toBeTrue()
        ->and($accounts['admin@example.com']->isAdmin())->toBeTrue()
        ->and($accounts['landlord@example.com']->isLandlord())->toBeTrue()
        ->and($accounts->only(['student@example.com', 'student2@example.com', 'student3@example.com'])->every->isStudent())->toBeTrue()
        ->and($accounts->except('admin@example.com')->every->isVerified())->toBeTrue();
    expect(Listing::query()->visible()->count())->toBe(33);
});

test('production accounts get a random password that is printed once', function () {
    Storage::fake('public');
    $this->app->detectEnvironment(fn () => 'production');

    Artisan::call('db:seed', ['--force' => true]);

    preg_match('/admin@example\.com\s+(\S+)/', Artisan::output(), $printed);
    $admin = User::firstWhere('email', 'admin@example.com');

    expect(Hash::check($printed[1], $admin->password))->toBeTrue()
        ->and(User::all()->contains(fn (User $user) => Hash::check('password', $user->password)))->toBeFalse();
});

test('an account someone else registered under a demo address is not adopted', function () {
    Storage::fake('public');
    $squatter = User::factory()->landlord()->unverified()->create(['email' => 'landlord@example.com']);

    expect(fn () => $this->seed(DatabaseSeeder::class))->toThrow(RuntimeException::class);

    expect($squatter->fresh()->verification)->toBeNull()
        ->and(Listing::count())->toBe(0);
});
