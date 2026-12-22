<?php

namespace App\Http\Controllers;

use App\Models\DocumentPhoto;
use App\Models\MaterialIssue;
use App\Models\SiteReport;
use App\Models\StockReceipt;
use App\Services\PhotoProof;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Add photo proof to a receipt or issue voucher after it was recorded, and view a photo. */
class DocumentPhotoController extends Controller
{
    public function __construct(private PhotoProof $proof) {}

    public function storeForReceipt(Request $request, StockReceipt $receipt)
    {
        Gate::authorize('view-stock-ledger');
        $this->attach($request, $receipt);

        return redirect()->to(route('receipts.show', $receipt).'#photos')->with('status', 'Photo added.');
    }

    public function storeForIssue(Request $request, MaterialIssue $issue)
    {
        Gate::authorize('view-issue', $issue);
        $this->attach($request, $issue);

        return redirect()->to(route('issues.show', $issue).'#photos')->with('status', 'Photo added.');
    }

    public function show(Request $request, DocumentPhoto $photo)
    {
        abort_unless($this->proof->canView($request->user(), $photo), 403);
        abort_unless($this->proof->exists($photo), 404);

        return Storage::disk('local')->response($photo->path, $photo->original_name, [
            'Content-Type' => $photo->mime, 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff',
        ], $photo->isImage() ? 'inline' : 'attachment');
    }

    private function attach(Request $request, StockReceipt|MaterialIssue|SiteReport $doc): void
    {
        abort_unless($this->proof->canAttach($request->user(), $doc), 403);
        $data = $request->validate([
            'photos' => 'required|array|min:1|max:'.PhotoProof::MAX_FILES,
            'photos.*' => PhotoProof::fileRule(),
            'kind' => ['required', Rule::in(DocumentPhoto::KINDS_FOR[$doc::class])],
            'caption' => 'nullable|string|max:255',
        ], ['photos.*.max' => 'Each photo must be at most 8 MB.', 'photos.*.mimes' => 'Photos must be JPG, PNG, WebP or PDF.']);
        $this->proof->attach($request->user(), $doc, $data['photos'], $data['kind'], $data['caption'] ?? null);
    }
}
