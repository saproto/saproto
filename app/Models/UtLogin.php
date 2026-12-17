<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * UtLogin Model.
 *
 * @property string $username
 * @property string|null $email
 * @property string|null $department
 **/
#[Fillable([
    'username',
    'email',
    'department',
])]
class UtLogin extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
