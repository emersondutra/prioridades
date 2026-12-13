<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $logs = AuditLog::where('team_id', $request->attributes->get('team_id'))
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->paginate(50);

        return response()->json($logs);
    }
}

