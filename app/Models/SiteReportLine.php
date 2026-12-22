<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Material used on site on the day of a daily report, in the item's base unit.
 *
 * @property int $id
 * @property int $site_report_id
 * @property int $item_id
 * @property string $used_qty
 * @property string|null $counted_qty
 * @property string|null $note
 */
class SiteReportLine extends Model
{
    protected $fillable = ['site_report_id', 'item_id', 'used_qty', 'counted_qty', 'note'];

    protected function casts(): array
    {
        return ['used_qty' => 'decimal:3', 'counted_qty' => 'decimal:3', 'item_id' => 'integer'];
    }

    /** @return BelongsTo<SiteReport, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(SiteReport::class, 'site_report_id');
    }

    /** @return BelongsTo<InventoryItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }
}
