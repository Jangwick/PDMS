<?php

namespace App\Http\Controllers;

use App\Models\Kpi;
use App\Models\KpiMeasurement;
use Illuminate\Http\Request;

class KpiController extends Controller
{
    public function index(Request $request)
    {
        $query = Kpi::with(['department', 'measurements']);

        if ($request->has('department_id')) {
            $query->where('department_id', $request->input('department_id'));
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->input('is_active'));
        }

        return response()->json($query->paginate(20));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'department_id' => 'nullable|exists:departments,id',
            'target_value' => 'required|numeric|min:0',
            'unit' => 'nullable|string|max:50',
            'frequency' => 'nullable|string|max:50',
        ]);

        $validated['is_active'] = true;

        $kpi = Kpi::create($validated);

        return response()->json($kpi->load('department'), 201);
    }

    public function show(Kpi $kpi)
    {
        return response()->json($kpi->load(['department', 'measurements.employee']));
    }

    public function update(Request $request, Kpi $kpi)
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'department_id' => 'nullable|exists:departments,id',
            'target_value' => 'sometimes|numeric|min:0',
            'unit' => 'nullable|string|max:50',
            'frequency' => 'nullable|string|max:50',
            'is_active' => 'sometimes|boolean',
        ]);

        $kpi->update($validated);

        return response()->json($kpi->load(['department', 'measurements.employee']));
    }

    public function destroy(Kpi $kpi)
    {
        $kpi->delete();

        return response()->json(['message' => 'KPI deleted successfully.']);
    }

    public function addMeasurement(Request $request, Kpi $kpi)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'measured_value' => 'required|numeric|min:0',
            'measured_at' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        $validated['kpi_id'] = $kpi->id;

        $measurement = KpiMeasurement::create($validated);

        return response()->json($measurement->load('employee'), 201);
    }
}
