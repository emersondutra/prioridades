<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\WsseiUnavailable;
use App\Http\Controllers\Controller;
use App\Services\WsseiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProcessSearchController extends Controller
{
    public function __invoke(Request $request, WsseiClient $wssei): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:150'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'start' => ['sometimes', 'integer', 'min:0'],
        ]);

        try {
            return response()->json([
                'data' => $wssei->search($data['q'], $data['limit'] ?? 20, $data['start'] ?? 0),
            ]);
        } catch (WsseiUnavailable $exception) {
            report($exception);

            return response()->json(['message' => $exception->getMessage()], 503);
        }
    }
}

