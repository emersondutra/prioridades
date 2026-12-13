<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTeamMembership
{
    public function handle(Request $request, Closure $next): Response
    {
        $teamId = filter_var($request->header('X-Team-Id'), FILTER_VALIDATE_INT);
        $user = $request->user();

        if (! $teamId || ! $user?->teams()->whereKey($teamId)->exists()) {
            return response()->json(['message' => 'Equipe inválida ou sem acesso.'], 403);
        }

        $request->attributes->set('team_id', $teamId);

        return $next($request);
    }
}

