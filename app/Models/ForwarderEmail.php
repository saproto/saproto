<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Forwarder Email Model.
 *
 * @property int $id
 * @property int $user_id
 * @property string $forwarding_email
 * @property string $forwarding_status
 * @property Carbon|null $forwarder_email_sent_at
 *
 * @mixin Model
 */
#[Fillable([
    'forwarding_email',
    'forwarding_status',
    'forwarder_email_sent_at',
    'user_id',
])]
class ForwarderEmail extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'forwarder_email_sent_at' => 'date',
        ];
    }
}
