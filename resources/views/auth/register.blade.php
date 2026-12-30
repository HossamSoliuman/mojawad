@extends('layouts.auth')
@section('title', __('Register'))
@section('content')
<h2 style="font-size:1.35rem;margin-bottom:.4rem;text-align:center">{{ __('Create Account') }}</h2>
<p style="color:var(--text2);font-size:.92rem;margin-bottom:1.65rem;text-align:center">{{ __('Join the Mojawad community') }}</p>
@if(session('notice'))
<div class="alert alert-success"><i class="fas fa-download" style="margin-top:.3em"></i> <span>{{ session('notice') }}</span></div>
@endif
<form method="POST" action="{{ route('register') }}">
  @csrf
  <div class="form-group">
    <label class="form-label"><i class="fas fa-user"></i> {{ __('Name') }}</label>
    <input type="text" name="name" @class(['form-control', 'is-invalid' => $errors->has('name')]) value="{{ old('name') }}" required autofocus autocomplete="name" placeholder="{{ __('Your Name') }}">
    @error('name')<span class="form-error">{{ $message }}</span>@enderror
  </div>
  <div class="form-group">
    <label class="form-label"><i class="fas fa-envelope"></i> {{ __('Email') }}</label>
    <input type="email" name="email" @class(['form-control', 'is-invalid' => $errors->has('email')]) value="{{ old('email') }}" required autocomplete="email" placeholder="you@example.com">
    @error('email')<span class="form-error">{{ $message }}</span>@enderror
  </div>
  <div class="form-group">
    <label class="form-label"><i class="fas fa-lock"></i> {{ __('Password') }}</label>
    <x-password-input name="password" :class="$errors->has('password') ? 'is-invalid' : ''" required autocomplete="new-password" placeholder="{{ __('Min. 8 characters') }}" />
    @error('password')<span class="form-error">{{ $message }}</span>@enderror
  </div>
  <div class="form-group">
    <label class="form-label"><i class="fas fa-lock"></i> {{ __('Confirm Password') }}</label>
    <x-password-input name="password_confirmation" required autocomplete="new-password" placeholder="{{ __('Repeat password') }}" />
  </div>
  <x-turnstile />
  <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;margin-top:.4rem">
    <i class="fas fa-user-plus"></i> {{ __('Create Account') }}
  </button>
</form>
<p style="text-align:center;margin-top:1.25rem;font-size:.88rem;color:var(--text2)">
  {{ __('Already have an account?') }} <a href="{{ route('login') }}">{{ __('Sign in') }}</a>
</p>
@endsection
