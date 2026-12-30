@if($rows !== [])
    <section class="panel vt-panel">
        <div class="panel-hd"><i class="fas fa-lightbulb gold"></i> {{ __('What stands out') }}</div>
        <ul class="vt-insights">
            @foreach($rows as $row)
                <li class="vt-insight is-{{ $row['tone'] }}" wire:key="vt-insight-{{ $loop->index }}">
                    <i class="{{ $row['icon'] }}" aria-hidden="true"></i>
                    @if($row['link'])
                        <a href="{{ $row['link'] }}">{{ $row['text'] }} <i class="fas fa-chevron-right flip-rtl" aria-hidden="true"></i></a>
                    @else
                        <span>{{ $row['text'] }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
