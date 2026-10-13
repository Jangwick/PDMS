<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ValidatesWorkforceRows;
use App\Models\WorkforceRecord;
use Illuminate\Http\Request;

/**
 * Admin views of the HR2 workforce data plus the manual CSV path:
 * previewImport validates a file and reports per-line results without
 * writing, import commits the valid lines through the same (employee,
 * period, source) dedup key the API uses, so re-imports are idempotent.
 */
class WorkforceRecordController extends Controller
{
    use ValidatesWorkforceRows;

    /** CSV column headers, in the order the template ships them. */
    private const CSV_COLUMNS = [
        'employee_code', 'period_start', 'period_end', 'scheduled_days', 'days_present',
        'days_absent', 'late_count', 'total_late_minutes', 'overtime_hours', 'leave_days',
        'unexcused_absences', 'disciplinary_actions', 'external_ref',
    ];

    public function index(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $query = WorkforceRecord::query()->with('employee.user');

        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        if ($request->filled('period_from')) {
            $query->whereDate('period_start', '>=', $request->input('period_from'));
        }

        if ($request->filled('period_to')) {
            $query->whereDate('period_end', '<=', $request->input('period_to'));
        }

        if ($request->filled('source')) {
            $query->where('source', $request->input('source'));
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $records = $query->latest('period_start')->latest('id')->paginate($perPage);

        return response()->json($records->through(fn (WorkforceRecord $record) => [
            ...$record->toArray(),
            'employee_name' => $record->employee?->user?->name,
        ]));
    }

    /**
     * Validate a CSV without writing anything: every data line is checked with
     * the same rules as the API ingest and reported back line by line.
     */
    public function previewImport(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $rows = $this->csvRows($request);

        $employeeIds = $this->workforceEmployeeMap(
            collect($rows)->pluck('data.employee_code')->filter()->unique()->values()->all()
        );

        $out = [];
        $valid = 0;
        $duplicates = 0;
        $seen = [];
        foreach ($rows as $row) {
            [$data, $error] = $this->validateWorkforceRow($row['data'], $employeeIds->get($row['data']['employee_code'] ?? null));

            if ($error !== null) {
                $errors = [$error];
            } else {
                // The same employee + period twice in one file: the first line stands.
                $key = $this->workforceRowKey($data);
                if (isset($seen[$key])) {
                    $errors = ['Duplicate of line '.$seen[$key]];
                    $duplicates++;
                } else {
                    $seen[$key] = $row['line'];
                    $errors = [];
                    $valid++;
                }
            }

            $out[] = [
                'line' => $row['line'],
                'data' => $data ?? $row['data'],
                'errors' => $errors,
            ];
        }

        return response()->json([
            'summary' => [
                'total' => count($out),
                'valid' => $valid,
                'errors' => count($out) - $valid,
                'duplicates' => $duplicates,
            ],
            'rows' => $out,
        ]);
    }

    /**
     * Commit the valid lines of a CSV. Valid rows upsert on
     * (employee, period, source='csv_import'); invalid ones come back skipped.
     */
    public function import(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $rows = $this->csvRows($request);

        $employeeIds = $this->workforceEmployeeMap(
            collect($rows)->pluck('data.employee_code')->filter()->unique()->values()->all()
        );

        $imported = 0;
        $skipped = [];
        $duplicates = 0;
        $seen = [];
        foreach ($rows as $row) {
            [$data, $error] = $this->validateWorkforceRow($row['data'], $employeeIds->get($row['data']['employee_code'] ?? null));

            if ($error !== null) {
                $skipped[] = ['line' => $row['line'], 'reason' => $error];

                continue;
            }

            // The same employee + period twice in one file: the first line stands.
            $key = $this->workforceRowKey($data);
            if (isset($seen[$key])) {
                $skipped[] = ['line' => $row['line'], 'reason' => 'Duplicate of line '.$seen[$key]];
                $duplicates++;

                continue;
            }
            $seen[$key] = $row['line'];

            $this->persistWorkforceRow($data, 'csv_import', $row['data']);
            $imported++;
        }

        return response()->json([
            'imported' => $imported,
            'skipped' => $skipped,
            'duplicates' => $duplicates,
        ]);
    }

    /**
     * The in-file dedup key on a validated row: the record the line claims to
     * be, before source gets attached to it.
     */
    private function workforceRowKey(array $data): string
    {
        return implode('|', [$data['employee_code'], $data['period_start'], $data['period_end']]);
    }

    /**
     * Read the uploaded CSV into [line, data] pairs (line numbers are the real
     * file lines, so line 2 is the first data row). Header order is flexible —
     * columns are matched by name; the required four must be present.
     *
     * @return array<int, array{line: int, data: array}>
     */
    private function csvRows(Request $request): array
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:4096',
        ]);

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        abort_if($handle === false, 422, 'The file could not be read.');

        try {
            $header = fgetcsv($handle);
            abort_if($header === false || $header === null, 422, 'The CSV has no header row.');

            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]); // strip UTF-8 BOM
            $header = array_map(fn ($h) => strtolower(trim((string) $h)), $header);

            $missing = array_diff(['employee_code', 'period_start', 'period_end', 'scheduled_days'], $header);
            abort_if($missing !== [], 422, 'The CSV is missing required columns: '.implode(', ', $missing).'. Expected: '.implode(',', self::CSV_COLUMNS).'.');

            $rows = [];
            $line = 1;
            while (($cols = fgetcsv($handle)) !== false) {
                $line++;
                if ($cols === [null] || $cols === []) {
                    continue; // blank line
                }

                $cols = array_pad(array_slice($cols, 0, count($header)), count($header), null);
                $rows[] = ['line' => $line, 'data' => array_combine($header, $cols)];
            }

            abort_if($rows === [], 422, 'The CSV has a header but no data rows.');

            return $rows;
        } finally {
            fclose($handle);
        }
    }
}
