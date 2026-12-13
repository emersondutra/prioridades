<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ReportingDirectorate;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DirectorateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => ReportingDirectorate::where('team_id', $this->teamId($request))
                ->with('advisors:id,reporting_directorate_id,name')
                ->orderBy('acronym')
                ->get(),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $teamId = $this->teamId($request);
        $data = $request->validate($this->rules($teamId));

        $directorate = DB::transaction(function () use ($data, $teamId, $request, $audit): ReportingDirectorate {
            $directorate = ReportingDirectorate::create([
                'team_id' => $teamId,
                'acronym' => $data['acronym'],
                'name' => $data['name'],
            ]);
            $directorate->advisors()->createMany(
                collect($data['advisors'] ?? [])->map(fn (string $name): array => ['name' => trim($name)])->all()
            );
            $audit->record($teamId, $request->user(), 'reporting_directorate', $directorate->id, 'created', [
                'after' => $this->auditData($directorate),
            ]);

            return $directorate;
        });

        return response()->json([
            'data' => $directorate->load('advisors:id,reporting_directorate_id,name'),
        ], 201);
    }

    public function update(Request $request, int $directorate, AuditLogger $audit): JsonResponse
    {
        $teamId = $this->teamId($request);
        $record = ReportingDirectorate::where('team_id', $teamId)->with('advisors')->findOrFail($directorate);
        $data = $request->validate($this->rules($teamId, creating: false, ignoreId: $record->id));
        $before = $this->auditData($record);

        DB::transaction(function () use ($record, $data, $teamId, $request, $audit, $before): void {
            $record->fill(collect($data)->only(['acronym', 'name'])->all())->save();
            if (array_key_exists('advisors', $data)) {
                $record->advisors()->delete();
                $record->advisors()->createMany(
                    collect($data['advisors'])->map(fn (string $name): array => ['name' => trim($name)])->all()
                );
            }
            $audit->record($teamId, $request->user(), 'reporting_directorate', $record->id, 'updated', [
                'before' => $before,
                'after' => $this->auditData($record->fresh('advisors')),
            ]);
        });

        return response()->json([
            'data' => $record->fresh('advisors:id,reporting_directorate_id,name'),
        ]);
    }

    public function destroy(Request $request, int $directorate, AuditLogger $audit): JsonResponse
    {
        $record = ReportingDirectorate::where('team_id', $this->teamId($request))
            ->with('advisors')
            ->findOrFail($directorate);
        if ($record->priorities()->exists()) {
            return response()->json([
                'message' => 'A diretoria está vinculada a processos. Remova os vínculos antes de excluí-la.',
            ], 422);
        }

        $audit->record($record->team_id, $request->user(), 'reporting_directorate', $record->id, 'deleted', [
            'before' => $this->auditData($record),
        ]);
        $record->delete();

        return response()->json(['message' => 'Diretoria relatora removida.']);
    }

    private function rules(int $teamId, bool $creating = true, ?int $ignoreId = null): array
    {
        $required = $creating ? 'required' : 'sometimes|required';
        $acronymRule = Rule::unique('reporting_directorates', 'acronym')->where('team_id', $teamId);
        if ($ignoreId !== null) {
            $acronymRule->ignore($ignoreId);
        }

        return [
            'acronym' => [
                $required,
                'string',
                'max:30',
                $acronymRule,
            ],
            'name' => [$required, 'string', 'max:255'],
            'advisors' => ['sometimes', 'array', 'max:100'],
            'advisors.*' => ['required', 'string', 'max:255', 'distinct'],
        ];
    }

    private function auditData(ReportingDirectorate $record): array
    {
        return [
            'acronym' => $record->acronym,
            'name' => $record->name,
            'advisors' => $record->advisors->pluck('name')->all(),
        ];
    }

    private function teamId(Request $request): int
    {
        return (int) $request->attributes->get('team_id');
    }
}

