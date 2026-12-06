<?php

namespace App\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** One source of numbers for the admin analytics screen and its PDF report. All figures come from saved records. */
class AnalyticsService
{
    private const TZ = 'Asia/Kuala_Lumpur';

    /** @return array<string, mixed> */
    public function build(int $days = 30, ?string $programme = null): array
    {
        $allStudents = User::where('role', 'student')->get(['id', 'programme', 'is_active', 'plan', 'plan_renews_at', 'created_at']);
        $students = $programme ? $allStudents->where('programme', $programme)->values() : $allStudents;
        $ids = $students->pluck('id')->all();

        $to = now();
        $first = $students->min('created_at') ?? now()->subDays(30);
        $from = $days > 0 ? now(self::TZ)->subDays($days - 1)->startOfDay()->utc() : Carbon::parse($first)->timezone(self::TZ)->startOfDay()->utc();
        $span = max(1, (int) ceil(abs($from->diffInDays($to))));
        $prevFrom = $days > 0 ? $from->copy()->subDays($span) : null;

        // Evidence records (skills, projects, certificates) with one shape.
        $records = collect();
        foreach (['skill' => 'skills', 'project' => 'projects', 'certification' => 'certifications'] as $type => $table) {
            $columns = $type === 'skill' ? ['id', 'user_id', 'status', 'reviewed_at', 'created_at', 'name as label'] : ['id', 'user_id', 'status', 'reviewed_at', 'created_at', 'submitted_at', 'title as label'];
            foreach (DB::table($table)->whereIn('user_id', $ids)->get($columns) as $row) {
                $records->push(['type' => $type, 'user_id' => $row->user_id, 'status' => $row->status, 'label' => $row->label,
                    'submitted' => Carbon::parse($row->submitted_at ?? $row->created_at), 'reviewed' => $row->reviewed_at ? Carbon::parse($row->reviewed_at) : null]);
            }
        }
        $attempts = DB::table('assessment_attempts')->whereIn('user_id', $ids)->whereNotNull('submitted_at')->get(['id', 'user_id', 'assessment_id', 'percentage', 'passed', 'submitted_at', 'assessment_snapshot'])
            ->map(fn ($a) => ['id' => $a->id, 'user_id' => $a->user_id, 'assessment_id' => $a->assessment_id, 'percentage' => (float) $a->percentage, 'passed' => (bool) $a->passed, 'at' => Carbon::parse($a->submitted_at),
                'title' => json_decode($a->assessment_snapshot ?? '', true)['title'] ?? null]);
        $cvs = DB::table('generated_cvs')->whereIn('user_id', $ids)->get(['user_id', 'model_name', 'created_at'])->map(fn ($c) => ['user_id' => $c->user_id, 'model' => $c->model_name, 'at' => Carbon::parse($c->created_at)]);
        $runs = DB::table('job_recommendation_runs')->whereIn('user_id', $ids)->get(['id', 'user_id', 'model_name', 'created_at'])->map(fn ($r) => ['id' => $r->id, 'user_id' => $r->user_id, 'model' => $r->model_name, 'at' => Carbon::parse($r->created_at)]);
        $visits = DB::table('student_visits')->whereIn('user_id', $ids)->get(['user_id', 'created_at'])->map(fn ($v) => ['user_id' => $v->user_id, 'at' => Carbon::parse($v->created_at)]);
        $chats = DB::table('assistant_sessions')->whereIn('user_id', $ids)->get(['user_id', 'updated_at'])->map(fn ($v) => ['user_id' => $v->user_id, 'at' => Carbon::parse($v->updated_at)]);
        $aiUsage = DB::table('ai_usages')->whereIn('user_id', $ids)->get(['user_id', 'used_on', 'count'])->map(fn ($u) => ['user_id' => $u->user_id, 'at' => Carbon::parse($u->used_on, self::TZ)->utc(), 'count' => (int) $u->count]);

        $reviewed = $records->filter(fn ($r) => $r['reviewed'] && in_array($r['status'], ['verified', 'rejected'], true))->values();
        $in = fn (Collection $rows, string $key, Carbon $a, Carbon $b) => $rows->filter(fn ($row) => $row[$key] && $row[$key]->gte($a) && $row[$key]->lt($b))->values();
        $pct = fn (int|float $part, int|float $whole) => $whole > 0 ? round($part / $whole * 100, 1) : null;

        // ---- Headline numbers, each compared with the period before it ----
        $measure = function (Carbon $a, Carbon $b) use ($students, $records, $reviewed, $attempts, $cvs, $runs, $aiUsage, $in, $pct) {
            $rv = $in($reviewed, 'reviewed', $a, $b);
            $at = $in($attempts, 'at', $a, $b);
            return [
                'newStudents' => $students->filter(fn ($s) => $s->created_at->gte($a) && $s->created_at->lt($b))->count(),
                'submissions' => $in($records, 'submitted', $a, $b)->count(),
                'verificationRate' => $pct($rv->where('status', 'verified')->count(), $rv->count()),
                'reviewHours' => $rv->count() ? round($rv->avg(fn ($r) => abs($r['submitted']->diffInMinutes($r['reviewed'])) / 60), 1) : null,
                'passRate' => $pct($at->where('passed', true)->count(), $at->count()),
                'aiRequests' => $in($aiUsage, 'at', $a, $b)->sum('count'),
                'cvs' => $in($cvs, 'at', $a, $b)->count(),
                'jobSearches' => $in($runs, 'at', $a, $b)->count(),
            ];
        };
        $current = $measure($from, $to->copy()->addSecond());
        $previous = $prevFrom ? $measure($prevFrom, $from) : null;
        $kpi = function (string $key, string $label, string $unit, string $better, string $hint) use ($current, $previous) {
            $now = $current[$key]; $before = $previous[$key] ?? null;
            return ['key' => $key, 'label' => $label, 'value' => $now, 'unit' => $unit, 'previous' => $before, 'better' => $better, 'hint' => $hint,
                'change' => $now !== null && $before ? round(($now - $before) / $before * 100) : null];
        };
        $kpis = [
            $kpi('newStudents', 'New students', '', 'up', 'Accounts created in this period'),
            $kpi('submissions', 'Evidence submitted', '', 'up', 'Skills, projects and certificates sent for review'),
            $kpi('verificationRate', 'Verification rate', '%', 'up', 'Reviewed records that were verified'),
            $kpi('reviewHours', 'Review turnaround', 'h', 'down', 'Average time from submission to decision'),
            $kpi('passRate', 'Assessment pass rate', '%', 'up', 'Submitted attempts that passed'),
            $kpi('aiRequests', 'AI requests', '', 'up', 'Navi, CV tools and job matching'),
            $kpi('cvs', 'CVs created', '', 'up', 'Generated or uploaded CVs'),
            $kpi('jobSearches', 'Job searches', '', 'up', 'Job matching runs'),
        ];

        // ---- Trend buckets ----
        $unit = $span <= 31 ? 'day' : ($span <= 182 ? 'week' : 'month');
        $bucketOf = fn (Carbon $t) => $t->copy()->timezone(self::TZ)->startOf($unit)->toDateString();
        $series = ['registrations' => $students->map(fn ($s) => ['at' => $s->created_at]), 'submissions' => $records->map(fn ($r) => ['at' => $r['submitted']]),
            'reviews' => $reviewed->map(fn ($r) => ['at' => $r['reviewed']]), 'assessments' => $attempts, 'cvs' => $cvs, 'jobSearches' => $runs];
        $counts = [];
        foreach ($series as $name => $rows) foreach ($in(collect($rows)->values(), 'at', $from, $to->copy()->addSecond()) as $row) $counts[$name][$bucketOf($row['at'])] = ($counts[$name][$bucketOf($row['at'])] ?? 0) + 1;
        foreach ($in($aiUsage, 'at', $from, $to->copy()->addSecond()) as $row) $counts['aiRequests'][$bucketOf($row['at'])] = ($counts['aiRequests'][$bucketOf($row['at'])] ?? 0) + $row['count'];
        $trend = [];
        for ($cursor = $from->copy()->timezone(self::TZ)->startOf($unit), $end = $to->copy()->timezone(self::TZ); $cursor->lte($end) && count($trend) < 120; $cursor->add(1, $unit)) {
            $key = $cursor->toDateString();
            $trend[] = ['date' => $key, 'label' => $cursor->format($unit === 'month' ? 'M Y' : 'j M'),
                ...collect(['registrations', 'submissions', 'reviews', 'assessments', 'aiRequests', 'jobSearches', 'cvs'])->mapWithKeys(fn ($name) => [$name => $counts[$name][$key] ?? 0])->all()];
        }

        // ---- Student journey (all time for the selected students) ----
        $has = fn (Collection $rows) => $rows->pluck('user_id')->unique()->count();
        $funnel = [
            ['label' => 'Registered', 'value' => $students->count()],
            ['label' => 'Added a record', 'value' => $has($records)],
            ['label' => 'Has verified evidence', 'value' => $has($records->where('status', 'verified'))],
            ['label' => 'Passed an assessment', 'value' => $has($attempts->where('passed', true))],
            ['label' => 'Created a CV', 'value' => $has($cvs)],
            ['label' => 'Searched for jobs', 'value' => $has($runs)],
        ];

        // ---- Evidence and review queue ----
        $pending = $records->where('status', 'pending');
        $age = fn (array $r) => abs($r['submitted']->diffInDays(now()));
        $evidence = [
            'byType' => collect(['skill' => 'Skills', 'project' => 'Projects', 'certification' => 'Certificates'])->map(function ($label, $type) use ($records, $reviewed, $pct) {
                $rows = $records->where('type', $type); $done = $reviewed->where('type', $type);
                return ['type' => $type, 'label' => $label, 'pending' => $rows->where('status', 'pending')->count(), 'verified' => $rows->where('status', 'verified')->count(), 'rejected' => $rows->where('status', 'rejected')->count(),
                    'verifiedRate' => $pct($rows->where('status', 'verified')->count(), $rows->whereIn('status', ['verified', 'rejected'])->count()),
                    'turnaroundHours' => $done->count() ? round($done->avg(fn ($r) => abs($r['submitted']->diffInMinutes($r['reviewed'])) / 60), 1) : null];
            })->values()->all(),
            'backlog' => [
                ['label' => '0–2 days', 'value' => $pending->filter(fn ($r) => $age($r) < 3)->count()],
                ['label' => '3–7 days', 'value' => $pending->filter(fn ($r) => $age($r) >= 3 && $age($r) < 8)->count()],
                ['label' => '8–14 days', 'value' => $pending->filter(fn ($r) => $age($r) >= 8 && $age($r) < 15)->count()],
                ['label' => '15+ days', 'value' => $pending->filter(fn ($r) => $age($r) >= 15)->count()],
            ],
            'oldestPendingDays' => $pending->count() ? (int) $pending->max($age) : 0,
        ];

        // ---- Skills and market demand ----
        $skillRows = DB::table('skills')->whereIn('user_id', $ids)->get(['user_id', 'name', 'category', 'proficiency', 'status']);
        $norm = fn (string $name) => preg_replace('/\.js$/', '', Str::lower(trim($name)));
        $topSkills = $skillRows->groupBy(fn ($s) => $norm($s->name))->map(fn ($rows) => ['name' => $rows->first()->name, 'students' => $rows->pluck('user_id')->unique()->count(),
            'verified' => $rows->where('status', 'verified')->pluck('user_id')->unique()->count()])->sortByDesc('students')->take(10)->values()->all();
        $supply = $skillRows->where('status', 'verified')->groupBy(fn ($s) => $norm($s->name))->map(fn ($rows) => $rows->pluck('user_id')->unique()->count());
        $demandRaw = Cache::remember('analytics-skill-demand', 600, function () use ($norm) {
            $tally = []; $names = []; $total = 0;
            DB::table('job_listings')->where('fetched_at', '>=', now()->subDays(14))->select('id', 'required_skills')->orderBy('id')->chunk(1000, function ($rows) use (&$tally, &$names, &$total, $norm) {
                foreach ($rows as $row) { $total++; foreach (json_decode($row->required_skills ?? '[]', true) ?: [] as $skill) { $k = $norm((string) $skill); $tally[$k] = ($tally[$k] ?? 0) + 1; $names[$k] ??= $skill; } }
            });
            arsort($tally);
            return ['total' => $total, 'skills' => collect(array_slice($tally, 0, 12, true))->map(fn ($count, $k) => ['key' => $k, 'name' => $names[$k], 'listings' => $count])->values()->all()];
        });
        $demand = collect($demandRaw['skills'])->map(fn ($d) => [...$d, 'verifiedStudents' => (int) ($supply[$d['key']] ?? 0)])->all();
        $skills = [
            'top' => $topSkills,
            'categories' => $skillRows->groupBy('category')->map(fn ($rows, $cat) => ['label' => Str::headline((string) $cat), 'value' => $rows->count()])->sortByDesc('value')->values()->all(),
            'proficiency' => collect(['beginner', 'intermediate', 'advanced', 'expert'])->map(fn ($level) => ['label' => ucfirst($level), 'value' => $skillRows->where('proficiency', $level)->count()])->all(),
            'demand' => $demand, 'listingsScanned' => $demandRaw['total'],
        ];

        // ---- Assessments ----
        $periodAttempts = $in($attempts, 'at', $from, $to->copy()->addSecond());
        $questionStats = DB::table('assessment_answers as a')->join('assessment_attempts as t', 't.id', '=', 'a.attempt_id')->join('assessment_questions as q', 'q.id', '=', 'a.question_id')->join('assessments as s', 's.id', '=', 'q.assessment_id')
            ->whereIn('t.user_id', $ids)->groupBy('q.id', 'q.question', 's.title')->selectRaw('q.question, s.title, count(*) as answers, sum(a.is_correct) as correct')->get()
            ->map(fn ($q) => ['question' => Str::limit($q->question, 110), 'assessment' => $q->title, 'answers' => (int) $q->answers, 'correctRate' => round($q->correct / max(1, $q->answers) * 100)])
            ->sortBy('correctRate')->take(6)->values()->all();
        $assessments = [
            'byAssessment' => $attempts->groupBy(fn ($a) => $a['title'] ?? 'Assessment #'.$a['assessment_id'])->map(fn ($rows, $title) => ['title' => $title, 'attempts' => $rows->count(), 'students' => $rows->pluck('user_id')->unique()->count(),
                'passRate' => $pct($rows->where('passed', true)->count(), $rows->count()), 'averageScore' => round($rows->avg('percentage'), 1)])->sortByDesc('attempts')->values()->all(),
            'scoreBands' => collect([['0–39', 0, 40], ['40–59', 40, 60], ['60–79', 60, 80], ['80–100', 80, 101]])->map(fn ($b) => ['label' => $b[0], 'value' => $attempts->filter(fn ($a) => $a['percentage'] >= $b[1] && $a['percentage'] < $b[2])->count()])->all(),
            'hardestQuestions' => $questionStats, 'attemptsInPeriod' => $periodAttempts->count(),
        ];

        // ---- Programmes ----
        $programmes = $students->groupBy(fn ($s) => $s->programme ?: 'Not set')->map(function ($group, $name) use ($records, $attempts, $cvs, $pct) {
            $gids = $group->pluck('id'); $own = $records->whereIn('user_id', $gids); $att = $attempts->whereIn('user_id', $gids);
            return ['programme' => $name, 'students' => $group->count(), 'active' => $group->where('is_active', true)->count(),
                'verifiedPerStudent' => round($own->where('status', 'verified')->count() / max(1, $group->count()), 1),
                'withEvidenceRate' => $pct($own->where('status', 'verified')->pluck('user_id')->unique()->count(), $group->count()),
                'passRate' => $pct($att->where('passed', true)->count(), $att->count()), 'cvs' => $cvs->whereIn('user_id', $gids)->count()];
        })->sortByDesc('students')->values()->all();

        // ---- Engagement ----
        $activity = collect([$records->map(fn ($r) => ['user_id' => $r['user_id'], 'at' => $r['submitted']]), $attempts, $cvs, $runs, $visits, $chats])->flatMap(fn ($rows) => $in(collect($rows)->values(), 'at', $from, $to->copy()->addSecond()));
        $grid = array_fill(0, 7, array_fill(0, 8, 0));
        foreach ($activity as $row) { $local = $row['at']->copy()->timezone(self::TZ); $grid[$local->dayOfWeekIso - 1][intdiv($local->hour, 3)]++; }
        $activeStudents = $activity->pluck('user_id')->unique()->count();
        $engagement = ['heatmap' => $grid, 'days' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], 'blocks' => ['12am', '3am', '6am', '9am', '12pm', '3pm', '6pm', '9pm'],
            'activeStudents' => $activeStudents, 'totalStudents' => $students->count(), 'activeRate' => $pct($activeStudents, $students->count()), 'actions' => $activity->count(),
            'navChats' => $in($chats, 'at', $from, $to->copy()->addSecond())->count()];

