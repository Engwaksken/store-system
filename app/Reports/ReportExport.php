<?php

namespace App\Reports;

use App\Support\ListPage;
use App\Support\Pdf;
use App\Support\XlsxWriter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Excel, PDF and CSV of a report run: the same files on the web and in the app. */
class ReportExport
{
    public const FORMATS = ['csv', 'xlsx', 'pdf'];

    public static function make(Request $request, ReportResult $r, string $format): Response
    {
        $file = str($r->title)->slug().'-'.now()->format('Ymd-His');

        return match ($format) {
            'csv' => self::csv($file.'.csv', $r),
            'xlsx' => self::xlsx($file.'.xlsx', $r),
            default => self::pdf($request, $file.'.pdf', $r),
        };
    }

    private static function totalsLine(ReportResult $r): ?array
    {
        if (! $r->sum) {
            return null;
        }
        $line = array_fill(0, count($r->headers), '');
        $line[0] = 'TOTAL';
        foreach ($r->sum as $i => $v) {
            $line[$i] = $v;
        }

        return $line;
    }

    private static function xlsx(string $file, ReportResult $r): Response
    {
        $path = XlsxWriter::write($r->title, $r->headers, $r->rows, $r->numeric, self::totalsLine($r));

        return response()->download($path, $file, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    private static function pdf(Request $request, string $file, ReportResult $r): Response
    {
        [$from, $to] = ListPage::rangeFor($request);
        $filterText = collect($request->only(['store_id', 'project_id', 'item_id', 'type']))->filter()
            ->map(fn ($v, $k) => str_replace('_id', '', $k).': '.$v)
            ->when($from || $to, fn ($c) => $c->prepend('Period: '.($from?->format('d M Y') ?? 'start').' - '.($to?->format('d M Y') ?? 'today')))
            ->implode(' · ');

        return Pdf::download('pdf.report', [
            'title' => $r->title, 'headers' => $r->headers, 'rows' => $r->rows, 'numeric' => $r->numeric, 'money' => $r->money,
            'sum' => $r->sum, 'note' => $r->note, 'filterText' => $filterText,
        ], $file, count($r->headers) > 7 ? 'landscape' : 'portrait');
    }

    private static function csv(string $file, ReportResult $r): StreamedResponse
    {
        return response()->streamDownload(function () use ($r) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens it correctly
            fputcsv($out, $r->headers);
            foreach ($r->rows as $row) {
                // Neutralise spreadsheet formula injection.
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) && ! is_numeric($v) ? "'".$v : $v, $row));
            }
            if ($line = self::totalsLine($r)) {
                fputcsv($out, $line);
            }
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
