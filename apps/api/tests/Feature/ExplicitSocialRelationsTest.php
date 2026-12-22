<?php

namespace Tests\Feature;

use App\Models\AnimeList;
use App\Models\Character;
use App\Models\FranchiseList;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ExplicitSocialRelationsTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['missing'])]
    #[TestWith(['multiple'])]
    #[TestWith(['orphan'])]
    #[TestWith(['kind'])]
    #[TestWith(['duplicate'])]
    #[TestWith(['comment_like'])]
    public function test_banco_rejeita_interacoes_invalidas(string $invalid): void
    {
        $list = FranchiseList::factory()->create();
        $review = $list->reviews()->create(['review' => 'Review']);
        $comment = $review->comments()->create(['user_id' => $list->user_id, 'body' => 'Comment']);
        $row = ['user_id' => $list->user_id, 'franchise_list_review_id' => $review->id, 'kind' => 'like'];
        match ($invalid) {
            'missing' => $row['franchise_list_review_id'] = null,
            'multiple' => $row['review_comment_id'] = $comment->id,
            'orphan' => $row['franchise_list_review_id'] = 999999,
            'kind' => $row['kind'] = 'unknown',
            'duplicate' => DB::table('review_interactions')->insert($row),
            'comment_like' => $row = ['user_id' => $list->user_id, 'review_comment_id' => $comment->id, 'kind' => 'like'],
        };
        $this->expectException(QueryException::class);
        DB::table('review_interactions')->insert($row);
    }

    #[TestWith(['none'])]
    #[TestWith(['two'])]
    #[TestWith(['orphan'])]
    public function test_banco_exige_exatamente_uma_review_no_comentario(string $invalid): void
    {
        $list = FranchiseList::factory()->create();
        $review = $list->reviews()->create(['review' => 'Review']);
        $animeList = AnimeList::factory()->create(['franchise_list_id' => $list->id]);
        $animeReview = $animeList->reviews()->create(['review' => 'Anime review']);
        $row = ['body' => 'Comment', 'user_id' => $list->user_id, 'franchise_list_review_id' => $review->id];
        match ($invalid) {
            'none' => $row['franchise_list_review_id'] = null,
            'two' => $row['anime_list_review_id'] = $animeReview->id,
            'orphan' => $row['franchise_list_review_id'] = 999999,
        };
        $this->expectException(QueryException::class);
        DB::table('review_comments')->insert($row);
    }

    public function test_exclusao_direta_em_cascata_preserva_auditoria_de_denuncias(): void
    {
        $list = FranchiseList::factory()->create();
        $review = $list->reviews()->create(['review' => 'Review']);
        $reporter = User::factory()->create();
        $root = $review->comments()->create(['user_id' => $list->user_id, 'body' => 'Root']);
        $reply = $review->comments()->create(['user_id' => $list->user_id, 'body' => 'Reply', 'parent_id' => $root->id]);
        $reply->interactions()->create(['user_id' => $reporter->id, 'kind' => 'favorite']);
        foreach ([$review, $reply] as $target) {
            $isComment = $target === $reply;
            DB::table('content_reports')->insert([
                $isComment ? 'review_comment_id' : 'franchise_list_review_id' => $target->id,
                'original_target_type' => $isComment ? 'review_comment' : 'franchise_review',
                'original_target_id' => $target->id, 'user_id' => $reporter->id, 'reason' => 'Keep audit', 'status' => 'open',
            ]);
        }
        DB::table('franchise_list_reviews')->where('id', $review->id)->delete();
        $this->assertDatabaseCount('review_comments', 0);
        $this->assertDatabaseCount('review_interactions', 0);
        $this->assertDatabaseCount('content_reports', 2);
        $this->assertDatabaseHas('content_reports', ['original_target_type' => 'review_comment', 'original_target_id' => $reply->id, 'review_comment_id' => null, 'reason' => 'Keep audit']);
        DB::table('users')->where('id', $reporter->id)->delete();
        $this->assertSame(0, DB::table('content_reports')->whereNotNull('user_id')->count());
    }

    #[TestWith(['none'])]
    #[TestWith(['multiple'])]
    #[TestWith(['duplicate'])]
    #[TestWith(['folder_on_anime'])]
    #[TestWith(['with_character'])]
    public function test_banco_rejeita_favoritos_de_catalogo_invalidos(string $invalid): void
    {
        $list = FranchiseList::factory()->create();
        $anime = $list->franchise->representative;
        $row = ['user_id' => $list->user_id, 'anime_id' => $anime->id];
        match ($invalid) {
            'none' => $row['anime_id'] = null,
            'multiple' => $row['franchise_id'] = $list->franchise_id,
            'with_character' => $row['character_id'] = Character::factory()->create()->id,
            'duplicate' => DB::table('catalog_favorites')->insert($row),
            'folder_on_anime' => $row['folder_id'] = $list->user->favoriteFolders()->create(['name' => 'Private'])->id,
        };
        $this->expectException(QueryException::class);
        DB::table('catalog_favorites')->insert($row);
    }

    public function test_apagar_comentario_raiz_remove_respostas_e_salvamentos(): void
    {
        $list = FranchiseList::factory()->create();
        $review = $list->reviews()->create(['review' => 'Review']);
        $root = $review->comments()->create(['user_id' => $list->user_id, 'body' => 'Root']);
        $reply = $review->comments()->create(['user_id' => $list->user_id, 'body' => 'Reply', 'parent_id' => $root->id]);
        $reply->interactions()->create(['user_id' => $list->user_id, 'kind' => 'favorite']);
        DB::table('review_comments')->where('id', $root->id)->delete();
        $this->assertDatabaseCount('review_comments', 0);
        $this->assertDatabaseCount('review_interactions', 0);
    }

    public function test_contrato_da_moderacao_preserva_identificacao_historica(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
        $list = FranchiseList::factory()->public()->create();
        $review = $list->reviews()->create(['review' => 'Review', 'is_public' => true]);
        $reporter = User::factory()->create();
        $reporter->assignRole('user');
        $this->actingAs($reporter, 'sanctum')->postJson("/api/v1/reviews/franchise/{$review->id}/reports", ['reason' => 'Audit'])->assertCreated();
        DB::table('franchise_list_reviews')->where('id', $review->id)->delete();
        DB::table('users')->where('id', $reporter->id)->delete();
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin, 'sanctum')->getJson('/api/v1/moderation/reports')->assertOk()
            ->assertJsonPath('data.0.target_type', 'franchise_review')
            ->assertJsonPath('data.0.target_id', $review->id)
            ->assertJsonPath('data.0.target', null)->assertJsonPath('data.0.user_id', null);
    }
}
