<?php

namespace Database\Factories;

use App\Models\Anime;
use App\Models\AnimeList;
use App\Models\AnimeListStatus;
use App\Models\FranchiseList;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnimeList>
 */
class AnimeListFactory extends Factory
{
    public function definition(): array
    {
        return [
            'franchise_list_id' => FranchiseList::factory(),
            'anime_id' => 0,
            'progress' => null,
            'score' => null,
            'status_id' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (AnimeList $list) {
            $franchiseList = FranchiseList::query()->find($list->franchise_list_id)
                ?? FranchiseList::factory()->create();

            $list->franchise_list_id = $franchiseList->id;

            // Só o id é usado; sem a descrição, a fábrica serve também a testes de migrations antigas.
            $anime = Anime::query()->without('approvedDescriptions')->where('franchise_id', $franchiseList->franchise_id)->first();
            if (! $anime) {
                $anime = Anime::factory()->create([
                    'franchise_id' => $franchiseList->franchise_id,
                ]);
            }

            $list->anime_id = $anime->id;
        });
    }

    public function withStatus(string $status = 'Watching'): static
    {
        return $this->state(fn () => [
            'status_id' => AnimeListStatus::query()->where('status', $status)->value('id')
                ?? AnimeListStatus::factory(),
        ]);
    }
}
