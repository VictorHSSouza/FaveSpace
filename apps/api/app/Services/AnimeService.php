<?php

namespace App\Services;

use App\Contracts\AnimeProvider;
use App\DTOs\AnimeData;
use App\Models\Anime;
use App\Models\AnimeImage;
use App\Models\Character;
use App\Models\Franchise;
use App\Models\Genre;
use App\Models\Staff;
use App\Models\StaffImage;
use App\Models\Studio;
use App\Models\Tag;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AnimeService
{
    public function __construct(
        private AnimeProvider $provider,
        private DescriptionService $descriptions,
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
            limit: $limit,
            year: $year,
            status: $status,
        );

        if (empty($animes)) {
            return -1;
        }

        $importados = 0;

        foreach ($animes as $anime) {
            $this->upsertAnime($anime);
            $importados++;
        }

        return $importados;
    }

    public function upsertAnime(AnimeData $anime): Anime
    {
        return DB::transaction(function () use ($anime): Anime {
            $payload = $anime->toArray();
            unset(
                $payload['genres'],
                $payload['images'],
                $payload['studios'],
                $payload['tags'],
                $payload['staff'],
                $payload['synopsis'],
                $payload['synopsis_pt_br'],
            );

            $animeModel = Anime::query()->updateOrCreate(
                ['source' => $anime->source, 'external_id' => $anime->externalId],
                $payload,
            );

            $this->descriptions->syncProviderText($animeModel, $anime->synopsis, $anime->source);
            $this->descriptions->syncProviderTranslation($animeModel, $anime->synopsisPtBr, $anime->source);
            $this->syncCatalogRelations($animeModel, $anime);
            Character::refreshAdultOnly($animeModel->characters()->pluck('characters.id'));
            Franchise::refreshListed([$animeModel->franchise_id]);

            FilterOptions::forget();

            return $animeModel->refresh();
        });
    }

    /**
     * Troca do catálogo: o mesmo anime (mesmo ID interno, as bibliotecas continuam ligadas) passa a
     * ter os dados de outra fonte. Capas, gêneros, estúdios, tags, equipe e o texto da fonte antiga
     * saem; os da nova entram. Sem `mal_id` na fonte nova, fica o que já se sabia.
     */
    public function rewriteAnime(Anime $animeModel, AnimeData $anime): Anime
    {
        $payload = array_diff_key($anime->toArray(), array_flip(['genres', 'images', 'studios', 'tags', 'staff', 'synopsis', 'synopsis_pt_br']));
        $payload['mal_id'] ??= $animeModel->mal_id;
        $animeModel->forceFill($payload)->save();

        $animeModel->images()->delete();
        $animeModel->genres()->detach();
        $animeModel->studios()->detach();
        $animeModel->tags()->detach();
        $animeModel->staff()->detach();
        $animeModel->descriptions()->where('origin', 'provider')->delete();
        $this->descriptions->syncProviderText($animeModel, $anime->synopsis, $anime->source);
        $this->descriptions->syncProviderTranslation($animeModel, $anime->synopsisPtBr, $anime->source);
        $this->syncCatalogRelations($animeModel, $anime);

        return $animeModel;
    }

    /**
     * @return array{linked: int, created: int}
     */
    public function importAnimeRelations(int $externalId): array
    {
        $source = config('services.anime.provider');

        $origin = Anime::where('source', $source)
            ->where('external_id', $externalId)
            ->first();

        if (! $origin) {
            return [
                'linked' => -1,
                'created' => 0,
            ];
        }

        $relations = $this->provider->getAnimeRelations($externalId);
        $linked = 0;
        $created = 0;
        $fetched = 0;

        foreach ($relations as $relation) {
            $relatedExternalId = (int) $relation['external_id'];
            $relationType = (string) $relation['relation_type'];

            $related = Anime::where('source', $source)
                ->where('external_id', $relatedExternalId)
                ->first();

            if (! $related) {
                if ($fetched > 0) {
                    usleep(750_000);
                }

                $animeData = $this->provider->getAnimeById($relatedExternalId);
                $fetched++;

                if (! $animeData) {
                    continue;
                }

                $related = $this->upsertAnime($animeData);
                $created++;
            }

            $alreadyLinked = $origin->relatedAnimes()
                ->where('animes.id', $related->id)
                ->wherePivot('relation_type', $relationType)
                ->exists();

            if ($alreadyLinked) {
                continue;
            }

            $origin->relatedAnimes()->attach($related->id, [
                'relation_type' => $relationType,
            ]);
            $linked++;
        }

        return [
            'linked' => $linked,
            'created' => $created,
        ];
    }

    private function syncCatalogRelations(Anime $animeModel, AnimeData $anime): void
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
