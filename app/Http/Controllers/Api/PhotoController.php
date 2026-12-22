<?php

namespace App\Http\Controllers\Api;

use App\Models\DocumentPhoto;
use App\Models\MaterialIssue;
use App\Models\SiteReport;
use App\Models\StockReceipt;
use App\Services\PhotoProof;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Mobile: add photo proof to a receipt / issue voucher, and download a photo. */
class PhotoController extends ApiController
{
    public function __construct(private PhotoProof $proof) {}

    public function storeForReceipt(Request $request, StockReceipt $receipt): JsonResponse
    {
        Gate::authorize('view-stock-ledger');

        return $this->attach($request, $receipt);
    }

    public function storeForIssue(Request $request, MaterialIssue $issue): JsonResponse
    {
        Gate::authorize('view-issue', $issue);

        return $this->attach($request, $issue);
    }

    public function storeForSiteReport(Request $request, SiteReport $siteReport): JsonResponse
    {
        Gate::authorize('edit-site-report', $siteReport);

        return $this->attach($request, $siteReport);
    }

    public function show(Request $request, DocumentPhoto $photo)
    {
        abort_unless($this->proof->canView($request->user(), $photo), 403);
        abort_unless($this->proof->exists($photo), 404);

        return Storage::disk('local')->response($photo->path, $photo->original_name, ['Content-Type' => $photo->mime, 'X-Content-Type-Options' => 'nosniff']);
    }

    private function attach(Request $request, StockReceipt|MaterialIssue|SiteReport $doc): JsonResponse
    {
        abort_unless($this->proof->canAttach($request->user(), $doc), 403);
        $data = $request->validate([
            'photo' => 'required|'.PhotoProof::fileRule(),
            'kind' => ['required', Rule::in(DocumentPhoto::KINDS_FOR[$doc::class])],
            'caption' => 'nullable|string|max:255',
        ], ['photo.max' => 'The photo must be at most 8 MB.', 'photo.mimes' => 'Photos must be JPG, PNG, WebP or PDF.']);
        $this->proof->attach($request->user(), $doc, [$data['photo']], $data['kind'], $data['caption'] ?? null);
        $doc->unsetRelation('photos');

        return response()->json(['data' => PresentOps::photos($doc, $request->user())], 201);
    }
}
