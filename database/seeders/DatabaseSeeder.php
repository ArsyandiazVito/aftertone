<?php

namespace Database\Seeders;

use App\Models\MediaAsset;
use Illuminate\Database\Seeder;

/**
 * AFTERTONE ships without fake data. The seeder only registers the
 * background video slots; music comes from `php artisan aftertone:scan`.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (array_keys(config('aftertone.video_slots')) as $slot) {
            MediaAsset::firstOrCreate(['slot' => $slot], ['enabled' => true]);
        }
    }
}
