<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\PushDelivery;
use App\Models\PushDevice;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class PushDeviceRegistry
{
    /**
     * @param  array{token: string, platform: string, app_version: ?string, locale: ?string, permission_status: string, revenuecat_id: string}  $attributes
     */
    public function register(string $firebaseUid, array $attributes): PushDevice
    {
        $device = PushDevice::query()->where('token', $attributes['token'])->first() ?? new PushDevice;

        if ($device->exists && filled($device->firebase_uid) && $device->firebase_uid !== $firebaseUid) {
            throw (new ModelNotFoundException)->setModel(PushDevice::class);
        }

        $device->fill([
            'revenuecat_id' => $attributes['revenuecat_id'],
            'firebase_uid' => $firebaseUid,
            'platform' => $attributes['platform'],
            'token' => $attributes['token'],
            'app_version' => $attributes['app_version'],
            'locale' => $attributes['locale'],
            'permission_status' => $attributes['permission_status'],
            'app_user_id' => $this->appUserId($firebaseUid, $attributes['revenuecat_id']),
            'last_seen_at' => now(),
            'disabled_at' => null,
            'disabled_reason' => null,
        ]);
        $device->save();

        return $device;
    }

    public function unregister(string $firebaseUid, string $revenueCatId, string $token): PushDevice
    {
        $device = $this->ownedDevice($firebaseUid, $revenueCatId, $token);
        $device->forceFill([
            'disabled_at' => now(),
            'disabled_reason' => 'signed_out',
        ])->save();

        return $device;
    }

    public function recordEvent(string $firebaseUid, string $revenueCatId, int $deliveryId, string $event): PushDelivery
    {
        $delivery = PushDelivery::query()->with('device')->find($deliveryId);
        $device = $delivery?->device;

        if (! $delivery || ! $device || ! $this->owns($device, $firebaseUid, $revenueCatId)) {
            throw (new ModelNotFoundException)->setModel(PushDelivery::class);
        }

        if ($event === 'received' && $delivery->received_at === null) {
            $delivery->received_at = now();
        }

        if ($event === 'opened' && $delivery->clicked_at === null) {
            $delivery->clicked_at = now();
        }

        $delivery->save();

        return $delivery;
    }

    private function ownedDevice(string $firebaseUid, string $revenueCatId, string $token): PushDevice
    {
        $device = PushDevice::query()->where('token', $token)->first();
        if (! $device || ! $this->owns($device, $firebaseUid, $revenueCatId)) {
            throw (new ModelNotFoundException)->setModel(PushDevice::class);
        }

        return $device;
    }

    private function owns(PushDevice $device, string $firebaseUid, string $revenueCatId): bool
    {
        return $device->firebase_uid === $firebaseUid
            && $device->revenuecat_id === $revenueCatId;
    }

    private function appUserId(string $firebaseUid, string $revenueCatId): ?int
    {
        $byFirebase = AppUser::query()->where('user_id', $firebaseUid)->first();
        if ($byFirebase) {
            return $byFirebase->id;
        }

        $byRevenueCat = AppUser::query()
            ->where('revenuecat_id', $revenueCatId)
            ->orderByDesc('id')
            ->first();

        return $byRevenueCat?->id;
    }
}
