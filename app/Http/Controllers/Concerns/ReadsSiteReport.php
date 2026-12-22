<?php

namespace App\Http\Controllers\Concerns;

use App\Models\DocumentPhoto;
use App\Models\SiteReport;
use App\Models\User;
use App\Services\PhotoProof;
use App\Services\SiteMaterialRow;
use App\Services\SiteMaterials;
use App\Services\SiteReportService;
use App\Support\Pdf;
use App\Support\PhotoThumb;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** What the web pages and the mobile API share for site reports: input rules, the materials table and the PDF. */
trait ReadsSiteReport
{
    /** Photos of one kind sent together with the report. */
    private const PHOTOS_PER_KIND = 4;

    private const PDF_PHOTOS = 12;

    /** @return array<string, mixed> */
    protected function validatedReport(Request $request, bool $new): array
    {
        $text = 'nullable|string|max:'.SiteReportService::TEXT_MAX;
        $rules = [
            'workers' => 'nullable|integer|min:0|max:100000', 'weather' => 'nullable|string|max:100',
            'work_done' => $text, 'successes' => $text, 'challenges' => $text, 'next_plan' => $text,
            'lines' => 'nullable|array|max:500',
            'lines.*.item_id' => 'required|integer',
            'lines.*.used_qty' => 'nullable|decimal:0,3|min:0|max:99999999999',
            'lines.*.counted_qty' => 'nullable|decimal:0,3|min:0|max:99999999999',
            'lines.*.note' => 'nullable|string|max:500',
            'seen_at' => 'nullable|string|max:40',
            'idempotency_key' => 'nullable|string|max:64',
        ];
        if ($new) {
            $rules += ['project_id' => 'required|integer|exists:projects,id', 'type' => 'required|in:daily,weekly,monthly', 'date' => 'required|date_format:Y-m-d'];
        }
        foreach (DocumentPhoto::KINDS_FOR[SiteReport::class] as $kind) {
            $rules["photos_{$kind}"] = 'nullable|array|max:'.self::PHOTOS_PER_KIND;
            $rules["photos_{$kind}.*"] = PhotoProof::fileRule();
        }

        return $request->validate($rules, [
            'photos_*.max' => 'Choose at most '.self::PHOTOS_PER_KIND.' photos of each kind at a time.',
            'photos_*.*.max' => 'Each photo must be at most 8 MB.', 'photos_*.*.mimes' => 'Photos must be JPG, PNG, WebP or PDF.',
        ], ['lines.*.used_qty' => 'used quantity', 'lines.*.counted_qty' => 'counted quantity', 'lines.*.note' => 'note']);
    }

    /** @param array<string, mixed> $data */
    protected function attachReportPhotos(User $user, SiteReport $report, array $data): void
    {
        foreach (DocumentPhoto::KINDS_FOR[SiteReport::class] as $kind) {
            /** @var array<int, UploadedFile> $files */
            $files = array_values($data["photos_{$kind}"] ?? []);
            if ($files !== []) {
                app(PhotoProof::class)->attach($user, $report, $files, $kind);
            }
        }
    }

    /** The materials table of a saved report; the notes come from its own lines. @return Collection<int, SiteMaterialRow> */
    protected function reportRows(SiteReport $report): Collection
    {
        $materials = app(SiteMaterials::class);
        $notes = $report->lines->pluck('note', 'item_id');

        $rows = $materials->relevant($materials->statement($report->project, $report->period_start, $report->period_end, $report->id));
        foreach ($rows as $itemId => $row) {
            $row->note = $notes[$itemId] ?? null;
        }

        return $rows;
    }

    /** @return Collection<int, SiteReport> daily reports behind a weekly / monthly one */
    protected function reportDailies(SiteReport $report): Collection
    {
        return $report->isDaily() ? collect() : app(SiteReportService::class)->dailies($report->project, $report->period_start, $report->period_end);
    }

    protected function reportPdf(SiteReport $report): Response
    {
        $report->load('project.manager', 'author', 'submitter', 'reviewer', 'sender', 'lines', 'photos');
        $dailies = $this->reportDailies($report);
        $photos = $report->photos->concat($dailies->flatMap->photos)->filter->isImage()->values();
        $shown = $photos->take(self::PDF_PHOTOS)->map(fn (DocumentPhoto $p) => (object) ['photo' => $p, 'data' => PhotoThumb::dataUri($p)])->filter(fn ($p) => $p->data !== null)->values();

        return Pdf::download('pdf.site-report', [
            'report' => $report, 'rows' => $this->reportRows($report), 'dailies' => $dailies, 'photos' => $shown, 'morePhotos' => $photos->count() - $shown->count(),
        ], $report->report_no.'.pdf');
    }
}
