<?php

namespace App\Http\Controllers;

use App\Services\AnalyticsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AdminAnalyticsController extends Controller
{
    public const SECTIONS = ['summary', 'evidence', 'skills', 'assessments', 'programmes', 'engagement'];

    public function show(Request $request, AnalyticsService $analytics): JsonResponse
    {
        [$days, $programme] = $this->filters($request);
        return response()->json($analytics->build($days, $programme));
    }

    /** A4 PDF of the same figures. Sections can be chosen; the summary is always first. */
    public function report(Request $request, AnalyticsService $analytics): Response
    {
        [$days, $programme] = $this->filters($request);
        $sections = array_values(array_intersect(self::SECTIONS, array_filter(explode(',', (string) $request->query('sections'))))) ?: self::SECTIONS;
        $data = $analytics->build($days, $programme);
        app(\App\Services\SystemEventLog::class)->record('export', 'completed', 'Analytics report exported.');

        return Pdf::loadView('reports.analytics', ['d' => $data, 'sections' => $sections, 'admin' => $request->user()->name, 'app' => config('app.name')])
            ->setPaper('a4')
            ->download('analytics-report-'.now('Asia/Kuala_Lumpur')->format('Y-m-d').'.pdf');
    }

    /** @return array{0: int, 1: string|null} */
    private function filters(Request $request): array
    {
        $validated = $request->validate(['days' => ['nullable', Rule::in(['0', '7', '30', '90', '365', 0, 7, 30, 90, 365])], 'programme' => ['nullable', 'string', 'max:100']]);
        return [(int) ($validated['days'] ?? 30), ($validated['programme'] ?? '') !== '' ? $validated['programme'] : null];
    }
}
