<?php

namespace Database\Seeders;

use App\Models\AppUser;
use Illuminate\Database\Seeder;

class AppUserSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        if (! AppUser::query()->exists()) {
            AppUser::query()->insert([
                [
                    'name' => 'Alex Builder',
                    'user_id' => 'bs_1001',
                    'onesignal_id' => 'demo-onesignal-1001',
                    'revenuecat_id' => 'rc_1001',
                    'collection' => json_encode(['75192', '10294']),
                    'wishlist' => json_encode(['10316']),
                    'favourite_theme' => 'Star Wars',
                    'is_subscriber' => true,
                    'first_seen' => $now->copy()->subMonths(8),
                    'last_seen' => $now->copy()->subHours(3),
                    'platform' => 'ios',
                    'tags' => json_encode(['bs_email' => 'alex@example.com', 'plan' => 'premium', 'locale' => 'en']),
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'name' => 'Sam Collector',
                    'user_id' => 'bs_1002',
                    'onesignal_id' => 'demo-onesignal-1002',
                    'revenuecat_id' => 'rc_1002',
                    'collection' => json_encode(['21028']),
                    'wishlist' => json_encode(['75313', '42141']),
                    'favourite_theme' => 'Technic',
                    'is_subscriber' => false,
                    'first_seen' => $now->copy()->subMonths(2),
                    'last_seen' => $now->copy()->subDay(),
                    'platform' => 'android',
                    'tags' => json_encode(['bs_email' => 'sam@example.com', 'plan' => 'free', 'locale' => 'en']),
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'name' => 'Jordan Sets',
                    'user_id' => 'bs_1003',
                    'onesignal_id' => 'demo-onesignal-1003',
                    'revenuecat_id' => 'rc_1003',
                    'collection' => json_encode([]),
                    'wishlist' => json_encode(['21345']),
                    'favourite_theme' => 'Icons',
                    'is_subscriber' => true,
                    'first_seen' => $now->copy()->subYear(),
                    'last_seen' => $now->copy()->subMinutes(40),
                    'platform' => 'ios',
                    'tags' => json_encode(['bs_email' => 'jordan@example.com', 'plan' => 'premium', 'locale' => 'de']),
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }

        AppUser::query()->updateOrCreate(
            ['user_id' => 'bs_timdoel85'],
            [
                'name' => 'Tim Doel',
                'onesignal_id' => 'demo-onesignal-timdoel85',
                'revenuecat_id' => 'rc_timdoel85',
                'collection' => ['75192', '10294', '21028'],
                'wishlist' => ['10316'],
                'favourite_theme' => 'Star Wars',
                'is_subscriber' => true,
                'first_seen' => $now->copy()->subMonths(6),
                'last_seen' => $now->copy()->subMinutes(15),
                'platform' => 'ios',
                'tags' => [
                    'bs_email' => 'timdoel85@googlemail.com',
                    'plan' => 'premium',
                    'locale' => 'en',
                ],
            ]
        );
    }
}
