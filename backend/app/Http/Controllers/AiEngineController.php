<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\SuccessionPosition;
use App\Services\AiEngineService;
use Illuminate\Http\Request;

class AiEngineController extends Controller
{
    public function analyze(Request $request, Employee $employee)
    {
        $this->requireAdminOrOwner($request, $employee->id);

        $service = app(AiEngineService::class);

        return response()->json($service->analyze($employee));
    }

    public function successor(Request $request, Employee $employee, SuccessionPosition $successionPosition)
    {
        $this->requireManagerOrHigher($request);

        $service = app(AiEngineService::class);

        return response()->json($service->successorMatch($employee, $successionPosition->id));
    }
}
