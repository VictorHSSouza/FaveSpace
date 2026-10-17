<?php

namespace App\Services;

use App\Contracts\AnimeProvider;
use App\DTOs\AnimeData;
use App\Models\Anime;
use App\Models\AnimeImage;
use App\Models\Genre;
use App\Models\Staff;
use App\Models\StaffImage;
use App\Models\Studio;
use App\Models\Tag;
use Illuminate\Support\Str;

class AnimeService
{
    public function __construct(
        private AnimeProvider $provider
    ) {}

    public function search(string $query): ?AnimeData
    {
        return $this->provider->search($query);
    }

    public function importPageAnime(
        int $page,
        int $limit = 10,
        ?int $year = null,
        ?string $status = null,
    ): int {
        $animes = $this->provider->getAnimePage(
            page: $page,
            limit: config('services.anime.limit', $limit),
            year: $year,
            status: $status,
        );

        if (empty($animes)) {
            return -1;
        }

        $importados = 0;

        foreach ($animes as $anime) {
            $animeModel = Anime::where('source', $anime->source)
                ->where('external_id', $anime->externalId)
                ->first();

            $payload = $anime->toArray();
            unset(
                $payload['genres'],
                $payload['images'],
                $payload['studios'],
                $payload['tags'],
                $payload['staff'],
            );

            if ($animeModel) {
                $animeModel->update($payload);
            } else {
                $animeModel = Anime::create($payload);
            }

            $this->syncRelations($animeModel, $anime);
            $importados++;
        }

        return $importados;
    }

    private function syncRelations(Anime $animeModel, AnimeData $anime): void
    {
        if ($anime->genres) {
            $this->importAnimeGenres($animeModel, $anime->genres, $anime->source);
        }

        if ($anime->images) {
            $this->syncImages($animeModel, $anime->images);
        }

        if ($anime->studios) {
            $this->syncStudios($animeModel, $anime->studios, $anime->source);
        }

        if ($anime->tags) {
            $this->syncTags($animeModel, $anime->tags, $anime->source);
        }

        if ($anime->staff) {
            $this->syncStaff($animeModel, $anime->staff, $anime->source);
        }
    }

    public function importAnimeGenres(Anime $anime, array $genres, string $source): void
    {
        foreach ($genres as $genre) {
            $externalId = (int) ($genre['id'] ?? crc32($source.'|'.$genre['name']));
            $malId = isset($genre['mal_id']) ? (int) $genre['mal_id'] : null;

            $genreModel = Genre::firstOrCreate(
                [
                    'source' => $source,
                    'external_id' => $externalId,
                ],
                [
                    'mal_id' => $malId,
                    'name' => $genre['name'],
                    'slug' => Str::slug($genre['name']),
                ]
            );

            $anime->genres()->syncWithoutDetaching([$genreModel->id]);
        }
    }

    private function syncImages(Anime $anime, array $images): void
    {
        foreach ($images as $image) {
            AnimeImage::query()->firstOrCreate(
                [
                    'anime_id' => $anime->id,
                    'type' => $image['type'],
                    'image_url' => $image['url'],
                ]
            );
        }
    }

    private function syncStudios(Anime $anime, array $studios, string $source): void
    {
        $sync = [];

        foreach ($studios as $studio) {
            $studioModel = Studio::query()->updateOrCreate(
                [
                    'source' => $source,
                    'external_id' => (int) $studio['id'],
                ],
                [
                    'name' => $studio['name'],
                    'is_animation_studio' => (bool) ($studio['is_animation_studio'] ?? false),
                    'url' => $studio['url'] ?? null,
                ]
            );

            $sync[$studioModel->id] = [
                'is_main' => (bool) ($studio['is_main'] ?? false),
            ];
        }

        if ($sync !== []) {
            $anime->studios()->syncWithoutDetaching($sync);
        }
    }

    private function syncTags(Anime $anime, array $tags, string $source): void
    {
        $sync = [];

        foreach ($tags as $tag) {
            $tagModel = Tag::query()->updateOrCreate(
                [
                    'source' => $source,
                    'external_id' => (int) $tag['id'],
                ],
                [
                    'name' => $tag['name'],
                    'description' => $tag['description'] ?? null,
                    'category' => $tag['category'] ?? null,
                    'is_general_spoiler' => (bool) ($tag['is_general_spoiler'] ?? false),
                    'is_adult' => (bool) ($tag['is_adult'] ?? false),
                ]
            );

            $sync[$tagModel->id] = [
                'rank' => $tag['rank'] ?? null,
                'is_media_spoiler' => (bool) ($tag['is_media_spoiler'] ?? false),
            ];
        }

        if ($sync !== []) {
            $anime->tags()->syncWithoutDetaching($sync);
        }
    }

    private function syncStaff(Anime $anime, array $staffList, string $source): void
    {
        foreach ($staffList as $staff) {
            $staffModel = Staff::query()->updateOrCreate(
                [
                    'source' => $source,
                    'external_id' => (int) $staff['id'],
                ],
                [
                    'mal_id' => $staff['mal_id'] ?? null,
                    'name' => $staff['name'],
                    'url' => $staff['url'] ?? null,
                ]
            );

            if (! empty($staff['image'])) {
                StaffImage::query()->firstOrCreate(
                    [
                        'staff_id' => $staffModel->id,
                        'image_url' => $staff['image'],
                    ]
                );
            }

            $role = $staff['role'] ?? null;
            $alreadyLinked = $anime->staff()
                ->where('staffs.id', $staffModel->id)
                ->wherePivot('role', $role)
                ->exists();

            if (! $alreadyLinked) {
                $anime->staff()->attach($staffModel->id, ['role' => $role]);
            }
        }
    }
}
