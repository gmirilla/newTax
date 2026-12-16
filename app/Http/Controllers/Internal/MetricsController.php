<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Services\PlatformMetricsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

class MetricsController extends Controller
{
    public function __construct(private readonly PlatformMetricsService $metrics) {}

    public function daily(Request $request): JsonResponse
    {
        if ($error = $this->invalid($request, ['date' => 'nullable|date_format:Y-m-d'])) {
            return $error;
        }

        return response()->json($this->metrics->daily($request->query('date')));
    }

    public function alerts(Request $request): JsonResponse
    {
        if ($error = $this->invalid($request, ['since' => 'nullable|date'])) {
            return $error;
        }

        $since = $request->query('since') ? Carbon::parse($request->query('since')) : now()->subHours(2);

        // Never look back more than 48 hours, however long the bot was away.
        return response()->json($this->metrics->alerts($since->max(now()->subHours(48))));
    }

    /** These routes have no session, so validation errors must come back as JSON. */
    private function invalid(Request $request, array $rules): ?JsonResponse
    {
        $validator = Validator::make($request->query(), $rules);

        return $validator->fails() ? response()->json(['errors' => $validator->errors()], 422) : null;
    }
}
