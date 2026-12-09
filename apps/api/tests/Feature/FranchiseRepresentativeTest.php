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

    public function test_the_first_series_released_wins_over_a_later_prequel_and_a_rerun_changes_nothing(): void
    {
        $series = $this->anime('Ryuu', 'TV', '2018-01-01');
        $origin = $this->anime('Ryuu: The Origin', 'TV', '2019-04-01');
        $this->relate($series, $origin, 'PREQUEL');
        $this->relate($origin, $series, 'SEQUEL');

        $this->rebuild();
        $this->assertRepresentative($series, $origin);

        $messages = [];
        app(FranchiseService::class)->rebuild(null, function (string $message) use (&$messages): void {
            $messages[] = $message;
        });
        $this->assertContains('Representative changed in 0 franchise(s).', $messages);
        $this->assertRepresentative($series, $origin);
    }

    public function test_a_summary_movie_and_a_one_episode_web_short_do_not_become_the_main_anime(): void
    {
        $ova = Anime::factory()->create(['title' => 'Sora Plus', 'type' => 'OVA', 'episodes' => 4, 'start_date' => '1994-08-01', 'franchise_id' => null]);
        $movie = Anime::factory()->create(['title' => 'Sora Plus Movie Edition', 'type' => 'MOVIE', 'episodes' => 1, 'start_date' => '1995-10-01', 'franchise_id' => null]);
        $this->relate($ova, $movie, 'SUMMARY');
        $this->relate($movie, $ova, 'PARENT');

        $zero = $this->anime('Sora Zero', 'OVA', '2002-12-21');
        $airShow = Anime::factory()->create(['title' => 'Sora Air Show', 'type' => 'ONA', 'episodes' => 1, 'start_date' => '2008-01-01', 'franchise_id' => null]);
        $this->relate($airShow, $zero, 'SIDE_STORY');

        $kindergarten = Anime::factory()->create(['title' => 'Hana', 'type' => 'TV', 'episodes' => 12, 'start_date' => '2010-01-10', 'franchise_id' => null]);
        $preview = Anime::factory()->create(['title' => 'Hana Special Preview', 'type' => 'SPECIAL', 'episodes' => 1, 'start_date' => '2009-10-16', 'franchise_id' => null]);
        $this->relate($preview, $kindergarten, 'SUMMARY');

        $this->rebuild();

        $this->assertRepresentative($ova, $movie);
        $this->assertRepresentative($zero, $airShow);
        $this->assertRepresentative($kindergarten, $preview);
    }

    public function test_a_short_series_derived_from_the_series_gives_way_to_it(): void
    {
        $mini = Anime::factory()->create(['title' => 'Reijou Mini', 'type' => 'ONA', 'episodes' => 13, 'start_date' => '2025-07-01', 'franchise_id' => null]);
        $web = Anime::factory()->create(['title' => 'Reijou', 'type' => 'ONA', 'episodes' => 12, 'start_date' => '2025-10-01', 'franchise_id' => null]);
        $this->relate($mini, $web, 'PARENT');
        $this->relate($web, $mini, 'SIDE_STORY');

        $chibi = Anime::factory()->create(['title' => 'Megami Chibi', 'type' => 'TV_SHORT', 'episodes' => 48, 'start_date' => '2004-01-01', 'franchise_id' => null]);
        $megami = Anime::factory()->create(['title' => 'Megami', 'type' => 'TV', 'episodes' => 24, 'start_date' => '2005-01-06', 'franchise_id' => null]);
        $this->relate($megami, $chibi, 'SPIN_OFF');

        // Uma série de TV derivada continua podendo ser a principal: só os formatos curtos cedem.
        $eclipse = Anime::factory()->create(['title' => 'Luv Eclipse', 'type' => 'TV', 'episodes' => 24, 'start_date' => '2012-07-02', 'franchise_id' => null]);
        $luv = Anime::factory()->create(['title' => 'Luv', 'type' => 'TV', 'episodes' => 12, 'start_date' => '2021-10-07', 'franchise_id' => null]);
        $this->relate($eclipse, $luv, 'PARENT');

        // Com temporadas próprias a derivada é a série de verdade: a obra de origem é o extra.
        $quest = Anime::factory()->create(['title' => 'Quest', 'type' => 'ONA', 'episodes' => 12, 'start_date' => '2013-08-22', 'franchise_id' => null]);
        $questTwo = Anime::factory()->create(['title' => 'Quest 2', 'type' => 'ONA', 'episodes' => 12, 'start_date' => '2014-10-01', 'franchise_id' => null]);
        $saga = Anime::factory()->create(['title' => 'Quest Land', 'type' => 'ONA', 'episodes' => 3, 'start_date' => '2015-10-23', 'franchise_id' => null]);
        $this->relate($quest, $saga, 'PARENT');
        $this->relate($quest, $questTwo, 'SEQUEL');

        $this->rebuild();

        $this->assertRepresentative($web, $mini);
        $this->assertRepresentative($megami, $chibi);
        $this->assertRepresentative($eclipse, $luv);
        $this->assertRepresentative($quest, $questTwo, $saga);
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
