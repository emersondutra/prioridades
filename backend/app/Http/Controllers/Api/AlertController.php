<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AlertNotification;
use App\Models\AlertPreference;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlertController extends Controller
{
    public function preferences(Request $request): JsonResponse
    {
        $preference = AlertPreference::firstOrCreate([
            'team_id' => $this->teamId($request),
            'user_id' => $request->user()->id,
        ]);

        return response()->json(['data' => $preference]);
    }

    public function updatePreferences(Request $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'lead_days' => ['required', 'integer', 'min:0', 'max:90'],
            'frequency_hours' => ['required', 'integer', 'min:1', 'max:168'],
        ]);
        $identity = [
            'team_id' => $this->teamId($request),
            'user_id' => $request->user()->id,
        ];
        $preference = AlertPreference::firstOrNew($identity);
        $before = $preference->exists ? $preference->only(['enabled', 'lead_days', 'frequency_hours']) : [];
        $preference->fill($data)->save();
        $audit->record($this->teamId($request), $request->user(), 'alert_preference', $preference->id, 'updated', [
            'before' => $before,
            'after' => $preference->only(['enabled', 'lead_days', 'frequency_hours']),
        ]);

        return response()->json(['data' => $preference]);
    }

    public function unread(Request $request): JsonResponse
    {
        $alerts = AlertNotification::where('team_id', $this->teamId($request))
            ->where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->whereHas('priority', function ($query): void {
                $query->whereColumn('priority_processes.due_date', 'alert_notifications.due_date')
                    ->whereHas('status', fn ($statusQuery) => $statusQuery->where('is_closed', false));
            })
            ->with('priority:id,process_number,subject,due_date')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return response()->json(['data' => $alerts]);
    }

    public function markRead(Request $request, int $alert): JsonResponse
    {
        $record = AlertNotification::where('team_id', $this->teamId($request))
            ->where('user_id', $request->user()->id)
            ->findOrFail($alert);
        $record->update(['read_at' => now()]);

        return response()->json(['message' => 'Aviso marcado como lido.']);
    }

    private function teamId(Request $request): int
    {
        return (int) $request->attributes->get('team_id');
    }
}

