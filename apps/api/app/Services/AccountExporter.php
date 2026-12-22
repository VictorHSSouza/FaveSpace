<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Monta o .zip de "baixar meus dados": um JSON por assunto, a foto enviada e um LEIA-ME.
 * Entra o que a pessoa criou ou recebeu; ficam de fora senhas, tokens e aparelhos.
 */
class AccountExporter
{
    public const DIRECTORY = 'exports';

    /** Colunas que nunca saem, em qualquer tabela. */
    private const SECRET = ['password', 'remember_token', 'push_preferences', 'endpoint', 'endpoint_hash', 'p256dh', 'auth'];

    /**
     * Assunto => tabelas e coluna que liga à pessoa.
     *
     * @var array<string, array<string, string>>
     */
    private const OWN = [
        'biblioteca' => ['franchise_lists' => 'user_id'],
        'personagens' => ['character_lists' => 'user_id'],
        'tier-lists' => ['tier_settings' => 'user_id', 'tier_templates' => 'user_id', 'tier_shares' => 'user_id'],
        'favoritos' => ['favorite_folders' => 'user_id', 'catalog_favorites' => 'user_id'],
        'colecoes' => ['collections' => 'user_id', 'collection_follows' => 'user_id', 'collection_comments' => 'user_id'],
        'comunidade' => ['review_comments' => 'user_id', 'review_interactions' => 'user_id', 'character_quotes' => 'submitted_by', 'quote_likes' => 'user_id', 'content_reports' => 'user_id', 'user_reports' => 'user_id'],
        'desafios' => ['challenge_entries' => 'user_id'],
        'conquistas' => ['user_achievements' => 'user_id'],
        'preferencias' => ['hidden_review_franchises' => 'user_id', 'discover_dismissals' => 'user_id'],
    ];

