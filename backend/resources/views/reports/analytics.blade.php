<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Analytics report</title>
    <style>
        @page { margin: 96px 34px 52px 34px; }
        body { color: #17243b; font-family: DejaVu Sans, sans-serif; font-size: 9.5px; line-height: 1.45; margin: 0; }
        .page-header { position: fixed; top: -74px; left: 0; right: 0; height: 52px; background: #162745; color: #fff; padding: 11px 16px 0 16px; }
        .page-header .brand { font-size: 13px; font-weight: bold; }
        .page-header .meta { color: #bac9db; font-size: 8.5px; margin-top: 3px; }
        .page-footer { position: fixed; bottom: -34px; left: 0; right: 0; height: 20px; border-top: 1px solid #d5dcea; color: #5b6b82; font-size: 8px; padding-top: 6px; }
        .pagenum:before { content: counter(page); }
        table { border-collapse: collapse; width: 100%; table-layout: fixed; }
        td, th { vertical-align: top; word-wrap: break-word; overflow-wrap: break-word; }
        h1 { font-size: 19px; margin: 0 0 3px 0; color: #162745; }
        h2 { font-size: 13px; margin: 20px 0 8px 0; padding-bottom: 5px; border-bottom: 2px solid #3557dc; color: #162745; page-break-after: avoid; }
        h3 { font-size: 10.5px; margin: 0 0 6px 0; color: #162745; page-break-after: avoid; }
        .muted { color: #5b6b82; }
        .small { font-size: 8.5px; }
        .block { page-break-inside: avoid; margin-bottom: 12px; }
        .card { border: 1px solid #d5dcea; background: #fff; padding: 9px 10px; }
        .kpi td { padding: 0 6px 6px 0; }
        .kpi .card { height: 64px; }
        .kpi .label { color: #5b6b82; font-size: 8px; text-transform: uppercase; letter-spacing: .6px; }
        .kpi .value { font-size: 17px; font-weight: bold; color: #162745; margin-top: 3px; }
        .up { color: #137449; } .down { color: #b82f3d; } .flat { color: #5b6b82; }
        .data th { background: #eef2fb; color: #162745; font-size: 8.5px; text-align: left; padding: 5px 6px; border-bottom: 1px solid #d5dcea; }
        .data td { padding: 5px 6px; border-bottom: 1px solid #e6ebf4; }
        .data tr { page-break-inside: avoid; }
        .num { text-align: right; }
        .track { background: #e6ebf4; height: 7px; width: 100%; }
        .fill { height: 7px; background: #3557dc; }
        .fill.teal { background: #0f766e; } .fill.amber { background: #c98a1b; } .fill.red { background: #b82f3d; }
        .note { border-left: 3px solid #0f766e; background: #e8f5ed; padding: 6px 8px; margin-bottom: 5px; page-break-inside: avoid; }
        .note.warn { border-left-color: #c98a1b; background: #fff3db; }
        .note strong { display: block; color: #162745; }
        .cols td { padding-right: 10px; }
        .cols td.last { padding-right: 0; }
        .chart td { vertical-align: bottom; padding: 0 1px; text-align: center; }
        .chart .bar { background: #3557dc; width: 100%; }
        .chart .tick { font-size: 6.5px; color: #5b6b82; padding-top: 2px; }
        .heat td { padding: 1px; }
        .heat .cell { height: 15px; text-align: center; font-size: 7.5px; line-height: 15px; }
        .heat th { font-size: 7.5px; color: #5b6b82; font-weight: normal; padding: 1px; }
    </style>
</head>
<body>
@php
    $fmt = fn ($value, $unit = '') => $value === null ? '—' : (is_float($value) && floor($value) != $value ? number_format($value, 1) : number_format($value)).$unit;
    $bar = function ($value, $max, $tone = '') { $w = $max > 0 ? max(0, min(100, round($value / $max * 100))) : 0; return '<div class="track"><div class="fill '.$tone.'" style="width: '.$w.'%"></div></div>'; };
    $generated = \Carbon\Carbon::parse($d['generatedAt'])->timezone('Asia/Kuala_Lumpur');
    $from = \Carbon\Carbon::parse($d['period']['from'])->timezone('Asia/Kuala_Lumpur');
    $to = \Carbon\Carbon::parse($d['period']['to'])->timezone('Asia/Kuala_Lumpur');
    $has = fn ($section) => in_array($section, $sections, true);
@endphp

<div class="page-header">
    <div class="brand">{{ $app }} · Analytics report</div>
    <div class="meta">{{ $d['period']['label'] }} ({{ $from->format('j M Y') }} – {{ $to->format('j M Y') }}) · {{ $d['period']['programme'] ?: 'All programmes' }}</div>
</div>
<div class="page-footer">
    <table><tr><td>Generated {{ $generated->format('j M Y, g:i A') }} by {{ $admin }} · Figures from saved records.</td><td style="width: 60px; text-align: right;">Page <span class="pagenum"></span></td></tr></table>
</div>

@if ($has('summary'))
    <div class="block">
        <h1>Summary</h1>
        <p class="muted" style="margin: 0 0 10px 0;">{{ $d['period']['comparesWithPrevious'] ? 'Changes compare this period with the same number of days before it.' : 'All-time figures; no earlier period to compare with.' }}</p>
        <table class="kpi">
            @foreach (array_chunk($d['kpis'], 4) as $row)
                <tr>
                    @foreach ($row as $k)
                        @php
                            $good = $k['change'] === null || $k['change'] == 0 ? 'flat' : ((($k['change'] > 0) === ($k['better'] === 'up')) ? 'up' : 'down');
                        @endphp
                        <td style="width: 25%;"><div class="card">
                            <div class="label">{{ $k['label'] }}</div>
                            <div class="value">{{ $fmt($k['value'], $k['unit']) }}</div>
                            <div class="small {{ $good }}">{{ $k['change'] === null ? 'No earlier data' : ($k['change'] > 0 ? '+' : '').$k['change'].'% vs previous' }}</div>
                        </div></td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    </div>

    <div class="block">
        <table class="cols"><tr>
            <td style="width: 50%;">
                <h3>What is going well</h3>
                @forelse ($d['insights']['good'] as $item)
                    <div class="note"><strong>{{ $item['title'] }}</strong>{{ $item['detail'] }}</div>
                @empty
                    <p class="muted">Not enough activity in this period to highlight a strength.</p>
                @endforelse
            </td>
            <td class="last" style="width: 50%;">
                <h3>What needs attention</h3>
                @forelse ($d['insights']['attention'] as $item)
                    <div class="note warn"><strong>{{ $item['title'] }}</strong>{{ $item['detail'] }}</div>
                @empty
                    <p class="muted">Nothing needs attention in this period.</p>
                @endforelse
            </td>
        </tr></table>
    </div>

    <div class="block">
        <h3>Student journey (all students in this selection)</h3>
        @php $top = max(1, $d['funnel'][0]['value']); @endphp
        <table class="data">
            <tr><th style="width: 32%;">Stage</th><th style="width: 12%;" class="num">Students</th><th style="width: 12%;" class="num">Of registered</th><th>Share</th></tr>
            @foreach ($d['funnel'] as $step)
                <tr><td>{{ $step['label'] }}</td><td class="num">{{ $step['value'] }}</td><td class="num">{{ round($step['value'] / $top * 100) }}%</td><td style="padding-top: 8px;">{!! $bar($step['value'], $top, 'teal') !!}</td></tr>
            @endforeach
        </table>
    </div>

    @php
        $points = array_slice($d['trend'], -31);
        $totals = array_map(fn ($p) => $p['registrations'] + $p['submissions'] + $p['reviews'] + $p['assessments'] + $p['jobSearches'] + $p['cvs'], $points);
        $peak = max(1, max($totals ?: [0]));
        $every = max(1, (int) ceil(count($points) / 10));
    @endphp
    <div class="block">
        <h3>Activity per {{ $d['period']['unit'] }} (registrations, submissions, reviews, assessments, CVs and job searches)</h3>
        <table class="chart"><tr>
            @foreach ($points as $i => $p)
                <td><div class="small muted">{{ $totals[$i] ?: '' }}</div><div class="bar" style="height: {{ max(1, round($totals[$i] / $peak * 70)) }}px;"></div></td>
            @endforeach
        </tr><tr>
            @foreach ($points as $i => $p)
                <td class="tick">{{ $i % $every === 0 ? $p['label'] : '' }}</td>
            @endforeach
        </tr></table>
    </div>
@endif

@if ($has('evidence'))
    <div class="block">
        <h2>Evidence and reviews</h2>
        <table class="data">
            <tr><th style="width: 22%;">Record type</th><th class="num">Pending</th><th class="num">Verified</th><th class="num">Needs update</th><th class="num">Verified rate</th><th class="num">Avg. turnaround</th></tr>
            @foreach ($d['evidence']['byType'] as $row)
                <tr><td>{{ $row['label'] }}</td><td class="num">{{ $row['pending'] }}</td><td class="num">{{ $row['verified'] }}</td><td class="num">{{ $row['rejected'] }}</td><td class="num">{{ $fmt($row['verifiedRate'], '%') }}</td><td class="num">{{ $fmt($row['turnaroundHours'], ' h') }}</td></tr>
            @endforeach
        </table>
    </div>
    <div class="block">
        <h3>Pending records by waiting time (oldest: {{ $d['evidence']['oldestPendingDays'] }} days)</h3>
        @php $maxBacklog = max(1, max(array_column($d['evidence']['backlog'], 'value'))); @endphp
        <table class="data">
            @foreach ($d['evidence']['backlog'] as $i => $row)
                <tr><td style="width: 22%;">{{ $row['label'] }}</td><td style="width: 10%;" class="num">{{ $row['value'] }}</td><td style="padding-top: 8px;">{!! $bar($row['value'], $maxBacklog, $i >= 2 ? 'red' : 'amber') !!}</td></tr>
            @endforeach
        </table>
    </div>
@endif

@if ($has('skills'))
    <div class="block">
        <h2>Skills and market demand</h2>
        <h3>Most requested skills in current job listings compared with verified students</h3>
        <p class="muted small" style="margin: 0 0 6px 0;">{{ number_format($d['skills']['listingsScanned']) }} listings collected in the last 14 days. A skill with 0 verified students is a gap.</p>
        @php $maxDemand = max(1, max(array_column($d['skills']['demand'], 'listings') ?: [0])); @endphp
        <table class="data">
            <tr><th style="width: 26%;">Skill</th><th style="width: 12%;" class="num">Listings</th><th>Demand</th><th style="width: 18%;" class="num">Verified students</th></tr>
            @forelse ($d['skills']['demand'] as $row)
                <tr><td>{{ $row['name'] }}</td><td class="num">{{ number_format($row['listings']) }}</td><td style="padding-top: 8px;">{!! $bar($row['listings'], $maxDemand) !!}</td><td class="num {{ $row['verifiedStudents'] ? 'up' : 'down' }}">{{ $row['verifiedStudents'] ?: '0 — gap' }}</td></tr>
            @empty
                <tr><td colspan="4" class="muted">No job listings have been collected yet.</td></tr>
            @endforelse
        </table>
    </div>
    <div class="block">
        <h3>Skills students record most</h3>
        <table class="data">
            <tr><th style="width: 40%;">Skill</th><th class="num">Students</th><th class="num">Verified</th><th class="num">Verified share</th></tr>
            @forelse ($d['skills']['top'] as $row)
                <tr><td>{{ $row['name'] }}</td><td class="num">{{ $row['students'] }}</td><td class="num">{{ $row['verified'] }}</td><td class="num">{{ round($row['verified'] / max(1, $row['students']) * 100) }}%</td></tr>
            @empty
                <tr><td colspan="4" class="muted">No skills have been recorded yet.</td></tr>
            @endforelse
        </table>
    </div>
@endif

@if ($has('assessments'))
    <div class="block">
        <h2>Assessments</h2>
        <table class="data">
            <tr><th style="width: 40%;">Assessment</th><th class="num">Attempts</th><th class="num">Students</th><th class="num">Pass rate</th><th class="num">Average score</th></tr>
            @forelse ($d['assessments']['byAssessment'] as $row)
                <tr><td>{{ $row['title'] }}</td><td class="num">{{ $row['attempts'] }}</td><td class="num">{{ $row['students'] }}</td><td class="num">{{ $fmt($row['passRate'], '%') }}</td><td class="num">{{ $fmt($row['averageScore'], '%') }}</td></tr>
            @empty
                <tr><td colspan="5" class="muted">No assessment has been attempted yet.</td></tr>
            @endforelse
        </table>
    </div>
    @if ($d['assessments']['hardestQuestions'])
        <div class="block">
            <h3>Questions answered correctly least often</h3>
            <table class="data">
                <tr><th style="width: 52%;">Question</th><th style="width: 24%;">Assessment</th><th class="num">Answers</th><th class="num">Correct</th></tr>
                @foreach ($d['assessments']['hardestQuestions'] as $row)
                    <tr><td>{{ $row['question'] }}</td><td>{{ $row['assessment'] }}</td><td class="num">{{ $row['answers'] }}</td><td class="num {{ $row['correctRate'] < 50 ? 'down' : '' }}">{{ $row['correctRate'] }}%</td></tr>
                @endforeach
            </table>
        </div>
    @endif
@endif

@if ($has('programmes'))
    <div class="block">
        <h2>Programmes</h2>
        <table class="data">
            <tr><th style="width: 36%;">Programme</th><th class="num">Students</th><th class="num">Active</th><th class="num">With verified evidence</th><th class="num">Verified records / student</th><th class="num">Pass rate</th><th class="num">CVs</th></tr>
            @forelse ($d['programmes'] as $row)
                <tr><td>{{ $row['programme'] }}</td><td class="num">{{ $row['students'] }}</td><td class="num">{{ $row['active'] }}</td><td class="num">{{ $fmt($row['withEvidenceRate'], '%') }}</td><td class="num">{{ $fmt($row['verifiedPerStudent']) }}</td><td class="num">{{ $fmt($row['passRate'], '%') }}</td><td class="num">{{ $row['cvs'] }}</td></tr>
            @empty
                <tr><td colspan="7" class="muted">No students in this selection.</td></tr>
            @endforelse
        </table>
    </div>
@endif

@if ($has('engagement'))
    <div class="block">
        <h2>Engagement, AI and jobs</h2>
        <table class="kpi"><tr>
            <td style="width: 25%;"><div class="card"><div class="label">Active students</div><div class="value">{{ $d['engagement']['activeStudents'] }} / {{ $d['engagement']['totalStudents'] }}</div><div class="small muted">{{ $fmt($d['engagement']['activeRate'], '%') }} used the workspace</div></div></td>
            <td style="width: 25%;"><div class="card"><div class="label">AI success rate</div><div class="value">{{ $fmt($d['ai']['successRate'], '%') }}</div><div class="small muted">{{ $d['ai']['completed'] }} completed · {{ $d['ai']['failed'] }} failed</div></div></td>
            <td style="width: 25%;"><div class="card"><div class="label">Job match feedback</div><div class="value">{{ $d['jobs']['relevant'] }} / {{ $d['jobs']['relevant'] + $d['jobs']['notRelevant'] }}</div><div class="small muted">marked relevant</div></div></td>
            <td style="width: 25%;"><div class="card"><div class="label">Plans</div><div class="value">{{ $d['plans']['pro'] }} Pro</div><div class="small muted">{{ $d['plans']['free'] }} Free · {{ $d['plans']['upgrades'] }} upgrade(s)</div></div></td>
        </tr></table>
    </div>
    <div class="block">
        <h3>When students are active (Malaysia time, number of actions)</h3>
        @php $hot = max(1, max(array_map('max', $d['engagement']['heatmap']))); @endphp
        <table class="heat">
            <tr><th style="width: 34px;"></th>@foreach ($d['engagement']['blocks'] as $label)<th>{{ $label }}</th>@endforeach</tr>
            @foreach ($d['engagement']['heatmap'] as $i => $row)
                <tr><th style="text-align: left;">{{ $d['engagement']['days'][$i] }}</th>
                    @foreach ($row as $value)
                        @php $level = $value === 0 ? 0 : max(1, (int) ceil($value / $hot * 4)); $bg = ['#eef2fb', '#c9d5f8', '#93a9ee', '#5876e2', '#2947c4'][$level]; @endphp
                        <td><div class="cell" style="background: {{ $bg }}; color: {{ $level >= 3 ? '#fff' : '#17243b' }};">{{ $value ?: '' }}</div></td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    </div>
    <div class="block">
        <table class="cols"><tr>
            <td style="width: 50%;">
                <h3>Current job listings by source</h3>
                @php $maxSource = max(1, max(array_column($d['jobs']['sources'], 'value') ?: [0])); @endphp
                <table class="data">
                    @forelse ($d['jobs']['sources'] as $row)
                        <tr><td style="width: 38%;">{{ $row['label'] }}</td><td style="width: 20%;" class="num">{{ number_format($row['value']) }}</td><td style="padding-top: 8px;">{!! $bar($row['value'], $maxSource) !!}</td></tr>
                    @empty
                        <tr><td class="muted">No listings collected.</td></tr>
                    @endforelse
                </table>
            </td>
            <td class="last" style="width: 50%;">
                <h3>AI output in this period</h3>
                <table class="data">
                    <tr><td style="width: 70%;">CVs and job searches produced with AI</td><td class="num">{{ $d['ai']['aiOutputs'] }}</td></tr>
                    <tr><td>Produced by the non-AI fallback</td><td class="num">{{ $d['ai']['fallbackOutputs'] }}</td></tr>
                    <tr><td>AI requests on the Free plan</td><td class="num">{{ $d['ai']['byPlan'][0]['value'] }}</td></tr>
                    <tr><td>AI requests on the Pro plan</td><td class="num">{{ $d['ai']['byPlan'][1]['value'] }}</td></tr>
                    <tr><td>Navi conversations</td><td class="num">{{ $d['engagement']['navChats'] }}</td></tr>
                    <tr><td>Average top job-match score</td><td class="num">{{ $fmt($d['jobs']['averageTopScore']) }}</td></tr>
                    @foreach ($d['ai']['engines'] as $engine)
                        <tr><td class="muted">{{ $engine['label'] }}</td><td class="num">{{ $engine['value'] }}</td></tr>
                    @endforeach
                </table>
            </td>
        </tr></table>
    </div>
@endif
</body>
</html>
