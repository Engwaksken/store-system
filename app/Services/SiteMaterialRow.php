<?php

namespace App\Services;

use App\Models\InventoryItem;

/** One material on one site over a period, in the item's base unit. See SiteMaterials. */
class SiteMaterialRow
{
    /** The site team's note, on a daily report. */
    public ?string $note = null;

    public function __construct(
        public readonly InventoryItem $item,
        public readonly string $opening,
        public readonly string $received,
        public readonly string $returned,
        public readonly string $used,
        /** What should be left by calculation, before any count. */
        public readonly string $expected,
        /** The last physical count in the period. */
        public readonly ?string $counted,
        /** Counted minus expected. */
        public readonly string $difference,
        public readonly string $balance,
    ) {}

    public function isRelevant(): bool
    {
        foreach ([$this->opening, $this->received, $this->returned, $this->used, $this->difference, $this->balance] as $v) {
            if (bccomp($v, '0', 3) !== 0) {
                return true;
            }
        }

        return $this->counted !== null;
    }
}
