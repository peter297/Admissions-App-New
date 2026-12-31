{{-- A column chart for the PDF, drawn with a table and coloured boxes (the PDF engine cannot run JavaScript).
     Needs: $title, $trend = ['caption', 'buckets' => [['label','boys','girls','total']], 'max'] --}}
@php $scale = 100; @endphp

<div class="chart-box">
    <div class="chart-title">{{ $title }}</div>
    <div class="chart-caption">
        {{ $trend['caption'] }}
        &nbsp;&nbsp;
        <span class="key" style="background:#3b82f6"></span> Boys
        &nbsp;
        <span class="key" style="background:#ec4899"></span> Girls
    </div>

    <table class="chart">
        <tr>
            @foreach ($trend['buckets'] as $b)
                @php
                    $boysPx = (int) round($b['boys'] / $trend['max'] * $scale);
                    $girlsPx = (int) round($b['girls'] / $trend['max'] * $scale);
                @endphp
                <td class="col" valign="bottom">
                    <div class="val">{{ $b['total'] ?: '' }}</div>
                    @if ($girlsPx > 0)<div class="bar" style="background:#ec4899; height: {{ $girlsPx }}px;"></div>@endif
                    @if ($boysPx > 0)<div class="bar" style="background:#3b82f6; height: {{ $boysPx }}px;"></div>@endif
                </td>
            @endforeach
        </tr>
        <tr>
            @foreach ($trend['buckets'] as $b)
                <td class="lbl">{{ $b['label'] }}</td>
            @endforeach
        </tr>
    </table>
</div>
