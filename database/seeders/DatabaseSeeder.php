<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AdminUserSeeder::class,
            AppUserSeeder::class,
            DealRetailerSeeder::class,
            DefaultEmailTemplateSeeder::class,
        ]);
    }
}
