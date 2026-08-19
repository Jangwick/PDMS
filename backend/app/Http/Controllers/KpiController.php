<?php

namespace App\Http\Controllers;

use App\Models\Kpi;
use App\Models\KpiMeasurement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class KpiController extends Controller
{
    public function index(Request $request)
    {
        $baseQuery = Kpi::query();
        $listQuery = clone $baseQuery;

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->where(function (Builder $query) use ($search) {
                $query->whereRaw('LOWER(name) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$search]);
            });
        }

        if ($request->filled('department_id')) {
            $listQuery->where('department_id', $request->integer('department_id'));
        }

        if ($request->filled('is_active')) {
            $listQuery->where('is_active', $request->boolean('is_active'));
        }

        if ($request->filled('frequency')) {
            $listQuery->where('frequency', $request->input('frequency'));
        }

        $summary = $this->summary($baseQuery);
        $perPage = min(max((int) $request->input('per_page', 12), 1), 100);
        $kpis = $listQuery
            ->with(['department', 'latestMeasurement.employee.user'])
            ->withCount('measurements')
            ->latest()
            ->paginate($perPage);

        return response()->json([
            ...$kpis->toArray(),
            'summary' => $summary,
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'department_id' => 'nullable|exists:departments,id',
            'target_value' => 'required|numeric|min:0',
            'unit' => 'nullable|string|max:50',
            'frequency' => 'required|string|in:daily,weekly,monthly,quarterly,yearly',
        ]);

        $validated['is_active'] = true;
        $kpi = Kpi::create($validated);

        return response()->json($kpi->load('department'), 201);
    }

    public function show(Kpi $kpi)
    {
        return response()->json($kpi->load([
            'department',
            'measurements' => fn ($query) => $query->with('employee.user')->latest('measured_at'),
        ]));
    }

    public function update(Request $request, Kpi $kpi)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'department_id' => 'nullable|exists:departments,id',
            'target_value' => 'sometimes|required|numeric|min:0',
            'unit' => 'nullable|string|max:50',
            'frequency' => 'sometimes|required|string|in:daily,weekly,monthly,quarterly,yearly',
            'is_active' => 'sometimes|boolean',
        ]);

        $kpi->update($validated);

        return response()->json($kpi->load(['department', 'latestMeasurement.employee.user']));
    }

    public function destroy(Request $request, Kpi $kpi)
    {
        $this->requireManagerOrHigher($request);
        $kpi->delete();

        return response()->json(['message' => 'KPI deleted successfully.']);
    }

    public function addMeasurement(Request $request, Kpi $kpi)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'measured_value' => 'required|numeric|min:0',
            'measured_at' => 'required|date',
            'notes' => 'nullable|string|max:2000',
        ]);

        $validated['kpi_id'] = $kpi->id;
        $measurement = KpiMeasurement::create($validated);

        return response()->json($measurement->load('employee.user'), 201);
    }

    private function summary(Builder $query): array
    {
        return [
            'total' => (clone $query)->count(),
            'active' => (clone $query)->where('is_active', true)->count(),
            'inactive' => (clone $query)->where('is_active', false)->count(),
            'measured' => (clone $query)->has('measurements')->count(),
        ];
    }
}
