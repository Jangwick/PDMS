<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Employee;
use App\Models\WorkforceRecord;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

/**
 * One row of workforce figures, whether it arrives in the HR2 JSON body or on
 * a CSV line. Both ingest paths validate every row on its own — one bad row
 * must not sink the rest of the batch — and share the same field rules so the
 * API and the import accept exactly the same data.
 */
trait ValidatesWorkforceRows
{
    /** employee_code → employees.id for the submitted codes. Archived employees can't be resolved. */
    private function workforceEmployeeMap(array $codes): Collection
    {
        return Employee::whereIn('employee_code', $codes)->pluck('id', 'employee_code');
    }

    /**
     * Validate and normalize one submitted row.
     *
     * Cross-checks kept deliberately conservative: days_present can't exceed
     * the scheduled days, an unexcused absence is by definition part of
     * days_absent, and the period must not end before it starts. leave_days is
     * not checked against days_absent because HR2 counts leave separately.
     *
     * @return array{0: ?array, 1: ?string} [normalized data for workforce_records, rejection reason]
     */
    private function validateWorkforceRow(array $row, ?int $employeeId): array
    {
        // Trim strings and treat empty CSV cells as missing values.
        $clean = [];
        foreach ($row as $key => $value) {
            if (is_string($value)) {
                $value = trim($value);
            }
            $clean[$key] = $value === '' ? null : $value;
        }

        // Optional counters all default to 0 (their column defaults). Filling
        // them before validation keeps the lte:field comparisons well-defined.
        foreach (['days_present', 'days_absent', 'late_count', 'total_late_minutes', 'overtime_hours', 'leave_days', 'unexcused_absences', 'disciplinary_actions'] as $optional) {
            $clean[$optional] ??= 0;
        }

        $validator = Validator::make($clean, [
            'employee_code' => 'required|string|max:50',
            'period_start' => 'required|date_format:Y-m-d',
            'period_end' => 'required|date_format:Y-m-d|after_or_equal:period_start',
            'scheduled_days' => 'required|integer|min:0|max:366',
            'days_present' => 'integer|min:0|lte:scheduled_days',
            'days_absent' => 'integer|min:0|lte:scheduled_days',
            'late_count' => 'integer|min:0',
            'total_late_minutes' => 'integer|min:0',
            'overtime_hours' => 'numeric|min:0|max:744',
            'leave_days' => 'integer|min:0|lte:scheduled_days',
            'unexcused_absences' => 'integer|min:0|lte:days_absent',
            'disciplinary_actions' => 'integer|min:0',
            'external_ref' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return [null, $validator->errors()->first()];
        }

        if ($employeeId === null) {
            return [null, "Unknown employee_code '{$clean['employee_code']}'."];
        }

        $data = $validator->validated();
        $data['employee_id'] = $employeeId;
        foreach (['scheduled_days', 'days_present', 'days_absent', 'late_count', 'total_late_minutes', 'leave_days', 'unexcused_absences', 'disciplinary_actions'] as $int) {
            $data[$int] = (int) $data[$int];
        }
        $data['overtime_hours'] = (float) $data['overtime_hours'];
        $data['attendance_rate'] = round($data['days_present'] / max($data['scheduled_days'], 1) * 100, 2);

        return [$data, null];
    }

    /**
     * Validate and upsert a JSON batch row by row; one bad row never sinks the rest.
     *
     * @return array{0: int, 1: array<int, array{row: int, reason: string}>} [accepted, rejected]
     */
    private function ingestWorkforceRecords(array $records, string $source): array
    {
        $employeeIds = $this->workforceEmployeeMap(
            collect($records)->map(fn ($row) => is_array($row) ? ($row['employee_code'] ?? null) : null)->filter()->unique()->values()->all()
        );

        $accepted = 0;
        $rejected = [];
        foreach (array_values($records) as $i => $row) {
            if (! is_array($row)) {
                $rejected[] = ['row' => $i, 'reason' => 'Row must be an object.'];

                continue;
            }

            [$data, $error] = $this->validateWorkforceRow($row, $employeeIds->get($row['employee_code'] ?? null));

            if ($error !== null) {
                $rejected[] = ['row' => $i, 'reason' => $error];

                continue;
            }

            $this->persistWorkforceRow($data, $source, $row);
            $accepted++;
        }

        return [$accepted, $rejected];
    }

    /**
     * Upsert on the (employee, period, source) dedup key. The lookup dates go
     * in as Carbon so they bind as 'Y-m-d 00:00:00' — the format the date cast
     * actually stores — otherwise SQLite misses the row, inserts a second one
     * and hits the unique index.
     */
    private function persistWorkforceRow(array $data, string $source, array $raw): WorkforceRecord
    {
        return WorkforceRecord::updateOrCreate(
            [
                'employee_id' => $data['employee_id'],
                'period_start' => Carbon::parse($data['period_start']),
                'period_end' => Carbon::parse($data['period_end']),
                'source' => $source,
            ],
            [
                ...$data,
                'source' => $source,
                'received_at' => now(),
                'raw' => $raw,
            ]
        );
    }
}
