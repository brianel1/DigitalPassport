<?php

namespace Tests\Feature;

use App\Models\JobListing;
use App\Services\JobCatalogue;
use App\Services\JobSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RemoteFeedSourcesTest extends TestCase
{
    use RefreshDatabase;

    private function fakeFeeds(): void
    {
        $long = str_repeat('Build Laravel and Vue features with SQL and Git. ', 6);
        Http::fake([
            'remoteok.com/api' => Http::response([
                ['legal' => 'notice'],
                ['id' => '11', 'position' => 'Laravel Developer', 'company' => 'Acme', 'location' => 'Worldwide', 'description' => "<p>$long</p>", 'url' => 'https://remoteok.com/remote-jobs/11', 'date' => '2026-12-01T00:00:00+00:00', 'tags' => ['php']],
                ['id' => '12', 'position' => 'Support Agent', 'company' => 'Acme', 'location' => 'US Only', 'description' => $long, 'url' => 'https://remoteok.com/remote-jobs/12'],
            ]),
            'jobicy.com/*' => Http::response(['jobs' => [
                ['id' => 21, 'jobTitle' => 'Data Analyst, APAC', 'companyName' => 'Databento', 'jobGeo' => 'China,  Hong Kong,  Japan,  Malaysia,  Singapore', 'jobType' => ['full-time'], 'jobDescription' => $long, 'url' => 'https://jobicy.com/jobs/21', 'pubDate' => '2026-12-02 10:00:00'],
                ['id' => 22, 'jobTitle' => 'Recruiter', 'companyName' => 'Other', 'jobGeo' => 'Australia', 'jobType' => ['full-time'], 'jobDescription' => $long, 'url' => 'https://jobicy.com/jobs/22'],
            ]]),
            'himalayas.app/*' => Http::response(['jobs' => [
                ['guid' => 'h-1', 'title' => 'Backend Engineer', 'companyName' => 'Remote Co', 'locationRestrictions' => [], 'employmentType' => 'Full Time', 'description' => $long, 'applicationLink' => 'https://himalayas.app/companies/remote-co/jobs/backend-engineer', 'pubDate' => 1796500000],
            ]]),
            'weworkremotely.com/*' => Http::response('<?xml version="1.0"?><rss><channel>'
                .'<item><title>Grafana Labs: Product Designer</title><region>Anywhere in the World</region><link>https://weworkremotely.com/remote-jobs/1</link><guid>https://weworkremotely.com/remote-jobs/1</guid><description><![CDATA['.$long.']]></description><pubDate>Mon, 30 Nov 2026 10:00:00 +0000</pubDate><category>Design</category></item>'
                .'<item><title>Grafana Labs: Marketing Manager | Spain | Remote</title><region>Anywhere in the World</region><link>https://weworkremotely.com/remote-jobs/2</link><guid>https://weworkremotely.com/remote-jobs/2</guid><description>x</description></item>'
                .'</channel></rss>'),
        ]);
    }

    public function test_remote_feeds_keep_only_roles_open_to_malaysia_asia_or_worldwide(): void
    {
        config()->set('services.remote_feeds.sources', ['remoteok', 'jobicy', 'himalayas', 'weworkremotely']);
        Http::preventStrayRequests();
        $this->fakeFeeds();
        Http::fake(['remotive.com/*' => Http::response(['jobs' => []])]);
        $results = app(JobSyncService::class)->sync();

        foreach (['remoteok', 'jobicy', 'himalayas', 'weworkremotely'] as $source) $this->assertSame(1, $results[$source]['saved'], $source);
        $this->assertDatabaseHas('job_listings', ['source' => 'remoteok', 'title' => 'Laravel Developer']);
        $this->assertDatabaseMissing('job_listings', ['title' => 'Support Agent']);
        $this->assertDatabaseMissing('job_listings', ['title' => 'Recruiter']);
        $this->assertDatabaseMissing('job_listings', ['title' => 'Marketing Manager | Spain | Remote']);
        $wwr = JobListing::where('source', 'weworkremotely')->first();
        $this->assertSame(['Grafana Labs', 'Product Designer'], [$wwr->company, $wwr->title]);
        $this->assertSame('Worldwide', JobListing::where('source', 'himalayas')->value('location'));
        $remote = JobListing::where('source', 'remoteok')->first();
        $this->assertContains('Laravel', $remote->required_skills);
        $this->assertSame(0, app(JobCatalogue::class)->localPriority($remote));
        $this->assertTrue(\App\Support\MalaysiaLocation::isRemote($remote->location, $remote->work_type, $remote->source));
    }

    public function test_careerjet_is_optional_and_uses_the_malaysia_locale(): void
    {
        Http::preventStrayRequests();
        config()->set('services.public_jobs.queries', ['developer']);
        Http::fake(['remotive.com/*' => Http::response(['jobs' => []])]);
        $results = app(JobSyncService::class)->sync();
        $this->assertSame('Provider is not configured.', $results['careerjet']['error']);

        config()->set('services.careerjet.key', 'test-key');
        Http::fake(['search.api.careerjet.net/*' => Http::response(['type' => 'JOBS', 'jobs' => [
            ['title' => 'PHP Developer', 'company' => 'Digi', 'date' => 'Wed, 02 Dec 2026 10:00:00 GMT', 'description' => 'Laravel and MySQL work', 'locations' => 'Kuala Lumpur', 'salary_type' => 'M', 'salary_currency_code' => 'MYR', 'salary_min' => 4000, 'salary_max' => 6000, 'url' => 'https://jobviewtrack.com/v2/abc'],
        ]])]);
        $results = app(JobSyncService::class)->sync('', 'Malaysia', 'careerjet');
        $this->assertSame(1, $results['careerjet']['saved']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'locale_code=en_MY') && str_contains($request->url(), 'user_ip=') && $request->hasHeader('Authorization', 'Basic '.base64_encode('test-key:')));
        $this->assertDatabaseHas('job_listings', ['source' => 'careerjet', 'title' => 'PHP Developer', 'salary_min' => 4000, 'salary_currency' => 'MYR']);
    }
}
