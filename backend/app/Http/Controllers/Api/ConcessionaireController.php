<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Concessionaire;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConcessionaireController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => Concessionaire::where('team_id', $this->teamId($request))
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $teamId = $this->teamId($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'acronym' => ['required', 'string', 'max:30'],
            'cnpj' => ['required', 'string', 'max:18'],
            'active' => ['sometimes', 'boolean'],
        ]);
        $data['cnpj'] = $this->normalizeCnpj($data['cnpj'], $teamId);

        $record = DB::transaction(function () use ($data, $teamId, $request, $audit): Concessionaire {
            $record = Concessionaire::create($data + ['team_id' => $teamId]);
            $audit->record($teamId, $request->user(), 'concessionaire', $record->id, 'created', [
                'after' => $record->only(['name', 'acronym', 'cnpj', 'active']),
            ]);

            return $record;
        });

        return response()->json(['data' => $record], 201);
    }

    public function update(Request $request, int $concessionaire, AuditLogger $audit): JsonResponse
    {
        $teamId = $this->teamId($request);
        $record = Concessionaire::where('team_id', $teamId)->findOrFail($concessionaire);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'acronym' => ['sometimes', 'required', 'string', 'max:30'],
            'cnpj' => ['sometimes', 'required', 'string', 'max:18'],
            'active' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('cnpj', $data)) {
            $data['cnpj'] = $this->normalizeCnpj($data['cnpj'], $teamId, $record->id);
        }

        $before = $record->only(array_keys($data));
        $record->update($data);
        $audit->record($teamId, $request->user(), 'concessionaire', $record->id, 'updated', [
            'before' => $before,
            'after' => $record->only(array_keys($data)),
        ]);

        return response()->json(['data' => $record->fresh()]);
    }

    public function destroy(Request $request, int $concessionaire, AuditLogger $audit): JsonResponse
    {
        $record = Concessionaire::where('team_id', $this->teamId($request))->findOrFail($concessionaire);
        if ($record->priorities()->exists()) {
            return response()->json([
                'message' => 'A concessionária está vinculada a processos. Desative-a para preservar o histórico.',
            ], 422);
        }

        $audit->record($record->team_id, $request->user(), 'concessionaire', $record->id, 'deleted', [
            'before' => $record->only(['name', 'acronym', 'cnpj']),
        ]);
        $record->delete();

        return response()->json(['message' => 'Concessionária removida.']);
    }

    private function normalizeCnpj(string $cnpj, int $teamId, ?int $ignoreId = null): string
    {
        $digits = preg_replace('/\D+/', '', $cnpj);
        if (! is_string($digits) || strlen($digits) !== 14) {
            throw ValidationException::withMessages(['cnpj' => ['Informe um CNPJ com 14 dígitos.']]);
        }

        $query = Concessionaire::where('team_id', $teamId)->where('cnpj', $digits);
        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages(['cnpj' => ['Este CNPJ já está cadastrado na equipe.']]);
        }

        return $digits;
    }

    private function teamId(Request $request): int
    {
        return (int) $request->attributes->get('team_id');
    }
}

