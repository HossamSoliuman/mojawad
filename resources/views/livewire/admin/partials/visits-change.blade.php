@if($change !== null)
    @php($direction = ($change <=> 0) + 1)
    <span class="kpi-delta {{ ['down', 'flat', 'up'][$direction] }}" title="{{ __('Compared with the period before') }}">
        <i class="fas {{ ['fa-arrow-down', 'fa-minus', 'fa-arrow-up'][$direction] }}"></i> <bdi>{{ number_format(abs($change)) }}%</bdi>
    </span>
@endif
