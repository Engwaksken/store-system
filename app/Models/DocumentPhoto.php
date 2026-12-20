<?php

namespace App\Models;

use App\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * A photo (or scanned PDF) proving a delivery or a handover. Append-only: proof is never edited or removed.
 *
 * @property int $id
 * @property string $attachable_type
 * @property int $attachable_id
 * @property string $kind
 * @property string $path
 * @property string|null $original_name
 * @property string $mime
 * @property int $size
 * @property string|null $caption
 * @property int $uploaded_by
 * @property Carbon $created_at
 * @property-read User $uploader
 * @property-read StockReceipt|MaterialIssue $attachable
 */
class DocumentPhoto extends Model
{
    use Immutable;

    const UPDATED_AT = null;

    public const KINDS = [
        'delivery_note' => 'Delivery note',
        'goods' => 'Goods on arrival',
        'handover' => 'Handover',
        'damage' => 'Damage',
        'other' => 'Other',
    ];

    /** Kinds offered per document. */
    public const KINDS_FOR = [
        StockReceipt::class => ['delivery_note', 'goods', 'damage', 'other'],
        MaterialIssue::class => ['handover', 'damage', 'other'],
    ];

    protected $fillable = ['attachable_type', 'attachable_id', 'kind', 'path', 'original_name', 'mime', 'size', 'caption', 'uploaded_by'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    /** @return MorphTo<Model, $this> */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? ucfirst($this->kind);
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}
