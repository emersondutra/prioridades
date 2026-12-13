<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TeamController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->teams()->get(['teams.id', 'teams.name'])->map(fn ($team): array => [
            'id' => $team->id,
            'name' => $team->name,
            'role' => $team->pivot->role,
        ])]);
    }

    public function addMember(Request $request, int $teamId, AuditLogger $audit): JsonResponse
    {
        if ($teamId !== (int) $request->attributes->get('team_id')) {
            return response()->json(['message' => 'A equipe do endereço não corresponde à equipe selecionada.'], 403);
        }

        $team = Team::findOrFail($teamId);
        $actorRole = $request->user()->teams()->whereKey($teamId)->firstOrFail()->pivot->role;
        if (! in_array($actorRole, ['owner', 'admin'], true)) {
            return response()->json(['message' => 'Somente administradores podem incluir membros.'], 403);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:12'],
            'role' => ['required', Rule::in($actorRole === 'owner' ? ['admin', 'member'] : ['member'])],
        ]);

        $user = DB::transaction(function () use ($team, $data, $request, $audit): User {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);
            $team->users()->attach($user, ['role' => $data['role']]);
            $audit->record($team->id, $request->user(), 'team_user', $user->id, 'created', [
                'after' => ['name' => $user->name, 'email' => $user->email, 'role' => $data['role']],
            ]);

            return $user;
        });

        return response()->json([
            'data' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $data['role']],
        ], 201);
    }
}

