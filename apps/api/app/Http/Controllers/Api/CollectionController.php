<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CharacterResource;
use App\Models\Character;
use App\Models\Collection;
use App\Models\CollectionComment;
use App\Models\CollectionItem;
use App\Models\Franchise;
use App\Models\User;
use App\Services\CollectionNotices;
use App\Services\ContentVisibility;
use App\Services\FavoriteShelf;
use App\Services\QueryFilters;
use App\Visibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection as Items;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Coleções temáticas: listas ordenadas de animes ou personagens com uma nota por item.
 * Quem pode ver segue a mesma audiência do resto do conteúdo; só o dono edita.
 */
class CollectionController extends Controller
{
    /**
     * `scope=popular` (mais seguidas), `following` (de quem eu sigo) ou `mine`; filtros `kind` e
     * `q`. Em `mine`, `contains` (id do anime ou personagem) marca as que já têm o item.
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['sometimes', 'in:popular,following,mine'],
            'kind' => ['sometimes', Rule::in(Collection::KINDS)],
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'contains' => ['sometimes', 'integer', 'min:1'],
        ]);
        $viewer = $request->user();
        $scope = $data['scope'] ?? 'popular';
        $query = Collection::visibleTo($viewer)->withCardState($viewer)
            ->when($data['kind'] ?? null, fn (Builder $query, string $kind) => $query->where('kind', $kind))
            ->when($data['q'] ?? null, fn (Builder $query, string $text) => QueryFilters::text($query, ['collections.title'], $text));
        match ($scope) {
            'mine' => $query->where('collections.user_id', $viewer->id)->orderByDesc('collections.updated_at'),
            'following' => $query->whereIn('collections.user_id', DB::table('follows')->where('follower_id', $viewer->id)->select('following_id'))
                ->has('items')->orderByDesc('collections.updated_at'),
            default => $query->has('items')->orderByDesc('followers_count')->orderByDesc('collections.updated_at'),
        };
        if ($scope === 'mine' && isset($data['contains'])) {
            $column = ($data['kind'] ?? 'anime') === 'character' ? 'character_id' : 'franchise_id';
            $query->withExists(['items as contains_item' => fn (Builder $items) => $items->where($column, $data['contains'])]);
        }
        $page = $query->orderByDesc('collections.id')->paginate(24)->withQueryString();

        return response()->json($this->cards($page, $viewer));
    }

    /**
     * As coleções de uma pessoa que o leitor pode ver. `favorites` traz o resumo da coleção
     * automática "Favoritos", ou nulo quando ela não é visível ou está vazia.
     */
    public function userIndex(Request $request, User $user): JsonResponse
    {
        $viewer = $request->user();
        $page = Collection::visibleTo($viewer)->withCardState($viewer)->where('collections.user_id', $user->id)
            ->orderByDesc('collections.updated_at')->orderByDesc('collections.id')->paginate(24);
        $owner = FavoriteShelf::ownerFor($viewer, $user->id);
        $favorites = $owner ? FavoriteShelf::summary($owner, $viewer) : null;
        $empty = $favorites === null || $favorites['animes_count'] + $favorites['characters_count'] + $favorites['reviews_count'] === 0;

        return response()->json([...$this->cards($page, $viewer), 'favorites' => $empty ? null : $favorites]);
    }

