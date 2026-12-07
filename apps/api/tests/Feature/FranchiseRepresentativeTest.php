<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Services\FranchiseService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FranchiseRepresentativeTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_a_series_wins_over_an_earlier_special_and_a_prequel_movie(): void
    {
        $special = $this->anime('Clover: Festa Special', 'SPECIAL', '2016-12-18');
        $series = $this->anime('Clover', 'TV', '2017-10-03', 'Clover TV');
        $second = $this->anime('Clover 2nd Season', 'TV', '2026-10-01');
        $this->relate($special, $series, 'SIDE_STORY');
        $this->relate($second, $series, 'PREQUEL');

        $zero = $this->anime('Kaisen 0', 'MOVIE', '2021-12-24');
        $kaisen = $this->anime('Kaisen', 'TV', '2020-10-03');
        $this->relate($kaisen, $zero, 'PREQUEL');
        $this->relate($zero, $kaisen, 'SEQUEL');

        $commercial = $this->anime('Meshi CM', 'ONA', '2023-12-01');
        $meshi = $this->anime('Meshi', 'TV', '2024-01-04');
        $this->relate($commercial, $meshi, 'SIDE_STORY');

        $this->rebuild();

        $this->assertRepresentative($series, $special);
        $this->assertSame(['Clover', 'Clover TV'], [$series->fresh()->franchise->title, $series->fresh()->franchise->title_english]);
        $this->assertRepresentative($kaisen, $zero);
        $this->assertRepresentative($meshi, $commercial);
    }

    public function test_web_series_count_as_series_and_weaker_groups_use_the_earliest(): void
    {
        $movie = $this->anime('Mirai Movie', 'MOVIE', '2015-01-01');
        $ona = $this->anime('Mirai Web', 'ONA', '2018-01-01');
        $this->relate($ona, $movie, 'SEQUEL');

        $laterMovie = $this->anime('Hoshi 2', 'MOVIE', '2012-01-01');
        $firstMovie = $this->anime('Hoshi', 'MOVIE', '2010-01-01');
        $ova = $this->anime('Hoshi OVA', 'OVA', '2005-01-01');
        $this->relate($laterMovie, $firstMovie, 'PREQUEL');
        $this->relate($ova, $firstMovie, 'SIDE_STORY');

        $untyped = $this->anime('Kumo CM', null, '2001-01-01');
        $clip = $this->anime('Kumo Clip', 'MUSIC', '2003-01-01');
        $this->relate($clip, $untyped, 'SIDE_STORY');

        $this->rebuild();

        $this->assertRepresentative($ona, $movie);
        $this->assertRepresentative($firstMovie, $laterMovie, $ova);
        $this->assertRepresentative($untyped, $clip);
    }

    public function test_a_prequel_inside_the_group_wins_even_with_a_later_date_and_a_rerun_changes_nothing(): void
    {
        $first = $this->anime('Ryuu', 'TV', '2019-04-01');
        $second = $this->anime('Ryuu II', 'TV', '2018-01-01');
        $this->relate($second, $first, 'PREQUEL');

        $this->rebuild();
        $this->assertRepresentative($first, $second);

        $messages = [];
        app(FranchiseService::class)->rebuild(null, function (string $message) use (&$messages): void {
            $messages[] = $message;
        });
        $this->assertContains('Representative changed in 0 franchise(s).', $messages);
        $this->assertRepresentative($first, $second);
    }

    private function anime(string $title, ?string $type, string $startDate, ?string $english = null): Anime
    {
        return Anime::factory()->create(['title' => $title, 'title_english' => $english, 'type' => $type, 'start_date' => $startDate, 'franchise_id' => null]);
    }

    private function relate(Anime $from, Anime $to, string $type): void
    {
        DB::table('anime_relations')->insert(['anime_id' => $from->id, 'related_anime_id' => $to->id, 'relation_type' => $type]);
    }

    private function rebuild(): void
    {
        $this->artisan('anime:rebuild-franchises')->assertSuccessful();
    }

    private function assertRepresentative(Anime $expected, Anime ...$others): void
    {
        $franchise = $expected->fresh()->franchise;
        $this->assertSame($expected->id, $franchise->representative_anime_id);
        foreach ($others as $other) {
            $this->assertSame($franchise->id, $other->fresh()->franchise_id);
        }
    }
}
