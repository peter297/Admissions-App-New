<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
        h1 { font-size: 16px; margin: 0 0 2px; }
        h2 { font-size: 13px; margin: 18px 0 4px; padding-bottom: 3px; border-bottom: 2px solid #333; }
        h3 { font-size: 11px; margin: 12px 0 4px; }
        p.sub { margin: 0 0 8px; color: #555; }

        table.summary { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 10px; }
        table.summary td { border: 1px solid #999; padding: 8px; text-align: center; width: 33%; }
        table.summary .n { font-size: 20px; font-weight: bold; }
        table.summary .t { color: #555; }

        .chart-box { margin: 0 0 12px; page-break-inside: avoid; }
        .chart-title { font-size: 11px; font-weight: bold; }
        .chart-caption { color: #555; font-size: 9px; margin-bottom: 4px; }
        .key { display: inline-block; width: 8px; height: 8px; }
        table.chart { width: 100%; table-layout: fixed; border-collapse: collapse; }
        table.chart td.col { height: 118px; text-align: center; padding: 0 2px; border-bottom: 1px solid #333; }
        table.chart .bar { width: 70%; margin: 0 auto; }
        table.chart .val { font-size: 8px; padding-bottom: 1px; }
        table.chart td.lbl { font-size: 7px; text-align: center; padding-top: 2px; }

        table.data { width: 100%; border-collapse: collapse; margin-bottom: 6px; page-break-inside: avoid; }
        table.data th, table.data td { border: 1px solid #999; padding: 4px 6px; }
        table.data th { background: #eee; text-align: center; }
        td.n { text-align: right; }
        td.name, th.name { text-align: left; }
        tr.total td { font-weight: bold; background: #f3f3f3; }
        tr.branch td { font-weight: bold; background: #e3e3e3; }
        .note { margin-top: 12px; color: #555; font-size: 9px; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <p class="sub">{{ $subtitle }} &nbsp;|&nbsp; {{ $report['from'] }} to {{ $report['to'] }}</p>

    <table class="summary">
        <tr>
            <td><div class="n">{{ $report['totals']['total'] }}</div><div class="t">Learners admitted</div></td>
            <td><div class="n">{{ $report['totals']['boys'] }}</div><div class="t">Boys</div></td>
            <td><div class="n">{{ $report['totals']['girls'] }}</div><div class="t">Girls</div></td>
        </tr>
    </table>

    @include('reports.partials.bars', ['title' => 'Trend in this period', 'trend' => $report['trend']])
    @include('reports.partials.bars', ['title' => 'Trend over 12 months', 'trend' => $report['last12']])

    @foreach ($report['branches'] as $branch)
        <h2>{{ $branch['name'] }}</h2>

        @forelse ($branch['sections'] as $section)
            <h3>{{ $section['name'] }}</h3>
            <table class="data">
                <thead>
                    <tr>
                        <th class="name">Class</th>
                        <th>Boys</th>
                        <th>Girls</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($section['rows'] as $row)
                        <tr>
                            <td class="name">{{ $row['class'] }}</td>
                            <td class="n">{{ $row['boys'] }}</td>
                            <td class="n">{{ $row['girls'] }}</td>
                            <td class="n">{{ $row['total'] }}</td>
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td class="name">Total {{ $section['name'] }}</td>
                        <td class="n">{{ $section['totals']['boys'] }}</td>
                        <td class="n">{{ $section['totals']['girls'] }}</td>
                        <td class="n">{{ $section['totals']['total'] }}</td>
                    </tr>
                </tbody>
            </table>
        @empty
            <p>Nobody was admitted in this period.</p>
        @endforelse

        @if ($report['show_branches'] && count($branch['sections']) > 0)
            <table class="data">
                <tr class="branch">
                    <td class="name">Total {{ $branch['name'] }}</td>
                    <td class="n">{{ $branch['totals']['boys'] }}</td>
                    <td class="n">{{ $branch['totals']['girls'] }}</td>
                    <td class="n">{{ $branch['totals']['total'] }}</td>
                </tr>
            </table>
        @endif
    @endforeach

    <p class="note">
        Admitted means the learner's admission date falls in the period. The class is the one the learner was in during the year of admission
        (or their earliest recorded class). Classes that admitted nobody are not listed.
        @if ($report['missing_dates'] > 0)
            Note: {{ $report['missing_dates'] }} learners in this year's classes have no admission date recorded and are not counted in any period.
        @endif
    </p>
</body>
</html>
