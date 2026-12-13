<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Concessionaire;
use App\Models\Meeting;
use App\Models\PriorityStatus;
use App\Models\ProcessPriority;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PriorityController extends Controller
{
    private const FIELDS = [
        'process_number',
        'subject',
        'description',
        'responsible',
        'responsible_management',
        'responsible_collaborator',
        'impediments',
        'status_id',
        'justification',
        'due_date',
        'notes',
        'reporting_directorate_id',
    ];

    public function index(Request $request): JsonResponse
    {
        $priorities = $this->query($request)
            ->with(['status', 'directorate.advisors', 'concessionaires', 'meetings'])
            ->orderByRaw('due_date IS NULL')
            ->orderBy('due_date')
            ->paginate(25);

        return response()->json($priorities);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate($this->rules($request, creating: true));
        $teamId = $this->teamId($request);

        $priority = DB::transaction(function () use ($data, $request, $teamId, $audit): ProcessPriority {
            $attributes = Arr::only($data, self::FIELDS);
            $attributes['team_id'] = $teamId;
            $attributes['created_by_id'] = $request->user()->id;
            $priority = ProcessPriority::create($attributes);
            $priority->concessionaires()->sync($data['concessionaire_ids'] ?? []);
            $priority->meetings()->sync($data['meeting_ids'] ?? []);
            $after = Arr::except($priority->toArray(), ['team_id']);
            $after['concessionaire_ids'] = $priority->concessionaires()->pluck('concessionaires.id')->all();
            $after['meeting_ids'] = $priority->meetings()->pluck('meetings.id')->all();
            $audit->record($teamId, $request->user(), 'process_priority', $priority->id, 'created', [
                'after' => $after,
            ]);

            return $priority;
        });

        return response()->json([
            'data' => $this->query($request)->with(['status', 'directorate.advisors', 'concessionaires', 'meetings'])->findOrFail($priority->id),
        ], 201);
    }

    public function show(Request $request, int $priority): JsonResponse
    {
        return response()->json([
            'data' => $this->query($request)
                ->with(['status', 'directorate.advisors', 'concessionaires', 'meetings'])
                ->findOrFail($priority),
        ]);
    }

    public function update(Request $request, int $priority, AuditLogger $audit): JsonResponse
    {
        $record = $this->query($request)->findOrFail($priority);
        $data = $request->validate($this->rules($request, creating: false));
        $teamId = $this->teamId($request);

        DB::transaction(function () use ($record, $data, $request, $teamId, $audit): void {
            $attributes = Arr::only($data, self::FIELDS);
            $before = Arr::only($record->toArray(), array_keys($attributes));
            if (array_key_exists('concessionaire_ids', $data)) {
                $before['concessionaire_ids'] = $record->concessionaires()->pluck('concessionaires.id')->all();
            }
            if (array_key_exists('meeting_ids', $data)) {
                $before['meeting_ids'] = $record->meetings()->pluck('meetings.id')->all();
            }
            $record->fill($attributes);
            $record->save();
            if (array_key_exists('concessionaire_ids', $data)) {
                $record->concessionaires()->sync($data['concessionaire_ids']);
            }
            if (array_key_exists('meeting_ids', $data)) {
                $record->meetings()->sync($data['meeting_ids']);
            }
            $after = Arr::only($record->fresh()->toArray(), array_keys($attributes));
            if (array_key_exists('concessionaire_ids', $data)) {
                $after['concessionaire_ids'] = $record->concessionaires()->pluck('concessionaires.id')->all();
            }
            if (array_key_exists('meeting_ids', $data)) {
                $after['meeting_ids'] = $record->meetings()->pluck('meetings.id')->all();
            }
            $audit->record($teamId, $request->user(), 'process_priority', $record->id, 'updated', [
                'before' => $before,
                'after' => $after,
            ]);
        });

        return response()->json([
            'data' => $this->query($request)->with(['status', 'directorate.advisors', 'concessionaires', 'meetings'])->findOrFail($record->id),
        ]);
    }

    public function destroy(Request $request, int $priority, AuditLogger $audit): JsonResponse
    {
        $record = $this->query($request)->findOrFail($priority);
        $teamId = $this->teamId($request);
        $audit->record($teamId, $request->user(), 'process_priority', $record->id, 'deleted', [
            'before' => ['process_number' => $record->process_number, 'subject' => $record->subject],
        ]);
        $record->delete();

        return response()->json(['message' => 'Processo prioritário removido.']);
    }

    private function query(Request $request): Builder
    {
        return ProcessPriority::query()->where('team_id', $this->teamId($request));
    }

    private function teamId(Request $request): int
    {
        return (int) $request->attributes->get('team_id');
    }

    private function rules(Request $request, bool $creating): array
    {
        $teamId = $this->teamId($request);
        $required = $creating ? 'required' : 'sometimes';
        $processNumberRule = Rule::unique('priority_processes', 'process_number')->where('team_id', $teamId);
        $priorityId = $request->route('priority');
        if ($priorityId !== null) {
            $processNumberRule->ignore((int) $priorityId);
        }

        return [
            'process_number' => [$required, 'string', 'max:80', $processNumberRule],
            'subject' => [$required, 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'responsible' => ['sometimes', 'nullable', 'string', 'max:255'],
            'responsible_management' => ['sometimes', 'nullable', 'string', 'max:255'],
            'responsible_collaborator' => ['sometimes', 'nullable', 'string', 'max:255'],
            'impediments' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'status_id' => [
                $required,
                'integer',
                Rule::exists('priority_statuses', 'id')->where('team_id', $teamId),
            ],
            'justification' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'due_date' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'reporting_directorate_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('reporting_directorates', 'id')->where('team_id', $teamId),
            ],
            'concessionaire_ids' => ['sometimes', 'array', 'max:25'],
            'concessionaire_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('concessionaires', 'id')->where('team_id', $teamId),
            ],
            'meeting_ids' => ['sometimes', 'array', 'max:50'],
            'meeting_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('meetings', 'id')->where('team_id', $teamId),
            ],
        ];
    }
}

