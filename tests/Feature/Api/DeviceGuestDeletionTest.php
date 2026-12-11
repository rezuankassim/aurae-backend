<?php

use App\Models\Device;
use App\Models\Machine;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->device = Device::create([
        'uuid' => 'guest-removal-tablet',
        'name' => 'Guest Removal Tablet',
        'status' => 1,
    ]);

    $this->withHeader('X-Device-Udid', 'GUEST-REMOVAL-TABLET');
});

test('removing a tablet guest preserves the registered customer account and its other tokens', function (bool $registerAfterGuestCreation) {
    $user = User::factory()->create([
        'is_guest' => $registerAfterGuestCreation,
        'phone' => '+60123456789',
    ]);
    $customer = $user->getOrCreateCustomer();
    $this->postJson(route('api.device.guests.store'), [
        'device_uuid' => $this->device->uuid,
        'name' => $user->name,
        'phone' => $user->phone,
    ])->assertCreated();

    $guest = $this->device->guests()->whereBelongsTo($user)->sole();
    $guestToken = $user->createToken("guest-{$guest->id}-device-{$this->device->uuid}")->accessToken;

    if ($registerAfterGuestCreation) {
        Mail::fake();

        $this->postJson(route('api.register'), [
            'name' => $user->name,
            'username' => 'registered-customer',
            'email' => $user->email,
            'phone' => $user->phone,
            'password' => 'registered-password',
            'password_confirmation' => 'registered-password',
        ])->assertSuccessful();

        expect($user->refresh()->isGuest())->toBeFalse();
    }

    $accountToken = $user->createToken('customer-mobile-app')->accessToken;

    $this->deleteJson(route('api.device.guests.destroy', $guest->id), [
        'device_uuid' => $this->device->uuid,
    ])->assertSuccessful();

    $this->assertModelMissing($guest);
    $this->assertNotSoftDeleted($user);
    $this->assertModelExists($accountToken);
    $this->assertModelMissing($guestToken);
    expect($user->customers()->whereKey($customer->id)->exists())->toBeTrue()
        ->and($user->latestDeletionActivity())->toBeNull();
})->with([
    'already registered' => false,
    'registered after guest creation' => true,
]);

test('removing the last tablet profile deletes the temporary guest with device attribution', function (?string $ownerLink) {
    $user = User::factory()->create(['is_guest' => true]);
    $customer = $user->getOrCreateCustomer();
    $guestData = [
        'name' => $user->name,
        'phone' => '+60123456789',
        'customer_id' => $customer->id,
        'user_id' => $user->id,
    ];
    $firstGuest = $this->device->guests()->create($guestData);
    $owner = $ownerLink === null ? null : User::factory()->create();
    $otherDevice = Device::create([
        'uuid' => 'another-guest-removal-tablet',
        'name' => 'Another Guest Removal Tablet',
        'status' => 1,
        'user_id' => $ownerLink === 'tablet' ? $owner->id : null,
    ]);
    if ($ownerLink === 'machine') {
        Machine::create([
            'serial_number' => 'AUR20269803',
            'name' => 'Guest Tablet Machine',
            'status' => 1,
            'device_id' => $otherDevice->id,
            'user_id' => $owner->id,
        ]);
    }

    $lastGuest = $otherDevice->guests()->create($guestData);
    $firstToken = $user->createToken("guest-{$firstGuest->id}-device-{$this->device->uuid}")->accessToken;
    $lastToken = $user->createToken("guest-{$lastGuest->id}-device-{$otherDevice->uuid}")->accessToken;

    $this->deleteJson(route('api.device.guests.destroy', $firstGuest->id), [
        'device_uuid' => $this->device->uuid,
    ])->assertSuccessful();

    $this->assertModelMissing($firstGuest);
    $this->assertModelMissing($firstToken);
    $this->assertNotSoftDeleted($user);
    $this->assertModelExists($lastGuest);
    $this->assertModelExists($lastToken);

    $this->deleteJson(route('api.device.guests.destroy', $lastGuest->id), [
        'device_uuid' => $otherDevice->uuid,
    ])->assertSuccessful();

    $this->assertModelMissing($lastGuest);
    $this->assertModelMissing($lastToken);
    $this->assertSoftDeleted($user);
    expect($user->customers()->exists())->toBeFalse();

    $requestDevice = UserDevice::where('udid', 'GUEST-REMOVAL-TABLET')->sole();
    $tabletGuestRemoval = [
        'guest_id' => $lastGuest->id,
        'device_id' => $otherDevice->id,
        'device_name' => $otherDevice->name,
        'owner_user_id' => $owner?->id,
        'owner_name' => $owner?->name,
        'request_device_id' => $requestDevice->id,
    ];

    $activity = $user->latestDeletionActivity();
    expect($activity->causer_id)->toBeNull()
        ->and($activity->properties->get('deletion_type'))->toBe('system')
        ->and($activity->properties->get('tablet_guest_removal'))->toEqual($tabletGuestRemoval);

    $otherDevice->update(['name' => 'Renamed Tablet', 'user_id' => null]);

    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->get(route('admin.users.show', $user->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/users/show')
            ->where('user.deletion_audit.actor', null)
            ->where('user.deletion_audit.tablet_guest_removal', $tabletGuestRemoval)
        );
})->with([
    'owner linked to the tablet' => 'tablet',
    'owner linked through the machine' => 'machine',
    'tablet without a linked owner' => null,
]);