        // ---- AI ----
        $aiEvents = DB::table('system_events')->where('kind', 'ai')->where('created_at', '>=', $from)->when($programme, fn ($q) => $q->whereIn('user_id', $ids))->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $isAi = fn (?string $model) => (bool) preg_match('/^(ollama|antigravity):/', (string) $model);
        $outputs = $in($cvs, 'at', $from, $to->copy()->addSecond())->concat($in($runs, 'at', $from, $to->copy()->addSecond()));
        $proIds = $students->filter(fn ($s) => $s->plan === 'pro' && (! $s->plan_renews_at || $s->plan_renews_at->isFuture()))->pluck('id');
        $usageNow = $in($aiUsage, 'at', $from, $to->copy()->addSecond());
        $ai = ['completed' => (int) ($aiEvents['completed'] ?? 0), 'failed' => (int) ($aiEvents['failed'] ?? 0), 'successRate' => $pct((int) ($aiEvents['completed'] ?? 0), (int) $aiEvents->sum()),
            'aiOutputs' => $outputs->filter(fn ($o) => $isAi($o['model']))->count(), 'fallbackOutputs' => $outputs->reject(fn ($o) => $isAi($o['model']))->count(),
            'engines' => $outputs->filter(fn ($o) => $isAi($o['model']))->groupBy('model')->map(fn ($rows, $model) => ['label' => $model, 'value' => $rows->count()])->sortByDesc('value')->values()->all(),
            'byPlan' => [['label' => 'Free', 'value' => $usageNow->whereNotIn('user_id', $proIds)->sum('count')], ['label' => 'Pro', 'value' => $usageNow->whereIn('user_id', $proIds)->sum('count')]]];

