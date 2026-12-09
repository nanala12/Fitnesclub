<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class ClubContentSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([ClubWebsiteSeeder::class, ClubPriceListSeeder::class, ClubGallerySeeder::class]);
    }
}
