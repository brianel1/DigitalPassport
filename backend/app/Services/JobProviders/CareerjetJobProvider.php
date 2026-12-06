<?php

namespace App\Services\JobProviders;

use App\Contracts\JobProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Careerjet publisher API (Malaysia locale). Requires a free publisher API key in CAREERJET_API_KEY. */
class CareerjetJobProvider implements JobProvider
{
    use ExtractsJobSkills;

    public function source(): string { return 'careerjet'; }

    public function isConfigured(): bool { return filled(config('services.careerjet.key')); }

    public function fetch(string $keywords, string $location): array
    {
        if (! $this->isConfigured()) return [];
        $queries = array_values(array_filter(array_map('trim', explode(',', $keywords)))) ?: config('services.public_jobs.queries', ['software']);
        $request = app()->runningInConsole() ? null : request();
        $jobs = [];
        foreach (array_slice($queries, 0, 12) as $query) {
            $response = Http::acceptJson()->withBasicAuth(config('services.careerjet.key'), '')->connectTimeout(5)->timeout(20)->retry(2, 300, throw: false)
                ->get('https://search.api.careerjet.net/v4/query', [
                    'locale_code' => 'en_MY', 'keywords' => $query, 'page_size' => 100, 'sort' => 'date', 'fragment_size' => 500,
                    // The API requires the IP/agent of whoever triggered the request (the administrator for a manual refresh).
                    'user_ip' => $request?->ip() ?? config('services.careerjet.user_ip', '127.0.0.1'),
                    'user_agent' => $request?->userAgent() ?: 'SkillsCareer/1.0 (scheduled job sync)',
                ]);
            if (! $response->successful()) {
                if (! $jobs) $response->throw();
                break;
            }
            foreach ($response->json('jobs', []) as $job) {
                if (empty($job['url']) || empty($job['title'])) continue;
                $description = trim(preg_replace('/\s+/u', ' ', strip_tags($job['description'] ?? '')));
                $monthly = ($job['salary_type'] ?? '') === 'M' && strtoupper($job['salary_currency_code'] ?? '') === 'MYR' && ($job['salary_min'] ?? 0) > 0;
                $id = sha1(Str::lower(($job['title'] ?? '').'|'.($job['company'] ?? '').'|'.($job['locations'] ?? '')));
                $jobs[$id] = [
                    'external_id' => $id,
                    'title' => Str::limit($job['title'], 255, ''),
                    'company' => Str::limit(($job['company'] ?? '') ?: 'Company not listed', 255, ''),
                    'location' => Str::limit(($job['locations'] ?? '') ?: 'Malaysia', 255, ''),
                    'work_type' => null,
                    'description' => $description ?: 'Open the job listing to view the full description.',
                    'required_skills' => $this->extractSkills($job['title'].' '.$description),
                    'application_url' => $job['url'],
                    'salary_min' => $monthly ? (float) $job['salary_min'] : null,
                    'salary_max' => $monthly ? (float) ($job['salary_max'] ?? $job['salary_min']) : null,
                    'salary_currency' => $monthly ? 'MYR' : null,
                    'published_at' => isset($job['date']) ? rescue(fn () => \Carbon\Carbon::parse($job['date'])->toDateTimeString(), null, false) : null,
                    'raw_payload' => ['collection_method' => 'partner_api', 'requirements_complete' => false, 'description_scope' => 'listing_summary', 'country' => 'MY'],
                ];
            }
            if (! app()->runningUnitTests()) usleep(300_000);
        }
        return array_values($jobs);
    }
}
