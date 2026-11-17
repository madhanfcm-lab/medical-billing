<?php

namespace App\Http\Controllers\Gst;

use App\Exports\ReportExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Gst\GstReportRequest;
use App\Models\Doctor;
use App\Services\GstBreakdown;
use App\Services\GstPeriod;
use App\Services\GstReportService;
use App\Support\CurrentBranch;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GstReportController extends Controller
{
    /** Rows shown per table on screen; exports always contain everything. */
    public const SCREEN_ROW_LIMIT = 500;

    public function __construct(private readonly GstReportService $reports) {}

    public function index(GstReportRequest $request): View
    {
        $data = $request->validated();
        $period = GstPeriod::make($data);
        $current = GstPeriod::financialYearOf(today());

        return view('gst.index', [
            'period' => $period,
            'result' => $this->reports->build($period, isset($data['doctor_id']) ? (int) $data['doctor_id'] : null, self::SCREEN_ROW_LIMIT),
            'keys' => GstReportService::SECTIONS,
            'query' => $request->query() + ['branch' => $this->branchValue()],
            'branchChoice' => $this->branchValue(),
            'doctorId' => isset($data['doctor_id']) ? (int) $data['doctor_id'] : null,
            'doctors' => Doctor::withTrashed()->orderBy('name')->get(['id', 'name']),
            'years' => range($current, max($current - 6, 2017)),
            'months' => collect([4, 5, 6, 7, 8, 9, 10, 11, 12, 1, 2, 3])->mapWithKeys(fn ($m) => [$m => date('F', mktime(0, 0, 0, $m, 1))]),
            'clinicState' => GstBreakdown::clinicState(),
            'limit' => self::SCREEN_ROW_LIMIT,
        ]);
    }

    /** Accountant workbook: a summary sheet and one sheet per table, real numbers and dates. */
    public function excel(GstReportRequest $request): BinaryFileResponse
    {
        $this->ensureExport($request);

        return Excel::download(new ReportExport($this->full($request)), $this->filename($request).'.xlsx');
    }

    /** One table as CSV (UTF-8 with BOM so Excel opens rupee/₹ and names correctly; numbers are plain, dates are YYYY-MM-DD). */
    public function csv(GstReportRequest $request, string $section): StreamedResponse
    {
        $this->ensureExport($request);
        $index = array_search($section, GstReportService::SECTIONS, true);
        abort_if($index === false, 404);

        $table = $this->full($request)->sections[$index];

        return response()->streamDownload(function () use ($table) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_column($table->columns, 'label'));
            $rows = $table->totals === null ? $table->rows : [...$table->rows, $table->totals];
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($c) => self::csvCell($row[$c['key']] ?? null, $c['type']), $table->columns));
            }
            fclose($out);
        }, $this->filename($request, $section).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Raw values for numbers and dates; text that a spreadsheet could read as a formula is defused with a leading apostrophe. */
    private static function csvCell(mixed $value, string $type): string
    {
        if ($value === null) {
            return '';
        }
        if ($type === 'money' || $type === 'int') {
            return (string) $value;
        }
        $text = $type === 'date' ? Str::of((string) $value)->substr(0, 10)->toString() : (string) $value;

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$text : $text;
    }

    private function full(GstReportRequest $request)
    {
        $data = $request->validated();

        return $this->reports->build(GstPeriod::make($data), isset($data['doctor_id']) ? (int) $data['doctor_id'] : null);
    }

    private function ensureExport(GstReportRequest $request): void
    {
        abort_unless($request->user()->can('gst.export'), 403);
    }

    private function branchValue(): string
    {
        $current = app(CurrentBranch::class);

        return $current->isAll() ? 'all' : (string) $current->filterId();
    }

    private function filename(GstReportRequest $request, ?string $section = null): string
    {
        $period = GstPeriod::make($request->validated());
        $label = $period->custom ? $period->from->format('Ymd').'-'.$period->to->format('Ymd') : 'FY'.GstPeriod::fyLabel($period->fy).($period->month ? '-'.$period->from->format('M') : '');

        return Str::slug(setting('hospital_name')).'-gst-'.($section ? $section.'-' : '').$label;
    }
}
