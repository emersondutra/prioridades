<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Meeting;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MeetingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => Meeting::where('team_id', $this->teamId($request))
                ->with('priorities:id,process_number,subject')
                ->orderByDesc('meeting_at')
                ->paginate(25),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $teamId = $this->teamId($request);
        $data = $request->validate($this->rules($teamId, creating: true));

        $meeting = DB::transaction(function () use ($data, $teamId, $request, $audit): Meeting {
            $meeting = Meeting::create(Arr::only($data, [
                'type', 'meeting_at', 'title', 'agenda', 'status', 'notes',
            ]) + ['team_id' => $teamId]);
            $meeting->priorities()->sync($data['process_ids'] ?? []);
            $after = $meeting->only(['type', 'meeting_at', 'title', 'agenda', 'status', 'notes']);
            $after['process_ids'] = $meeting->priorities()->pluck('priority_processes.id')->all();
            $audit->record($teamId, $request->user(), 'meeting', $meeting->id, 'created', [
                'after' => $after,
            ]);

            return $meeting;
        });

        return response()->json([
            'data' => $meeting->load('priorities:id,process_number,subject'),
        ], 201);
    }

    public function show(Request $request, int $meeting): JsonResponse
    {
        return response()->json([
            'data' => Meeting::where('team_id', $this->teamId($request))
                ->with('priorities:id,process_number,subject')
                ->findOrFail($meeting),
        ]);
    }

    public function update(Request $request, int $meeting, AuditLogger $audit): JsonResponse
    {
        $teamId = $this->teamId($request);
        $record = Meeting::where('team_id', $teamId)->with('priorities')->findOrFail($meeting);
        $data = $request->validate($this->rules($teamId, creating: false));
        $before = $record->only(array_keys(Arr::except($data, ['process_ids'])));
        if (array_key_exists('process_ids', $data)) {
            $before['process_ids'] = $record->priorities->pluck('id')->all();
        }

        DB::transaction(function () use ($record, $data, $teamId, $request, $audit, $before): void {
            $record->fill(Arr::only($data, ['type', 'meeting_at', 'title', 'agenda', 'status', 'notes']))->save();
            if (array_key_exists('process_ids', $data)) {
                $record->priorities()->sync($data['process_ids']);
            }
            $after = $record->fresh()->only(array_keys(Arr::except($data, ['process_ids'])));
            if (array_key_exists('process_ids', $data)) {
                $after['process_ids'] = $record->priorities()->pluck('priority_processes.id')->all();
            }
            $audit->record($teamId, $request->user(), 'meeting', $record->id, 'updated', [
                'before' => $before,
                'after' => $after,
            ]);
        });

        return response()->json([
            'data' => $record->fresh()->load('priorities:id,process_number,subject'),
        ]);
    }

    public function destroy(Request $request, int $meeting, AuditLogger $audit): JsonResponse
    {
        $record = Meeting::where('team_id', $this->teamId($request))->findOrFail($meeting);
        $audit->record($record->team_id, $request->user(), 'meeting', $record->id, 'deleted', [
            'before' => $record->only(['type', 'meeting_at', 'title', 'status']),
        ]);
        $record->delete();

        return response()->json(['message' => 'Reunião removida.']);
    }

    private function rules(int $teamId, bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes|required';

        return [
            'type' => [$required, Rule::in(['publica', 'administrativa', 'eletronica'])],
            'meeting_at' => [$required, 'date'],
            'title' => [$required, 'string', 'max:255'],
            'agenda' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'status' => [$required, Rule::in(['agendada', 'realizada', 'cancelada'])],
            'notes' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'process_ids' => ['sometimes', 'array', 'max:100'],
            'process_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('priority_processes', 'id')->where('team_id', $teamId),
            ],
        ];
    }

    private function teamId(Request $request): int
    {
        return (int) $request->attributes->get('team_id');
    }
}

