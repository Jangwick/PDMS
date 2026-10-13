<?php

namespace App\Http\Controllers;

use App\Models\IntegrationClient;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Admin management of external systems that push data into PDMS (HR2 first).
 * A client gets a bearer token once at creation — only its sha256 hash is
 * stored. Deactivation keeps the row for audit; revoking means creating a
 * fresh client.
 */
class IntegrationClientController extends Controller
{
    public function index(Request $request)
    {
        $this->requireManagerOrHigher($request);

        // token_hash is hidden on the model, so the serialized list is safe.
        return response()->json(IntegrationClient::orderBy('name')->get());
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'system_code' => 'required|string|max:50|alpha_dash|unique:integration_clients,system_code',
            'abilities' => 'nullable|array',
            'abilities.*' => 'string|max:50',
            'is_active' => 'nullable|boolean',
        ]);

        $token = 'pdms_'.Str::random(48);

        $client = IntegrationClient::create([
            'name' => $validated['name'],
            'system_code' => $validated['system_code'],
            'token_hash' => hash('sha256', $token),
            'abilities' => $validated['abilities'] ?? ['workforce:write'],
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json([
            'client' => $client,
            'token' => $token,
            'notice' => 'Store this token now — it is shown once and cannot be recovered or shown again.',
        ], 201);
    }

    /**
     * Toggle a client on/off (and adjust its abilities). There is no destroy:
     * a deactivated row stays for audit, a new client gets a fresh token.
     */
    public function update(Request $request, IntegrationClient $integrationClient)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'is_active' => 'required|boolean',
            'abilities' => 'nullable|array',
            'abilities.*' => 'string|max:50',
        ]);

        if (array_key_exists('abilities', $validated) && $validated['abilities'] === null) {
            unset($validated['abilities']);
        }

        $integrationClient->update($validated);

        return response()->json($integrationClient);
    }
}
