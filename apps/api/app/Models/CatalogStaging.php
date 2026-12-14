<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Dados de um item da fonte nova, já baixados, à espera da troca do catálogo. */
class CatalogStaging extends Model
{
    protected $table = 'catalog_staging';

    protected $fillable = ['target', 'external_id', 'anime', 'relations'];

    protected function casts(): array
    {
        return ['external_id' => 'integer', 'anime' => 'array', 'relations' => 'array'];
    }
}
