<?php

use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia;

it('shows the manager the details of their own business', function () {
    $business = $this->makeBusiness(['address' => 'تهران، ونک', 'description' => 'کلینیک پوست و مو']);

    $this->actingAs($business->owner)
        ->get(route('business-profile.edit'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('dashboard/BusinessProfile')
            ->where('business.id', $business->id)
            ->where('business.name', $business->name)
            ->where('business.slug', $business->slug)
            ->where('business.address', 'تهران، ونک')
            ->where('business.description', 'کلینیک پوست و مو')
            ->where('business.is_active', true)
            ->where('business.payment_required', false)
            ->where('business.payment_deadline_minutes', 15));
});

it('saves the details the manager edits, with the phone in its canonical form', function (string $typed, string $stored) {
    $business = $this->makeBusiness();

    $this->actingAs($business->owner)
        ->from(route('business-profile.edit'))
        ->patch(route('business-profile.update'), [
            'name' => 'کلینیک مهر',
            'phone' => $typed,
            'address' => 'تهران، خیابان ولیعصر',
            'description' => 'پوست، مو و زیبایی',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('business-profile.edit'));

    expect($business->fresh())
        ->name->toBe('کلینیک مهر')
        ->phone->toBe($stored)
        ->address->toBe('تهران، خیابان ولیعصر')
        ->description->toBe('پوست، مو و زیبایی');
})->with([
    'a landline with separators' => ['021-8877 6655', '02188776655'],
    'Persian digits' => ['۰۲۱۸۸۷۷۶۶۵۵', '02188776655'],
    'an international prefix' => ['+98 912 123 4567', '09121234567'],
]);

it('clears an address or description the manager empties', function () {
    $business = $this->makeBusiness(['address' => 'تهران', 'description' => 'توضیح قدیمی']);

    $this->actingAs($business->owner)
        ->patch(route('business-profile.update'), ['name' => $business->name, 'phone' => '02100000000', 'address' => '', 'description' => ''])
        ->assertSessionHasNoErrors();

    expect($business->fresh())
        ->address->toBeNull()
        ->description->toBeNull();
});

it('rejects details that would break the booking page', function (array $payload, string $field) {
    $business = $this->makeBusiness();
    $before = $business->fresh()->getAttributes();

    $this->actingAs($business->owner)
        ->patch(route('business-profile.update'), $payload + ['name' => 'کلینیک مهر', 'phone' => '02188776655'])
        ->assertSessionHasErrors($field);

    expect($business->fresh()->getAttributes())->toBe($before);
})->with([
    'no name' => [['name' => ''], 'name'],
    'a name over 120 characters' => [['name' => str_repeat('ن', 121)], 'name'],
    'no phone' => [['phone' => ''], 'phone'],
    'a phone without digits' => [['phone' => 'تماس بگیرید'], 'phone'],
    'a phone one digit short' => [['phone' => '0218877665'], 'phone'],
    'a foreign phone' => [['phone' => '+44 20 7946 0958'], 'phone'],
    'an address over 255 characters' => [['address' => str_repeat('a', 256)], 'address'],
    'a description over 1000 characters' => [['description' => str_repeat('a', 1001)], 'description'],
]);

it('never lets the form change what the platform operator controls', function () {
    $business = $this->makeBusiness(['category' => Business::CATEGORY_MEDICAL]);
    $stranger = User::factory()->create();

    $this->actingAs($business->owner)
        ->patch(route('business-profile.update'), [
            'name' => 'کلینیک مهر',
            'phone' => '02188776655',
            'slug' => 'hijacked',
            'category' => Business::CATEGORY_BEAUTY,
            'is_active' => false,
            'payment_required' => true,
            'payment_deadline_minutes' => 1,
            'owner_id' => $stranger->id,
        ])
        ->assertSessionHasNoErrors();

    $fresh = $business->fresh();

    expect($fresh->name)->toBe('کلینیک مهر')
        ->and($fresh->slug)->toBe($business->slug)
        ->and($fresh->category)->toBe(Business::CATEGORY_MEDICAL)
        ->and($fresh->is_active)->toBeTrue()
        ->and($fresh->payment_required)->toBeFalse()
        ->and($fresh->payment_deadline_minutes)->toBe(15)
        ->and($fresh->owner_id)->toBe($business->owner_id);
});

it('keeps staff members and customers out', function (string $role) {
    $business = $this->makeBusiness();
    $user = User::factory()->create();
    $user->assignRole($role);

    if ($role === User::ROLE_STAFF) {
        $this->addStaff($business, 'همکار', $user);
    }

    $this->actingAs($user)->get(route('business-profile.edit'))->assertNotFound();
    $this->actingAs($user)
        ->patch(route('business-profile.update'), ['name' => 'تغییر ناخواسته', 'phone' => '02188776655'])
        ->assertNotFound();

    expect($business->fresh()->name)->toBe('کلینیک تست');
})->with([User::ROLE_STAFF, User::ROLE_CUSTOMER]);

it('sends guests to the sign-in page', function () {
    $this->get(route('business-profile.edit'))->assertRedirect(route('login'));
    $this->patch(route('business-profile.update'), ['name' => 'x', 'phone' => '02188776655'])->assertRedirect(route('login'));
});

it('lets a super admin edit any business', function () {
    $business = $this->makeBusiness();
    $admin = User::factory()->create();
    $admin->assignRole(User::ROLE_SUPER_ADMIN);

    $this->actingAs($admin)
        ->get(route('business-profile.edit', ['business_id' => $business->id]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('business.id', $business->id));

    $this->actingAs($admin)
        ->patch(route('business-profile.update'), ['business_id' => $business->id, 'name' => 'ویرایش مدیر سامانه', 'phone' => '02188776655'])
        ->assertSessionHasNoErrors();

    expect($business->fresh()->name)->toBe('ویرایش مدیر سامانه');
});

it('shows the new details in the directory and the sitemap at once', function () {
    $business = $this->makeBusiness();

    $this->get(route('home'))->assertOk();
    $this->get(route('sitemap'))->assertOk();

    expect(Cache::has(Business::DIRECTORY_CACHE_KEY))->toBeTrue()
        ->and(Cache::has(Business::SITEMAP_CACHE_KEY))->toBeTrue();

    $this->actingAs($business->owner)
        ->patch(route('business-profile.update'), ['name' => 'کلینیک تازه', 'phone' => '02188776655'])
        ->assertSessionHasNoErrors();

    expect(Cache::has(Business::DIRECTORY_CACHE_KEY))->toBeFalse()
        ->and(Cache::has(Business::SITEMAP_CACHE_KEY))->toBeFalse();

    $this->get(route('home'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('businesses.0.name', 'کلینیک تازه'));
});

it('publishes a gallery logo, cover and brand color without exposing staff shifts', function () {
    $business = $this->makeBusiness();
    $logo = $business->photos()->create(['path' => 'gallery/logo.png', 'is_cover' => true]);
    $cover = $business->photos()->create(['path' => 'gallery/cover.jpg']);
    $business->workingHours()->create([
        'staff_id' => $this->addStaff($business)->id,
        'weekday' => 0,
        'starts_at' => '10:30',
        'ends_at' => '11:30',
    ]);

    $this->actingAs($business->owner)
        ->patch(route('business-profile.update'), [
            'name' => $business->name,
            'phone' => $business->phone,
            'brand_color' => 'indigo',
            'logo_id' => $logo->id,
            'cover_id' => $cover->id,
        ])->assertSessionHasNoErrors();

    $this->get(route('businesses.show', $business))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('business.brand_color', 'indigo')
            ->where('business.photos.0.id', $cover->id)
            ->where('business.photos.0.is_cover', true)
            ->where('business.photos.1.is_logo', true)
            ->where('business.photos.1.is_cover', false)
            ->has('business.hours', 6)
            ->where('business.hours.0.start', '09:00')
            ->where('business.hours.0.end', '13:00'));

    $this->patch(route('business-profile.update'), [
        'name' => $business->name,
        'phone' => $business->phone,
        'logo_id' => null,
    ])->assertSessionHasNoErrors();
    expect($logo->refresh()->is_logo)->toBeFalse()
        ->and($cover->refresh()->is_cover)->toBeTrue();
});

it('rolls back profile edits when the photo belongs to another business', function (string $field) {
    $mine = $this->makeBusiness();
    $other = $this->makeBusiness();
    $ownPhoto = $mine->photos()->create(['path' => 'gallery/mine.png', 'is_cover' => true]);
    $foreign = $other->photos()->create(['path' => 'gallery/other.png', 'is_cover' => true]);

    $this->actingAs($mine->owner)
        ->get(route('business-profile.edit', ['business_id' => $other->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('business.photos', 1)
            ->where('business.photos.0.id', $ownPhoto->id));

    $this->patch(route('business-profile.update'), [
        'business_id' => $other->id,
        'name' => 'Not saved',
        'phone' => $mine->phone,
        'brand_color' => 'forest',
        'logo_id' => $field === 'logo_id' ? $foreign->id : $ownPhoto->id,
        'cover_id' => $field === 'cover_id' ? $foreign->id : $ownPhoto->id,
    ])->assertSessionHasErrors($field);

    expect($mine->fresh()->name)->toBe($mine->name)
        ->and($mine->fresh()->brand_color)->toBe('teal')
        ->and($other->fresh()->brand_color)->toBe('teal')
        ->and($ownPhoto->refresh()->is_logo)->toBeFalse()
        ->and($ownPhoto->is_cover)->toBeTrue()
        ->and($foreign->refresh()->is_logo)->toBeFalse();
})->with(['logo_id', 'cover_id']);

it('rejects arbitrary styles in the branding palette', function () {
    $business = $this->makeBusiness();
    $this->actingAs($business->owner)
        ->patch(route('business-profile.update'), [
            'name' => $business->name,
            'phone' => $business->phone,
            'brand_color' => 'transparent',
        ])->assertSessionHasErrors('brand_color');
});
