<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiScholar
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$user->scholarship) {
            return new JsonResponse([
                'message' => 'No tienes un perfil de becado asociado.',
            ], 403);
        }

        return $next($request);
    }
}
