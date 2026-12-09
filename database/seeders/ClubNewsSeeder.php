<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsClubData;
use Illuminate\Database\Seeder;

class ClubNewsSeeder extends Seeder
{
    use SeedsClubData;

    public function run(): void
    {
        $this->seedClubBundle('news');
    }
}
