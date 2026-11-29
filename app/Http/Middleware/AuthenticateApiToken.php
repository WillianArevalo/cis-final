<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        $bearer = $request->bearerToken();

        if (!$bearer) {
            return $this->unauthorized('Debes iniciar sesión para continuar.');
        }

        $token = ApiToken::with('user')
            ->where('token_hash', hash('sha256', $bearer))
            ->first();

        if (!$token || !$token->user) {
            return $this->unauthorized('Tu sesión no es válida. Inicia sesión nuevamente.');
        }

        if ($token->isExpired()) {
            $token->delete();

            return $this->unauthorized('Tu sesión expiró. Inicia sesión nuevamente.');
        }

        if ($ability !== null && !$token->can($ability)) {
            return new JsonResponse([
                'message' => 'No tienes permiso para realizar esta acción.',
            ], 403);
        }

        Auth::setUser($token->user);

        $request->attributes->set('api_token', $token);

        if (!$token->last_used_at || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        return $next($request);
    }

    private function unauthorized(string $message): JsonResponse
    {
        return new JsonResponse(['message' => $message], 401);
    }
}
