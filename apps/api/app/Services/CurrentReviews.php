<?php

namespace App\Services;

use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Resenha atual de entradas e temporadas. Só a carrega para quem tem uma (a publicação, já carregada,
 * aponta para ela); as outras recebem a lista vazia, que é o mesmo resultado sem a consulta. A
 * consulta de resenhas, com os contadores visíveis a quem lê, custa dezenas de ms só para planejar.
 */
class CurrentReviews
{
    /**
     * @param  iterable<Model>  $models  entradas (`current_franchise_review_id`) ou temporadas (`current_anime_review_id`)
     */
    public static function load(iterable $models, string $column, Closure $constraint): void
    {
        $reviewed = [];
        foreach ($models as $model) {
            $model->loadMissing('reviewPublication');
            if ($model->reviewPublication?->{$column} !== null) {
                $reviewed[] = $model;
            } else {
                $model->setRelation('reviews', $model->reviews()->getRelated()->newCollection());
            }
        }
        if ($reviewed !== []) {
            (new Collection($reviewed))->load(['reviews' => $constraint]);
        }
    }

    /** Entradas e as temporadas delas, com a mesma restrição. */
    public static function loadWithSeasons(iterable $lists, Closure $constraint): void
    {
        $lists = collect($lists);
        self::load($lists, 'current_franchise_review_id', $constraint);
        self::load($lists->flatMap->seasons, 'current_anime_review_id', $constraint);
    }
}
