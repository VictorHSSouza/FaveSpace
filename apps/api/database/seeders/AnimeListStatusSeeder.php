<?php

namespace Database\Seeders;

use App\Models\AnimeListStatus;
use Illuminate\Database\Seeder;

class AnimeListStatusSeeder extends Seeder
{
    public function run(): void
    {
        $statuses = [
            'Watching',
            'Completed',
            'Plan to Watch',
            'Dropped',
            'On Hold',
        ];

        foreach ($statuses as $status) {
            AnimeListStatus::firstOrCreate(['status' => $status]);
        }
    }
}
