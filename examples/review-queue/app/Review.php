<?php

declare(strict_types=1);

namespace ReviewQueue;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Review extends Model
{
    protected $guarded = [];

    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }
}
