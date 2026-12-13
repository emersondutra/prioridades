<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PriorityStatus;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class StatusController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => PriorityStatus::where('team_id', $this->teamId($request))
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $this->requireAdmin($request);
        $teamId = $this->teamId($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'is_closed' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ]);
        $slug = Str::slug($data['name']);
        if ($slug === '') {
            return response()->json(['message' => 'Informe um nome que possa ser usado como situação.'], 422);
        }
        if (PriorityStatus::where('team_id', $teamId)->where('slug', $slug)->exists()) {
            return response()->json(['message' => 'Já existe uma situação com esse nome.'], 422);
        }

        $record = PriorityStatus::create([
            'team_id' => $teamId,
            'name' => $data['name'],
            'slug' => $slug,
            'is_closed' => $data['is_closed'] ?? false,
            'sort_order' => $data['sort_order'] ?? 0,
        ]);
        $audit->record($teamId, $request->user(), 'priority_status', $record->id, 'created', [
            'after' => $record->only(['name', 'is_closed', 'sort_order']),
        ]);

        return response()->json(['data' => $record], 201);
    }

    public function update(Request $request, int $status, AuditLogger $audit): JsonResponse
    {
        $this->requireAdmin($request);
        $teamId = $this->teamId($request);
        $record = PriorityStatus::where('team_id', $teamId)->findOrFail($status);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:80'],
            'is_closed' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ]);

        if (isset($data['name'])) {
            $slug = Str::slug($data['name']);
            if ($slug === '' || PriorityStatus::where('team_id', $teamId)->where('slug', $slug)->where('id', '!=', $record->id)->exists()) {
                return response()->json(['message' => 'O nome da situação é inválido ou já está em uso.'], 422);
            }
            $data['slug'] = $slug;
        }

        $before = $record->only(array_keys($data));
        $record->update($data);
        $audit->record($teamId, $request->user(), 'priority_status', $record->id, 'updated', [
            'before' => $before,
            'after' => $record->only(array_keys($data)),
        ]);

        return response()->json(['data' => $record->fresh()]);
    }

    public function destroy(Request $request, int $status, AuditLogger $audit): JsonResponse
    {
        $this->requireAdmin($request);
        $record = PriorityStatus::where('team_id', $this->teamId($request))->findOrFail($status);
        if ($record->priorities()->exists()) {
            return response()->json(['message' => 'A situação está em uso por processos. Altere os processos antes de removê-la.'], 422);
        }

        $audit->record($record->team_id, $request->user(), 'priority_status', $record->id, 'deleted', [
            'before' => $record->only(['name', 'is_closed']),
        ]);
        $record->delete();

        return response()->json(['message' => 'Situação removida.']);
    }

    private function teamId(Request $request): int
    {
        return (int) $request->attributes->get('team_id');
    }

    private function requireAdmin(Request $request): void
    {
        $role = $request->user()->teams()->whereKey($this->teamId($request))->firstOrFail()->pivot->role;
        abort_unless(in_array($role, ['owner', 'admin'], true), 403, 'Somente administradores podem alterar as situações.');
    }

}