    /**
     * Tabelas que pertencem a outra já exportada: tabela => [coluna, tabela de cima], na ordem em
     * que dependem umas das outras (as temporadas ficam dentro do anime na biblioteca).
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const CHILDREN = [
        'anime_lists' => ['franchise_list_id', 'franchise_lists'],
        'franchise_list_reviews' => ['franchise_list_id', 'franchise_lists'],
        'franchise_list_scores' => ['franchise_list_id', 'franchise_lists'],
        'anime_list_reviews' => ['anime_list_id', 'anime_lists'],
        'anime_list_scores' => ['anime_list_id', 'anime_lists'],
        'character_list_reviews' => ['character_list_id', 'character_lists'],
        'personal_tiers' => ['tier_setting_id', 'tier_settings'],
        'collection_items' => ['collection_id', 'collections'],
        'challenge_picks' => ['challenge_entry_id', 'challenge_entries'],
    ];

    /** Grava o arquivo e devolve o caminho no disco privado. */
    public function build(User $user): string
    {
        $path = self::DIRECTORY."/{$user->id}/".Str::random(40).'.zip';
        $disk = Storage::disk('local');
        $disk->makeDirectory(dirname($path));
        $zip = new ZipArchive;
        if ($zip->open($disk->path($path), ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the export file.');
        }

        $zip->addFromString('LEIA-ME.txt', $this->readme());
        $zip->addFromString('conta.json', $this->json($this->account($user)));
        $groups = $this->groups($user);
        foreach ($groups as $name => $tables) {
            $zip->addFromString("{$name}.json", $this->json($tables));
        }
        $zip->addFromString('pessoas.json', $this->json($this->people($user)));
        $zip->addFromString('mensagens.json', $this->json($this->messages($user)));
        $avatar = DB::table('users')->where('id', $user->id)->value('avatar');
        if (is_string($avatar) && str_starts_with($avatar, Avatars::DIRECTORY.'/') && $disk->exists($avatar)) {
            $zip->addFile($disk->path($avatar), 'foto-de-perfil.'.pathinfo($avatar, PATHINFO_EXTENSION));
        }
        $zip->close();

        return $path;
    }

    /** @return array<string, mixed> */
    private function account(User $user): array
    {
        $row = (array) DB::table('users')->where('id', $user->id)->first();
        $row['avatar'] = $user->avatar;

        return $this->clean($row);
    }

    /** @return array<string, array<string, list<array<string, mixed>>>> */
    private function groups(User $user): array
    {
        $ids = [];
        $groups = [];
        foreach (self::OWN as $group => $tables) {
            foreach ($tables as $table => $column) {
                $rows = $this->rows(DB::table($table)->where($column, $user->id));
                $ids[$table] = array_column($rows, 'id');
                $groups[$group][$table] = $rows;
            }
        }
        $groupOf = [];
        foreach (self::OWN as $group => $tables) {
            foreach (array_keys($tables) as $table) {
                $groupOf[$table] = $group;
            }
        }
        foreach (self::CHILDREN as $table => [$column, $parent]) {
            $rows = [];
            foreach (array_chunk($ids[$parent] ?? [], 500) as $chunk) {
                $rows = [...$rows, ...$this->rows(DB::table($table)->whereIn($column, $chunk))];
            }
            $ids[$table] = array_column($rows, 'id');
            $groupOf[$table] = $groupOf[$parent];
            $groups[$groupOf[$table]][$table] = $rows;
        }

        // Nomes ao lado dos números, para o arquivo fazer sentido sem o site.
        $this->label($groups['biblioteca']['franchise_lists'], 'franchise_id', 'franchises', 'title');
        $this->label($groups['biblioteca']['anime_lists'], 'anime_id', 'animes', 'title');
        $this->label($groups['personagens']['character_lists'], 'character_id', 'characters', 'name');
        $this->label($groups['favoritos']['catalog_favorites'], 'character_id', 'characters', 'name');

        return $groups;
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function people(User $user): array
    {
        $name = fn (string $column) => fn ($query) => $query->addSelect(['name' => DB::table('users')->whereColumn('users.id', $column)->select('name')]);

        return [
            'seguindo' => $this->rows(DB::table('follows')->select('following_id', 'created_at')->where('follower_id', $user->id)->tap($name('follows.following_id'))),
            'seguidores' => $this->rows(DB::table('follows')->select('follower_id', 'created_at')->where('following_id', $user->id)->tap($name('follows.follower_id'))),
            'pedidos_para_seguir' => $this->rows(DB::table('follow_requests')->where('requester_id', $user->id)->orWhere('target_id', $user->id)),
            'bloqueados' => $this->rows(DB::table('user_blocks')->select('blocked_id', 'created_at')->where('blocker_id', $user->id)->tap($name('user_blocks.blocked_id'))),
            'amigos_proximos' => $this->rows(DB::table('close_friend_memberships')->where('owner_id', $user->id)->orWhere('member_id', $user->id)),
        ];
    }

    /** Conversas com as mensagens enviadas e recebidas (o texto e quem enviou). */
    private function messages(User $user): array
    {
        $conversations = DB::table('conversations')->where('user_low_id', $user->id)->orWhere('user_high_id', $user->id)->orderBy('id')->get();
        $names = DB::table('users')->whereIn('id', $conversations->flatMap(fn ($row) => [$row->user_low_id, $row->user_high_id])->filter()->unique())->pluck('name', 'id');

        return $conversations->map(function ($conversation) use ($user, $names) {
            $otherId = $conversation->user_low_id === $user->id ? $conversation->user_high_id : $conversation->user_low_id;

            return [
                'id' => $conversation->id,
                'com' => $otherId ? ($names[$otherId] ?? null) : 'Conta excluída',
                'mensagens' => DB::table('messages')->where('conversation_id', $conversation->id)->orderBy('id')->get()
                    ->map(fn ($message) => [
                        'id' => $message->id,
                        'de' => $message->sender_id === $user->id ? 'você' : ($message->sender_id ? ($names[$message->sender_id] ?? null) : 'Conta excluída'),
                        'texto' => $message->deleted_at || $message->hidden_at ? null : $message->body,
                        'anexo' => $message->deleted_at || $message->hidden_at || ! $message->attachment_type ? null : ['tipo' => $message->attachment_type, 'id' => $message->attachment_id],
                        'situacao' => $message->deleted_at ? 'apagada' : ($message->hidden_at ? 'escondida pela moderação' : 'enviada'),
                        'enviada_em' => $message->created_at,
                    ])->all(),
            ];
        })->all();
    }

    /** @return list<array<string, mixed>> */
    private function rows($query): array
    {
        return $query->orderBy($query->from === 'follows' || $query->from === 'user_blocks' ? 'created_at' : 'id')->get()
            ->map(fn ($row) => $this->clean((array) $row))->all();
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function label(array &$rows, string $column, string $table, string $name): void
    {
        $names = DB::table($table)->whereIn('id', array_unique(array_column($rows, $column)))->pluck($name, 'id');
        foreach ($rows as &$row) {
            $row[Str::before($column, '_id').'_'.$name] = $names[$row[$column]] ?? null;
        }
    }

    private function clean(array $row): array
    {
        return array_diff_key($row, array_flip(self::SECRET));
    }

    private function json(mixed $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function readme(): string
    {
        return <<<'TXT'
        Seus dados no FaveSpace

        conta.json         seus dados de cadastro e preferências
        biblioteca.json    animes e temporadas, com notas, status, datas e resenhas
        personagens.json   personagens, com notas e resenhas
        tier-lists.json    tiers, modelos salvos e links publicados
        favoritos.json     pastas e favoritos
        colecoes.json      suas coleções, as que você segue e seus comentários nelas
        comunidade.json    comentários, curtidas, citações e denúncias que você fez
        desafios.json      suas participações em desafios
        conquistas.json    conquistas desbloqueadas
        preferencias.json  animes com resenhas escondidas e sugestões dispensadas
        pessoas.json       quem você segue, seus seguidores, bloqueios e amigos próximos
        mensagens.json     suas conversas, com as mensagens enviadas e recebidas
        foto-de-perfil.*   a foto que você enviou, se houver

        Os números (id) ligam os arquivos entre si. As datas estão no horário de Brasília.
        TXT;
    }
}
