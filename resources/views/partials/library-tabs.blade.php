{{-- Likes ⇄ Saved switch shared by the two library pages --}}
<nav class="lib-tabs" aria-label="{{ __('Library') }}">
  <a href="{{ route('likes') }}" wire:navigate class="lib-tab {{ request()->routeIs('likes') ? 'active' : '' }}"
    @if(request()->routeIs('likes')) aria-current="page" @endif>
    <i class="fas fa-heart"></i> {{ __('Likes') }}
  </a>
  <a href="{{ route('saved') }}" wire:navigate class="lib-tab {{ request()->routeIs('saved') ? 'active' : '' }}"
    @if(request()->routeIs('saved')) aria-current="page" @endif>
    <i class="fas fa-bookmark"></i> {{ __('Saved tilawat') }}
  </a>
</nav>
