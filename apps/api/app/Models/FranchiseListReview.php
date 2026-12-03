<?php

namespace App\Models;

use App\Models\Concerns\HasReviewInteractions;
use App\Models\Concerns\HasVisibility;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FranchiseListReview extends Model
{
    use HasFactory;
    use HasReviewInteractions;
    use HasVisibility;

    protected $fillable = [
        'franchise_list_id',
        'review', 'contains_spoilers',
        'is_public', 'visibility',
    ];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean', 'contains_spoilers' => 'boolean',
            'hidden_at' => 'datetime',
        ];
    }

    public function franchiseList(): BelongsTo
    {
        return $this->belongsTo(FranchiseList::class);
    }
}
