<?php

namespace App\Services\JobProviders;

use App\Contracts\JobProvider;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Public remote-job feeds that publish JSON/RSS for reuse without an API key. Each listing links back to the
 * source page. JobCatalogue keeps only roles open to Malaysia, Asia/APAC or worldwide applicants.
 */
class RemoteFeedJobProvider implements JobProvider
{
    use ExtractsJobSkills;

    public const FEEDS = ['remoteok', 'jobicy', 'himalayas', 'weworkremotely'];

    public function __construct(private readonly string $name) {}

    public function source(): string { return $this->name; }

    public function isConfigured(): bool { return in_array($this->name, config('services.remote_feeds.sources', []), true); }

    private function http(): PendingRequest
    {
        return Http::withHeaders(['User-Agent' => 'SkillsCareer/1.0 (public job listings)'])->connectTimeout(5)->timeout(20)->retry(2, 300, throw: false);
    }

    public function fetch(string $keywords, string $location): array
    {
        $rows = match ($this->name) {
            'remoteok' => $this->remoteOk(),
            'jobicy' => $this->jobicy(),
            'himalayas' => $this->himalayas($keywords),
            'weworkremotely' => $this->weWorkRemotely(),
            default => [],
        };
        $terms = array_values(array_filter(array_map(fn ($term) => Str::lower(trim($term)), explode(',', $keywords))));

        return collect($rows)
            ->filter(fn ($job) => filled($job['external_id']) && filled($job['title']) && filled($job['application_url']))
            ->filter(fn ($job) => ! $terms || collect($terms)->contains(fn ($term) => str_contains(Str::lower($job['title'].' '.implode(' ', $job['required_skills'])), $term)))
            ->unique('external_id')->take(400)->values()->all();
    }

    private function remoteOk(): array
    {
        $jobs = $this->http()->acceptJson()->get('https://remoteok.com/api')->throw()->json() ?? [];
        return collect($jobs)->filter(fn ($job) => is_array($job) && isset($job['id'], $job['position']))->map(fn (array $job) => $this->record(
            (string) $job['id'], $job['position'], $job['company'] ?? '', ($job['location'] ?? '') ?: 'Remote',
            null, $job['description'] ?? '', $job['url'] ?? '', $job['date'] ?? null, $job['tags'] ?? [],
        ))->all();
    }

    private function jobicy(): array
    {
        $jobs = $this->http()->acceptJson()->get('https://jobicy.com/api/v2/remote-jobs', ['count' => 100, 'geo' => 'apac'])->throw()->json('jobs', []);
        return collect($jobs)->map(fn (array $job) => $this->record(
            (string) ($job['id'] ?? ''), $job['jobTitle'] ?? '', $job['companyName'] ?? '', $job['jobGeo'] ?? 'Remote',
            is_array($job['jobType'] ?? null) ? ($job['jobType'][0] ?? null) : ($job['jobType'] ?? null),
            $job['jobDescription'] ?? $job['jobExcerpt'] ?? '', $job['url'] ?? '', $job['pubDate'] ?? null, [], $job['expiryDate'] ?? null,
        ))->all();
    }

    private function himalayas(string $keywords): array
    {
        $rows = [];
        foreach (range(1, 5) as $page) {
            $response = $this->http()->acceptJson()->get('https://himalayas.app/jobs/api/search', array_filter(['worldwide' => 'true', 'page' => $page, 'q' => $keywords ?: null]));
            if (! $response->successful()) {
                if (! $rows) $response->throw();
                break;
            }
            $jobs = $response->json('jobs', []);
            foreach ($jobs as $job) {
                $restrictions = array_filter((array) ($job['locationRestrictions'] ?? []));
                $rows[] = $this->record(
                    (string) ($job['guid'] ?? $job['applicationLink'] ?? ''), $job['title'] ?? '', $job['companyName'] ?? '',
                    $restrictions ? implode(', ', $restrictions) : 'Worldwide', $job['employmentType'] ?? null,
                    $job['description'] ?? $job['excerpt'] ?? '', $job['applicationLink'] ?? '',
                    isset($job['pubDate']) ? date('c', (int) $job['pubDate']) : null, $job['categories'] ?? [],
                    isset($job['expiryDate']) ? date('c', (int) $job['expiryDate']) : null,
                );
            }
            if (count($jobs) < 20) break;
            if (! app()->runningUnitTests()) usleep(300_000);
        }
        return $rows;
    }

    private function weWorkRemotely(): array
    {
        $body = $this->http()->accept('application/rss+xml')->get('https://weworkremotely.com/remote-jobs.rss')->throw()->body();
        $previous = libxml_use_internal_errors(true);
        $feed = simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors(); libxml_use_internal_errors($previous);
        if (! $feed) throw new RuntimeException('The We Work Remotely feed could not be read.');
        $rows = [];
        foreach ($feed->channel->item ?? [] as $item) {
            [$company, $title] = str_contains((string) $item->title, ': ') ? explode(': ', (string) $item->title, 2) : ['', (string) $item->title];
            $rows[] = $this->record((string) ($item->guid ?: $item->link), $title, $company, (string) ($item->region ?: 'Remote'),
                (string) ($item->type ?? '') ?: null, (string) $item->description, (string) $item->link, (string) $item->pubDate ?: null, [(string) $item->category]);
        }
        return $rows;
    }

    private function record(string $id, string $title, string $company, string $location, ?string $type, string $description, string $url, ?string $published, array $tags, ?string $expires = null): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('~<(?:br\b[^>]*|/(?:p|li|div|h[1-6]))>~i', ' ', $description)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $title = trim(html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $skills = array_values(array_unique([...$this->extractSkills($title.' '.$text.' '.implode(' ', $tags))]));
        return [
            'external_id' => Str::limit($id, 255, ''),
            'title' => Str::limit($title, 255, ''),
            'company' => Str::limit(trim(html_entity_decode($company, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: 'Company not listed', 255, ''),
            'location' => Str::limit($location, 255, ''),
            'work_type' => $type ? Str::lower(preg_replace('/[\s_]+/', '-', trim($type))) : 'remote',
            'description' => Str::limit($text, 4000),
            'required_skills' => $skills,
            'application_url' => $url,
            'published_at' => $published ? rescue(fn () => \Carbon\Carbon::parse($published)->toDateTimeString(), null, false) : null,
            'expires_at' => $expires ? rescue(fn () => \Carbon\Carbon::parse($expires)->toDateTimeString(), null, false) : null,
            'raw_payload' => ['collection_method' => 'public_feed', 'feed' => $this->name, 'requirements_complete' => strlen($text) > 200, 'description_scope' => 'full_listing'],
        ];
    }
}