        // ---- Jobs and plans ----
        $feedback = DB::table('job_feedback')->whereIn('user_id', $ids)->where('updated_at', '>=', $from)->selectRaw('rating, count(*) as total')->groupBy('rating')->pluck('total', 'rating');
        $runIds = $in($runs, 'at', $from, $to->copy()->addSecond())->pluck('id');
        $jobs = ['sources' => DB::table('job_listings')->where('fetched_at', '>=', now()->subDays(14))->selectRaw('source, count(*) as total')->groupBy('source')->orderByDesc('total')->get()->map(fn ($r) => ['label' => Str::headline($r->source), 'value' => (int) $r->total])->all(),
            'relevant' => (int) ($feedback['relevant'] ?? 0), 'notRelevant' => (int) ($feedback['not_relevant'] ?? 0),
            'averageTopScore' => $runIds->isEmpty() ? null : (($avg = DB::table('job_matches')->whereIn('recommendation_run_id', $runIds)->where('rank', 1)->avg('match_score')) !== null ? round((float) $avg, 1) : null)];
        $planEvents = DB::table('subscription_events')->whereIn('user_id', $ids)->where('created_at', '>=', $from)->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type');
        $plans = ['pro' => $proIds->count(), 'free' => $students->count() - $proIds->count(), 'upgrades' => (int) ($planEvents['subscription.activated'] ?? 0), 'ended' => (int) ($planEvents['subscription.ended'] ?? 0)];