    public function show(Request $request, int $collection): JsonResponse
    {
        $viewer = $request->user();
        $model = $this->visible($viewer, $collection);
        $model->load(['items' => fn ($items) => $items->with([
            'franchise.representative.images',
            'character' => fn ($characters) => $characters->withImage()->withOrigin(),
        ])]);

        return response()->json(['data' => [
            ...$this->card($model, $viewer),
            'items' => $model->items->map(fn (CollectionItem $item) => $this->item($item))->values()->all(),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, creating: true);
        $owner = $request->user();
        abort_if(Collection::where('user_id', $owner->id)->count() >= Collection::MAX_PER_USER, 422, 'Você chegou ao limite de '.Collection::MAX_PER_USER.' coleções.');
        $visibility = $data['visibility'] ?? $owner->default_visibility ?? ($owner->visibility === 'private' ? 'followers' : 'public');
        ContentVisibility::validate($owner, $visibility);
        $collection = Collection::create([...$data, 'user_id' => $owner->id, 'visibility' => $visibility]);

        return response()->json(['data' => $this->card($this->reload($collection, $owner), $owner)], 201);
    }

    public function update(Request $request, int $collection): JsonResponse
    {
        $model = $this->owned($request, $collection);
        $data = $this->validated($request, creating: false);
        if (isset($data['visibility'])) {
            ContentVisibility::validate($request->user(), $data['visibility']);
        }
        $model->update($data);

        return response()->json(['data' => $this->card($this->reload($model, $request->user()), $request->user())]);
    }

    public function destroy(Request $request, int $collection): JsonResponse
    {
        $this->owned($request, $collection)->delete();

        return response()->json(['message' => 'Coleção apagada.']);
    }

    public function addItem(Request $request, int $collection): JsonResponse
    {
        $model = $this->owned($request, $collection);
        $field = $model->kind === 'character' ? 'character_id' : 'franchise_id';
        $data = $request->validate([
            $field => ['required', 'integer', 'min:1'],
            'note' => ['sometimes', 'nullable', 'string', 'max:280'],
        ]);
        $available = $model->kind === 'character'
            ? Character::forActiveProvider()->withoutAdultOnly()->whereKey($data[$field])->exists()
            : Franchise::forActiveProvider()->withoutHentai()->whereKey($data[$field])->exists();
        abort_unless($available, 404);
        $item = DB::transaction(function () use ($model, $field, $data): CollectionItem {
            Collection::whereKey($model->id)->lockForUpdate()->first();
            if ($model->items()->where($field, $data[$field])->exists()) {
                throw ValidationException::withMessages([$field => 'Esse item já está na coleção.']);
            }
            $count = $model->items()->count();
            if ($count >= Collection::MAX_ITEMS) {
                throw ValidationException::withMessages([$field => 'Uma coleção tem no máximo '.Collection::MAX_ITEMS.' itens.']);
            }
            $model->touch();

            return $model->items()->create([$field => $data[$field], 'note' => $data['note'] ?? null, 'position' => $count + 1]);
        });
        CollectionNotices::added($item);

        return response()->json(['data' => $this->item($this->loadItem($item))], 201);
    }

    public function updateItem(Request $request, int $collection, int $item): JsonResponse
    {
        $model = $this->owned($request, $collection);
        $row = $model->items()->findOrFail($item);
        $row->update($request->validate(['note' => ['present', 'nullable', 'string', 'max:280']]));
        $model->touch();

        return response()->json(['data' => $this->item($this->loadItem($row))]);
    }

    public function removeItem(Request $request, int $collection, int $item): JsonResponse
    {
        $model = $this->owned($request, $collection);
        DB::transaction(function () use ($model, $item): void {
            $model->items()->findOrFail($item)->delete();
            $this->renumber($model, $model->items()->pluck('id')->all());
            $model->touch();
        });

        return response()->json(['message' => 'Item removido.']);
    }

    /** Nova ordem: a lista completa de ids dos itens, do primeiro ao último. */
    public function reorder(Request $request, int $collection): JsonResponse
    {
        $model = $this->owned($request, $collection);
        $ids = $request->validate(['item_ids' => ['required', 'array'], 'item_ids.*' => ['integer', 'distinct']])['item_ids'];
        $current = $model->items()->pluck('id')->all();
        if (count($ids) !== count($current) || array_diff($current, $ids) !== []) {
            throw ValidationException::withMessages(['item_ids' => 'Envie todos os itens da coleção, cada um uma vez.']);
        }
        DB::transaction(function () use ($model, $ids): void {
            $this->renumber($model, $ids);
            $model->touch();
        });

        return response()->json(['message' => 'Ordem salva.']);
    }

    public function follow(Request $request, int $collection): JsonResponse
    {
        $model = $this->visible($request->user(), $collection);
        abort_if($model->user_id === $request->user()->id, 422, 'Você não precisa seguir a própria coleção.');
        $model->followers()->syncWithoutDetaching([$request->user()->id]);

        return response()->json(['data' => ['viewer_follows' => true, 'followers_count' => $model->followers()->count()]]);
    }

    public function unfollow(Request $request, int $collection): JsonResponse
    {
        $model = Collection::findOrFail($collection);
        $model->followers()->detach($request->user()->id);

        return response()->json(['data' => ['viewer_follows' => false, 'followers_count' => $model->followers()->count()]]);
    }

    public function comments(Request $request, int $collection): JsonResponse
    {
        $viewer = $request->user();
        $model = $this->visible($viewer, $collection);
        $page = $model->comments()->whereHas('user', fn (Builder $users) => $users->active())
            ->whereNotIn('user_id', $viewer->blockedUserIds())
            ->with('user:id,name,username,avatar')->orderBy('id')->paginate(30);

        return response()->json($page);
    }

    public function comment(Request $request, int $collection): JsonResponse
    {
        $viewer = $request->user();
        $model = $this->visible($viewer, $collection);
        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:1000']]);
        $comment = $model->comments()->create(['user_id' => $viewer->id, 'body' => $data['body']]);

        return response()->json(['data' => $comment->load('user:id,name,username,avatar')], 201);
    }

    /** Quem escreveu ou o dono da coleção pode apagar o comentário. */
    public function deleteComment(Request $request, CollectionComment $comment): JsonResponse
    {
        $viewer = $request->user();
        abort_unless(in_array($viewer->id, [$comment->user_id, $comment->collection->user_id], true), 403);
        $comment->delete();

        return response()->json(['message' => 'Comentário apagado.']);
    }

    private function validated(Request $request, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'title' => [$required, 'string', 'min:3', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'kind' => $creating ? ['required', Rule::in(Collection::KINDS)] : ['prohibited'],
            'visibility' => ['sometimes', Rule::enum(Visibility::class)],
        ]);
    }

    private function visible(User $viewer, int $id): Collection
    {
        return Collection::visibleTo($viewer)->withCardState($viewer)->findOrFail($id);
    }

    private function owned(Request $request, int $id): Collection
    {
        $model = Collection::findOrFail($id);
        abort_unless($model->user_id === $request->user()->id, 404);

        return $model;
    }

    private function reload(Collection $collection, User $viewer): Collection
    {
        return Collection::withCardState($viewer)->findOrFail($collection->id);
    }

    /** @param list<int> $ids */
    private function renumber(Collection $collection, array $ids): void
    {
        foreach (array_values($ids) as $index => $id) {
            CollectionItem::where('collection_id', $collection->id)->whereKey($id)->update(['position' => $index + 1]);
        }
    }

    private function loadItem(CollectionItem $item): CollectionItem
    {
        return $item->load(['franchise.representative.images', 'character' => fn ($characters) => $characters->withImage()->withOrigin()]);
    }

    /**
     * Cartões de uma página de coleções, com as capas dos 4 primeiros itens de cada uma.
     */
    private function cards($page, User $viewer): array
    {
        $ids = $page->getCollection()->pluck('id');
        $covers = CollectionItem::whereIn('collection_id', $ids)->where('position', '<=', 4)
            ->with(['franchise.representative.images', 'character' => fn ($characters) => $characters->withImage()])
            ->orderBy('position')->get()->groupBy('collection_id');
        $page->setCollection($page->getCollection()->map(fn (Collection $collection) => [
            ...$this->card($collection, $viewer),
            'covers' => $this->covers($covers->get($collection->id) ?? collect()),
            'contains_item' => $this->flag($collection, 'contains_item'),
        ]));

        return $page->toArray();
    }

    private function flag(Collection $collection, string $attribute): ?bool
    {
        return array_key_exists($attribute, $collection->getAttributes()) ? (bool) $collection->getAttribute($attribute) : null;
    }

    /**
     * @param  Items<int, CollectionItem>  $items
     * @return list<array{title: string, image: string|null}>
     */
    private function covers(Items $items): array
    {
        return $items->map(fn (CollectionItem $item) => [
            'title' => $item->franchise?->title_english ?: ($item->franchise?->title ?? $item->character?->name ?? ''),
            'image' => $item->franchise?->representative?->coverImageUrl() ?? $item->character?->image,
        ])->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function card(Collection $collection, User $viewer): array
    {
        return [
            'id' => $collection->id,
            'title' => $collection->title,
            'description' => $collection->description,
            'kind' => $collection->kind,
            'visibility' => $collection->visibility,
            'items_count' => (int) $collection->items_count,
            'followers_count' => (int) $collection->followers_count,
            'comments_count' => (int) $collection->comments_count,
            'viewer_follows' => (bool) $collection->viewer_follows,
            'is_mine' => $collection->user_id === $viewer->id,
            'owner' => [
                'id' => $collection->user->id, 'name' => $collection->user->name,
                'username' => $collection->user->username, 'avatar' => $collection->user->avatar,
            ],
            'created_at' => $collection->created_at,
            'updated_at' => $collection->updated_at,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function item(CollectionItem $item): array
    {
        return [
            'id' => $item->id,
            'position' => $item->position,
            'note' => $item->note,
            'franchise' => $item->franchise ? [
                'id' => $item->franchise->id, 'title' => $item->franchise->title, 'title_english' => $item->franchise->title_english,
                'image' => $item->franchise->representative?->coverImageUrl(),
            ] : null,
            'character' => $item->character ? (new CharacterResource($item->character))->resolve() : null,
        ];
    }
}
