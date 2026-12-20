<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One SMS / WhatsApp message sent (or attempted), for delivery checks and cost tracking.
 *
 * @property int $id
 * @property string $channel
 * @property int|null $user_id
 * @property string $to
 * @property string|null $subject
 * @property string $status
 * @property string|null $provider_id
 * @property string|null $cost
 * @property string|null $error
 * @property Carbon $created_at
 * @property-read User|null $user
 */
class MessageLog extends Model
{
    const UPDATED_AT = null;

    protected $fillable = ['channel', 'user_id', 'to', 'subject', 'status', 'provider_id', 'cost', 'error'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
