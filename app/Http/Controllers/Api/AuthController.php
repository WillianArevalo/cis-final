<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\Scholarship;
use App\Models\User;
use App\Support\ApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $identifier = trim($validated['identifier']);
        $isEmail = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false;
        $user = $isEmail
            ? User::where('email', $identifier)->first()
            : User::where('name', $identifier)->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'identifier' => 'Las credenciales proporcionadas son incorrectas.',
            ]);
        }

        if (!$isEmail) {
            if (filled($user->email)) {
                throw ValidationException::withMessages([
                    'identifier' => 'Debes iniciar sesión con tu correo.',
                ]);
            }

            $token = $user->createApiToken(
                $validated['device_name'] ?? 'mobile',
                ['update-email'],
                1
            );

            return response()->json([
                'message' => 'Agrega tu correo para continuar.',
                'data' => [
                    'token' => $token,
                    'requires_email_update' => true,
                    'user' => ApiPresenter::user($user->load('scholarship')),
                ],
            ]);
        }

        $token = $user->createApiToken($validated['device_name'] ?? 'mobile');

        return response()->json([
            'message' => 'Bienvenido de nuevo.',
            'data' => [
                'token' => $token,
                'requires_email_update' => false,
                'user' => ApiPresenter::user($user->load('scholarship')),
            ],
        ]);
    }

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'institution' => ['required', 'string', 'max:255'],
            'study_level' => ['nullable', 'string', 'max:255'],
            'academic_level' => ['nullable', 'string', 'max:255'],
            'community_id' => ['required', 'exists:communities,id'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $user = DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => trim($validated['name']),
                'email' => trim($validated['email']),
                'password' => $validated['password'],
                'role' => 'scholarship',
            ]);

            Scholarship::create([
                'name' => trim($validated['name']),
                'institution' => $validated['institution'],
                'academic_level' => $validated['academic_level'] ?: null,
                'study_level' => $validated['study_level'] ?: null,
                'community_id' => (int) $validated['community_id'],
                'type' => 'new_entry',
                'user_id' => $user->id,
            ]);

            return $user;
        });

        $token = $user->createApiToken($validated['device_name'] ?? 'mobile');

        return response()->json([
            'message' => 'Tu cuenta fue creada correctamente.',
            'data' => [
                'token' => $token,
                'requires_email_update' => false,
                'user' => ApiPresenter::user($user->load('scholarship')),
            ],
        ], 201);
    }

    public function updateEmail(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        ]);

        $user = $request->user();
        $user->email = trim($validated['email']);
        $user->save();

        $currentToken = $request->attributes->get('api_token');
        if ($currentToken) {
            $currentToken->delete();
        }

        $token = $user->createApiToken('mobile');

        return response()->json([
            'message' => 'Correo actualizado correctamente.',
            'data' => [
                'token' => $token,
                'requires_email_update' => false,
                'user' => ApiPresenter::user($user->fresh()->load('scholarship')),
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['scholarship.community', 'scholarship.project']);
        $token = $request->attributes->get('api_token');

        return response()->json([
            'data' => [
                'user' => ApiPresenter::user($user),
                'abilities' => $token?->abilities() ?? ['*'],
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->attributes->get('api_token');
        $token?->delete();

        return response()->json(['message' => 'Sesión cerrada correctamente.']);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $status = Password::sendResetLink(['email' => $validated['email']]);

        if ($status === Password::RESET_THROTTLED) {
            return response()->json([
                'message' => 'Espera un momento antes de solicitar otro enlace.',
            ], 429);
        }

        return response()->json([
            'message' => 'Si el correo está registrado, enviaremos un enlace para cambiar tu contraseña.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $status = Password::reset(
            [
                'email' => $validated['email'],
                'password' => $validated['password'],
                'password_confirmation' => $validated['password_confirmation'],
                'token' => $validated['token'],
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                $user->revokeAllApiTokens();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'password' => [$this->passwordStatusMessage($status)],
            ]);
        }

        return response()->json([
            'message' => 'Contraseña actualizada. Ya puedes iniciar sesión.',
        ]);
    }

    public function publicMeta(): JsonResponse
    {
        return response()->json([
            'data' => [
                'communities' => Community::orderBy('name')->get()
                    ->map(fn (Community $community) => ApiPresenter::community($community))
                    ->values()
                    ->all(),
                'institutions' => self::institutions(),
                'study_levels' => self::studyLevels(),
                'academic_levels' => self::academicLevels(),
            ],
        ]);
    }

    private function passwordStatusMessage(string $status): string
    {
        return match ($status) {
            Password::INVALID_TOKEN => 'El enlace de restablecimiento no es válido o ya expiró.',
            Password::INVALID_USER => 'No encontramos una cuenta con ese correo.',
            Password::RESET_THROTTLED => 'Espera un momento antes de intentar de nuevo.',
            default => 'No se pudo restablecer la contraseña. Intenta de nuevo.',
        };
    }

    public static function institutions(): array
    {
        return [
            'Centro Escolar Catón San Juan Mesas',
            'Instituto Católico San Pablo Apostol',
            'Instituto Nacional de San Pablo Tacachico',
        ];
    }

    public static function studyLevels(): array
    {
        return [
            'Educación básica',
            'Bachillerato General',
            'Bachillerato Vocacional',
            'Técnico Universitario u otro',
            'Universidad',
        ];
    }

    public static function academicLevels(): array
    {
        return [
            '6to grado',
            '7mo grado',
            '8vo grado',
            '9no grado',
            '1er año',
            '2do año',
            '3er año',
        ];
    }
}
