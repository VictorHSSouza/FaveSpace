<?php

namespace Database\Seeders;

use App\Models\AnimeVideoSource;
use App\Models\AnimeVideoType;
use Illuminate\Database\Seeder;

class AnimeVideoLookupsSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['name' => 'edit', 'description' => 'Fan edits'],
            ['name' => 'fan_animation', 'description' => 'Fan animations'],
            ['name' => 'quiz', 'description' => 'Quizzes'],
        ];

        foreach ($types as $type) {
            AnimeVideoType::firstOrCreate(
                ['name' => $type['name']],
                ['description' => $type['description']]
            );
        }

        $sources = [
            ['name' => 'youtube', 'description' => 'YouTube'],
            ['name' => 'tiktok', 'description' => 'TikTok'],
            ['name' => 'other', 'description' => 'Other sources'],
        ];

        foreach ($sources as $source) {
            AnimeVideoSource::firstOrCreate(
                ['name' => $source['name']],
                ['description' => $source['description']]
            );
        }
    }
}