        $data = ['generatedAt' => now()->toISOString(), 'period' => ['days' => $days, 'from' => $from->toISOString(), 'to' => $to->toISOString(), 'unit' => $unit,
                'label' => $days > 0 ? "Last {$days} days" : 'All time', 'programme' => $programme, 'comparesWithPrevious' => $previous !== null],
            'filters' => ['programmes' => $allStudents->pluck('programme')->filter()->unique()->sort()->values()->all()],
            'kpis' => $kpis, 'trend' => $trend, 'funnel' => $funnel, 'evidence' => $evidence, 'skills' => $skills, 'assessments' => $assessments,
            'programmes' => $programmes, 'engagement' => $engagement, 'ai' => $ai, 'jobs' => $jobs, 'plans' => $plans];
        $data['insights'] = $this->insights($data);
        return $data;
    }

    /** Plain statements about what is going well and what needs attention, each backed by a number above. */
    private function insights(array $d): array
    {
        $good = []; $attention = [];
        $k = collect($d['kpis'])->keyBy('key');
        $add = function (array &$list, string $title, string $detail, string $area) { $list[] = compact('title', 'detail', 'area'); };

        $rate = $k['verificationRate']['value'];
        if ($rate !== null && $rate >= 70) $add($good, 'Most evidence is verified', "{$rate}% of reviewed records were verified in this period.", 'evidence');
        if ($rate !== null && $rate < 50) $add($attention, 'Many submissions are sent back', "Only {$rate}% of reviewed records were verified. Students may need clearer evidence guidance.", 'evidence');
        $hours = $k['reviewHours']['value'];
        if ($hours !== null && $hours <= 48) $add($good, 'Reviews are quick', "Decisions take {$hours} hours on average.", 'evidence');
        if ($hours !== null && $hours > 120) $add($attention, 'Reviews are slow', 'Decisions take '.round($hours / 24, 1).' days on average.', 'evidence');
        $late = collect($d['evidence']['backlog'])->slice(2)->sum('value');
        if ($late > 0) $add($attention, 'Submissions waiting over a week', "{$late} pending records are older than 7 days (oldest: {$d['evidence']['oldestPendingDays']} days).", 'evidence');

        $pass = $k['passRate']['value'];
        if ($pass !== null && $pass >= 70) $add($good, 'Assessments are passed', "{$pass}% of attempts passed in this period.", 'assessments');
        if ($pass !== null && $pass < 50) $add($attention, 'Low assessment pass rate', "Only {$pass}% of attempts passed in this period.", 'assessments');
        if ($hard = collect($d['assessments']['hardestQuestions'])->first(fn ($q) => $q['correctRate'] < 50 && $q['answers'] >= 2)) {
            $add($attention, 'A question most students miss', "\"{$hard['question']}\" is answered correctly {$hard['correctRate']}% of the time ({$hard['assessment']}).", 'assessments');
        }

        $gaps = collect($d['skills']['demand'])->where('verifiedStudents', 0)->take(3);
        if ($gaps->isNotEmpty()) $add($attention, 'Skills employers ask for that no student has verified', $gaps->map(fn ($g) => "{$g['name']} ({$g['listings']} listings)")->implode(', ').'.', 'skills');
        if ($covered = collect($d['skills']['demand'])->where('verifiedStudents', '>', 0)->first()) $add($good, 'Verified skills match market demand', "{$covered['name']} appears in {$covered['listings']} listings and {$covered['verifiedStudents']} student(s) have it verified.", 'skills');

        $f = collect($d['funnel'])->pluck('value', 'label');
        if ($f['Registered'] > 0) {
            $without = $f['Registered'] - $f['Has verified evidence'];
            if ($without > 0) $add($attention, 'Students without verified evidence', "{$without} of {$f['Registered']} students have no verified record yet.", 'overview');
            if ($f['Created a CV'] < $f['Has verified evidence']) $add($attention, 'Verified students without a CV', ($f['Has verified evidence'] - $f['Created a CV']).' student(s) have verified evidence but no CV.', 'overview');
        }
        $active = $d['engagement']['activeRate'];
        if ($active !== null && $active >= 60) $add($good, 'Students are active', "{$active}% of students used the workspace in this period.", 'engagement');
        if ($active !== null && $active < 30 && $d['engagement']['totalStudents'] > 0) $add($attention, 'Low activity', "Only {$active}% of students used the workspace in this period.", 'engagement');

        $ai = $d['ai'];
        if ($ai['successRate'] !== null && $ai['successRate'] >= 90) $add($good, 'AI is reliable', "{$ai['successRate']}% of AI requests completed.", 'engagement');
        if ($ai['successRate'] !== null && $ai['successRate'] < 80) $add($attention, 'AI requests are failing', "{$ai['failed']} of ".($ai['failed'] + $ai['completed']).' AI requests failed, so students received the fallback. Check AI settings.', 'engagement');
        if ($d['jobs']['notRelevant'] > $d['jobs']['relevant']) $add($attention, 'Job matches rated not relevant', "{$d['jobs']['notRelevant']} matches were marked not relevant against {$d['jobs']['relevant']} relevant.", 'engagement');
        if ($d['jobs']['relevant'] > 0 && $d['jobs']['relevant'] >= $d['jobs']['notRelevant']) $add($good, 'Job matches are useful', $d['jobs']['relevant']." match(es) marked relevant by students.", 'engagement');

        $ranked = collect($d['programmes'])->where('students', '>', 0)->filter(fn ($p) => $p['withEvidenceRate'] !== null);
        if ($ranked->count() > 1) {
            $best = $ranked->sortByDesc('withEvidenceRate')->first(); $worst = $ranked->sortBy('withEvidenceRate')->first();
            if ($best['withEvidenceRate'] > $worst['withEvidenceRate']) {
                $add($good, 'Strongest programme', "{$best['programme']}: {$best['withEvidenceRate']}% of students have verified evidence.", 'programmes');
                $add($attention, 'Programme needing support', "{$worst['programme']}: {$worst['withEvidenceRate']}% of students have verified evidence.", 'programmes');
            }
        }
        return ['good' => $good, 'attention' => $attention];
    }
}
