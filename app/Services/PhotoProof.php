<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\WorkflowException;
use App\Models\ActivityLog;
use App\Models\AppSetting;
use App\Models\DocumentPhoto;
use App\Models\MaterialIssue;
use App\Models\SiteReport;
use App\Models\StockReceipt;
use App\Models\Store;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Photo proof: delivery notes and goods on arrival for receipts, the handover for issue vouchers, and materials used,
 * the balance left, progress and challenges for site reports. Files go to the
 * private disk and are served only through an authorised route. Proof is append-only.
 */
class PhotoProof
{
    public const SETTING_REQUIRE_DELIVERY = 'require_delivery_photo';

    public const MAX_KB = 8192;

    public const MAX_FILES = 6;

    /** Validation rules for an upload field (single file). */
    public static function fileRule(): string
    {
        return 'file|mimes:jpg,jpeg,png,webp,pdf|max:'.self::MAX_KB;
    }

    /**
     * Validates the optional photos sent with a new receipt / issue (before it is posted, so a required photo that is
     * missing stops the posting). Returns the files.
     *
     * @return array<int, UploadedFile>
     */
    public static function validateNew(Request $request, bool $required): array
    {
        $data = $request->validate([
            'photos' => [$required ? 'required' : 'nullable', 'array', 'max:'.self::MAX_FILES],
            'photos.*' => self::fileRule(),
        ], [
            'photos.required' => 'Attach a photo of the signed delivery note.',
            'photos.*.max' => 'Each photo must be at most 8 MB.',
            'photos.*.mimes' => 'Photos must be JPG, PNG, WebP or PDF.',
        ]);

        return array_values($data['photos'] ?? []);
    }

    /** Attaches photos sent with a new document; a replayed (already posted) document gets none. */
    /** @param array<int, UploadedFile> $files */
    public function attachNew(User $user, StockReceipt|MaterialIssue|SiteReport $doc, array $files, string $kind): void
    {
        if ($files !== [] && $doc->wasRecentlyCreated) {
            $this->attach($user, $doc, $files, $kind);
        }
    }

    public static function deliveryPhotoRequired(): bool
    {
        return (bool) AppSetting::get(self::SETTING_REQUIRE_DELIVERY);
    }

    /** Who may add proof: the storekeeper of the document's store or the Owner/Admin; for issues also the requester. */
    public function canAttach(User $user, StockReceipt|MaterialIssue|SiteReport $doc): bool
    {
        if (! $user->is_active || $user->role === Role::Auditor) {
            return false;
        }
        if ($doc instanceof SiteReport) {
            return app(SiteReportService::class)->canEdit($user, $doc);
        }
        if ($user->isAdmin()) {
            return true;
        }
        $operates = $user->role === Role::Storekeeper && Store::operableBy($user)->whereKey($doc->store_id)->exists();
        if ($doc instanceof MaterialIssue) {
            return $operates || $doc->issued_by === $user->id || $doc->request->requester_id === $user->id;
        }

        return $operates;
    }

    /**
     * @param  array<int, UploadedFile>  $files
     * @return array<int, DocumentPhoto>
     */
    public function attach(User $user, StockReceipt|MaterialIssue|SiteReport $doc, array $files, string $kind, ?string $caption = null): array
    {
        if (! $this->canAttach($user, $doc)) {
            throw new AuthorizationException($doc instanceof SiteReport
                ? 'Photos can be added by the site team until the report is submitted.'
                : 'Only the storekeeper, the person who issued or requested it, or the Owner/Admin can add photos.');
        }
        $allowed = DocumentPhoto::KINDS_FOR[$doc::class] ?? [];
        if (! in_array($kind, $allowed, true)) {
            throw new WorkflowException('Choose what the photo shows.');
        }
        if ($files === []) {
            throw new WorkflowException('Choose a photo.');
        }
        if ($doc->photos()->count() + count($files) > 30) {
            throw new WorkflowException('This document already has the maximum number of photos.');
        }
        $folder = 'photo-proof/'.match (true) {
            $doc instanceof StockReceipt => 'receipts', $doc instanceof SiteReport => 'site-reports', default => 'issues',
        }.'/'.$doc->getKey();
        $saved = [];
        foreach ($files as $file) {
            $path = $file->store($folder, 'local');
            if ($path === false) {
                throw new WorkflowException('The photo could not be saved. Try again.');
            }
            $saved[] = DocumentPhoto::create([
                'attachable_type' => $doc::class, 'attachable_id' => $doc->getKey(), 'kind' => $kind, 'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255), 'mime' => (string) $file->getMimeType(),
                'size' => (int) $file->getSize(), 'caption' => $caption ? mb_substr($caption, 0, 255) : null, 'uploaded_by' => $user->id,
            ]);
        }
        $number = match (true) {
            $doc instanceof StockReceipt => $doc->receipt_no, $doc instanceof SiteReport => $doc->report_no, default => $doc->issue_no,
        };
        ActivityLog::record('photo.added', count($files).' '.mb_strtolower(DocumentPhoto::KINDS[$kind]).' photo(s) added to '.$number, $doc);

        return $saved;
    }

    /** Whether the viewer may see the document the photo belongs to. */
    public function canView(User $user, DocumentPhoto $photo): bool
    {
        $doc = $photo->attachable;

        return match (true) {
            $doc instanceof StockReceipt => $user->can('view-stock-ledger'),
            $doc instanceof SiteReport => $user->can('view-site-report', $doc),
            default => $user->can('view-issue', $doc),
        };
    }

    public function exists(DocumentPhoto $photo): bool
    {
        return Storage::disk('local')->exists($photo->path);
    }
}
