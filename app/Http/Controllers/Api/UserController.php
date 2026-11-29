<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ApiPresenter;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $search = trim($validated['search'] ?? '');
        $perPage = (int) ($validated['per_page'] ?? 15);

        $users = User::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate($perPage);

        return response()->json([
            'data' => ApiPresenter::paginated($users, fn (User $user) => ApiPresenter::user($user)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'email_verified' => ['nullable', 'boolean'],
            'role' => ['nullable', Rule::in(['admin', 'scholarship', 'user'])],
        ]);

        $user = User::create([
            'name' => trim($validated['name']),
            'email' => filled($validated['email'] ?? null) ? trim($validated['email']) : null,
            'password' => $validated['password'],
            'email_verified_at' => ($validated['email_verified'] ?? false) ? now() : null,
            'role' => $validated['role'] ?? 'user',
        ]);

        return response()->json([
            'message' => 'Usuario creado correctamente.',
            'data' => ApiPresenter::user($user),
        ], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'email_verified' => ['nullable', 'boolean'],
        ]);

        $data = [
            'name' => trim($validated['name']),
            'email' => filled($validated['email'] ?? null) ? trim($validated['email']) : null,
            'email_verified_at' => ($validated['email_verified'] ?? false) ? ($user->email_verified_at ?? now()) : null,
        ];

        if (filled($validated['password'] ?? null)) {
            $data['password'] = $validated['password'];
        }

        $user->update($data);

        if (filled($validated['password'] ?? null) && (int) $request->user()->id !== (int) $user->id) {
            $user->apiTokens()->delete();
        }

        return response()->json([
            'message' => 'Usuario actualizado correctamente.',
            'data' => ApiPresenter::user($user->fresh()),
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ((int) $request->user()->id === (int) $user->id) {
            throw ValidationException::withMessages([
                'user' => 'No puedes eliminar tu propio usuario.',
            ]);
        }

        try {
            DB::transaction(function () use ($user) {
                $user->apiTokens()->delete();
                $user->delete();
            });
        } catch (QueryException) {
            return response()->json([
                'message' => 'No se puede eliminar el usuario porque tiene información asociada.',
            ], 422);
        }

        return response()->json(['message' => 'Usuario eliminado correctamente.']);
    }

    public function impersonate(Request $request, User $user): JsonResponse
    {
        $current = $request->user();

        if ((int) $current->id === (int) $user->id) {
            throw ValidationException::withMessages([
                'user' => 'No puedes personificar tu propio usuario.',
            ]);
        }

        $token = $user->createApiToken('impersonation');

        return response()->json([
            'message' => "Ahora estás viendo el sistema como {$user->name}.",
            'data' => [
                'token' => $token,
                'user' => ApiPresenter::user($user->load('scholarship')),
                'impersonator' => [
                    'id' => $current->id,
                    'name' => $current->name,
                ],
            ],
        ]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();

        if (!Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'La contraseña actual es incorrecta.',
            ]);
        }

        $user->update(['password' => $validated['password']]);

        return response()->json(['message' => 'Contraseña actualizada correctamente.']);
    }
}
