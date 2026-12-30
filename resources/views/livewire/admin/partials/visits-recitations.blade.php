@use('App\Support\VisitText')

@php($longest = max(1, $rows->max('seconds')))
<div class="rank-list">
    @forelse($rows as $row)
        <div class="rank-item" wire:key="vt-tilawa-{{ $row['tilawa']->id }}">
            <span class="rank-pos">{{ $loop->iteration }}</span>
            <img src="{{ $row['tilawa']->cover_url }}" class="rank-img" alt="" loading="lazy">
            <div class="rank-info">
                <a href="{{ route('admin.recitations.show', $row['tilawa']) }}" class="rank-title">{{ $row['tilawa']->title }}</a>
                <div class="rank-sub">{{ $row['tilawa']->qari?->name }} · {{ trans_choice('{1} One listener|[2,*] :count listeners', $row['visits'], ['count' => number_format($row['visits'])]) }}</div>
                <div class="rank-bar"><span style="width:{{ $row['seconds'] / $longest * 100 }}%"></span></div>
            </div>
            <span class="rank-val">{{ VisitText::duration($row['seconds']) }}</span>
        </div>
    @empty
        <div class="att-clear">{{ __('No data yet.') }}</div>
    @endforelse
</div>
