<?php

namespace App\Models\Concerns;

use App\Models\DocumentPhoto;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Photo proof attached to a document (receipt, issue voucher). */
trait HasPhotos
{
    /** @return MorphMany<DocumentPhoto, $this> */
    public function photos(): MorphMany
    {
        return $this->morphMany(DocumentPhoto::class, 'attachable')->orderBy('id');
    }
}
