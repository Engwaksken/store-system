<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $signature
 * @property string $class
 * @property string $message
 * @property string $file
 * @property int $line
 * @property string|null $url
 * @property int|null $user_id
 * @property int $count
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 * @property Carbon|null $alerted_at
 * @property-read User|null $user
 */
class ErrorReport extends Model
{
    public $timestamps = false;

    protected $fillable = ['signature', 'class', 'message', 'file', 'line', 'url', 'user_id', 'count', 'first_seen_at', 'last_seen_at', 'alerted_at'];

    protected function casts(): array
    {
        return ['first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'alerted_at' => 'datetime', 'count' => 'integer', 'line' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
