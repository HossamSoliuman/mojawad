{{--
    Password field with a show/hide toggle inside it. Every attribute (name,
    wire:model, required, placeholder, autocomplete…) goes to the input; the
    toggle only switches the input type and never submits the form. Plain JS
    so it also works on the auth pages, which load no Alpine.
--}}
<div class="pw-field">
    <input type="password" {{ $attributes->merge(['class' => 'form-control']) }}>
    <button type="button" class="pw-toggle" aria-pressed="false"
        aria-label="{{ __('Show password') }}" title="{{ __('Show password') }}"
        data-show-label="{{ __('Show password') }}" data-hide-label="{{ __('Hide password') }}"
        onclick="const i = this.previousElementSibling, shown = i.type === 'password';
            i.type = shown ? 'text' : 'password';
            this.setAttribute('aria-pressed', shown);
            this.title = shown ? this.dataset.hideLabel : this.dataset.showLabel;
            this.setAttribute('aria-label', this.title);
            this.firstElementChild.className = 'fas ' + (shown ? 'fa-eye-slash' : 'fa-eye');">
        <i class="fas fa-eye" aria-hidden="true"></i>
    </button>
</div>
