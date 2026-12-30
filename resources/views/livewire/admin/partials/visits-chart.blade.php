{{-- A line chart with its legend and, for screen readers, its table --}}
<section class="panel vt-panel">
    <div class="panel-hd vt-chart-hd">
        <h2><i class="{{ $icon }} gold"></i> {{ $title }}</h2>
        <ul class="vt-legend">
            @foreach($chart['series'] as $series)
                <li wire:key="vt-legend-{{ $loop->index }}"><i style="background:{{ $series['color'] }}"></i> {{ $series['label'] }}</li>
            @endforeach
        </ul>
    </div>
    <div class="panel-bd">
        <div class="vt-chart" wire:key="vt-chart-{{ md5(json_encode($chart)) }}" wire:ignore>
            <canvas data-chart="visits" data-values='@json($chart)' x-data x-init="window.drawChart?.($el)" role="img" aria-label="{{ $title }}"></canvas>
        </div>
        <table class="vt-sr">
            <caption>{{ $title }}</caption>
            <tr><th></th>@foreach($chart['series'] as $series)<th>{{ $series['label'] }}</th>@endforeach</tr>
            @foreach($chart['labels'] as $i => $label)
                <tr><th>{{ $label }}</th>@foreach($chart['series'] as $series)<td>{{ $series['values'][$i] ?? '—' }}</td>@endforeach</tr>
            @endforeach
        </table>
    </div>
</section>
