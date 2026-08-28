<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        // Public registration is always Employee. Admins are promoted by an
        // existing Admin through the employees module — accepting a role here
        // would let anyone self-register as Admin.
        $user->assignRole('Employee');

        $token = $user->createToken('api')->plainTextToken;

        $this->logAuthEvent($user, 'registered', 'success', 'Registered as Employee');

        return response()->json([
            'user' => new UserResource($user),
            'token' => $token,
        ], 201);
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        // Eager-load roles and permissions to avoid N+1 queries
        // Each extra query is ~200ms round trip to Supabase Singapore
        $user = User::where('email', $validated['email'])
            ->with(['roles.permissions', 'permissions'])
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            $this->logAuthEvent(null, 'failed_login', 'failure', 'Invalid credentials for '.$validated['email'], [
                'email' => $validated['email'],
            ]);

            return response()->json(['message' => 'The provided credentials are incorrect.'], 401);
        }

        $token = $user->createToken('api')->plainTextToken;

        $this->logAuthEvent($user, 'login', 'success', 'Logged in');

        return response()->json([
            'user' => new UserResource($user),
            'token' => $token,
        ]);
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        $user->currentAccessToken()->delete();

        $this->logAuthEvent($user, 'logout', 'success', 'Logged out');

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function refresh(Request $request)
    {
        $user = $request->user();
        $user->currentAccessToken()->delete();
        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'user' => new UserResource($user),
            'token' => $token,
        ]);
    }

    public function profile(Request $request)
    {
        return new UserResource($request->user());
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|string|email|max:255|unique:users,email,' . $user->id,
        ]);

        $user->update($validated);

        return new UserResource($user->fresh());
    }

    public function changePassword(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        return response()->json(['message' => 'Password changed successfully.']);
    }

    private function logAuthEvent(?User $user, string $action, string $status, string $description, array $metadata = []): void
    {
        AuditLog::create([
            'user_id' => $user?->id,
            'action' => $action,
            'entity_type' => 'auth',
            'entity_id' => $user?->id,
            'old_values' => null,
            'new_values' => null,
            'ip_address' => request()?->ip() ?? AuditContext::getIp(),
            'user_agent' => request()?->userAgent() ?? AuditContext::getUserAgent(),
            'status' => $status,
            'method' => request()?->method() ?? 'POST',
            'description' => $description,
            'metadata' => $metadata,
        ]);
    }
}
