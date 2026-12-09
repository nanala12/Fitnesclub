<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsClubData;
use Illuminate\Database\Seeder;

class ClubWebsiteSeeder extends Seeder
{
    use SeedsClubData;

    public function run(): void
    {
        $this->seedClubBundle('website');
        $this->call([ClubNewsSeeder::class, ClubRegulationSeeder::class]);
    }
}
