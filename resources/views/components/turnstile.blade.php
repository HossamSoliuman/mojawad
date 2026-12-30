{{--
    Cloudflare's "are you human" check. Goes inside a form, which then sends its
    token along. Prints nothing until the Turnstile keys are set.
--}}
@inject('turnstile', 'App\Services\Turnstile')
@if($turnstile->enabled())
<div class="form-group">
    <div class="cf-turnstile" data-sitekey="{{ $turnstile->siteKey() }}" data-theme="dark" data-size="flexible"
        data-language="{{ app()->getLocale() }}"></div>
    {{-- The full-width box needs 300px; narrower phones get the compact one. --}}
    <script>
        (() => {
            const box = document.currentScript.previousElementSibling;
            if (box.clientWidth < 300) box.dataset.size = 'compact';
        })();
    </script>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @error(\App\Services\Turnstile::FIELD)<span class="form-error">{{ $message }}</span>@enderror
</div>
@endif
