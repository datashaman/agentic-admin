<?php

declare(strict_types=1);

namespace ReviewQueue;

use Illuminate\Foundation\Auth\User;

final class Operator extends User
{
    protected $guarded = [];

    protected $hidden = ['password'];

    protected $casts = ['supervisor' => 'boolean', 'can_review_capability_proposals' => 'boolean'];
}
