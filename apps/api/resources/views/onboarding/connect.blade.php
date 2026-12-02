@extends('layouts.onboarding')

@section('title', 'Link accounts')

@section('content')
    @include('onboarding.partials.steps', ['current' => 2])
    @php
        $providerList = collect($providers ?? []);
        $defaultProvider = $providerList->contains('snaptrade') ? 'snaptrade' : (string) $providerList->first();
    @endphp
    <div class="setup-grid">
        <aside class="setup-intro">
            <p class="setup-eyebrow">Step 2 of 3 · Link accounts</p>
            <h1>Connect your first<br><span>investment account.</span></h1>
            <p class="setup-lead">Helmio reviews balances, holdings, and transactions so costs, risk, and changes are easier to see.</p>
            <div class="setup-reassurance">
                <p class="setup-next"><strong>Read-only.</strong> Helmio cannot move money or place trades.</p>
                <p class="setup-next">After you link an account, you’ll choose a plan and add a card. Your first {{ (int) ($trialDays ?? 14) }} days are free, and nothing is charged until the trial ends.</p>
            </div>
        </aside>
        <section class="setup-card" aria-labelledby="connect-heading">
            <div class="setup-card-heading"><h2 id="connect-heading">Secure connection</h2><span class="setup-time">About a minute</span></div>
            <p class="setup-card-description">You’ll leave Helmio briefly to pick your brokerage and sign in. You’ll come back here when that’s done. Your first {{ (int) ($trialDays ?? 14) }} days are free, and nothing is charged until the trial ends.</p>
            @if ($needsRetry ?? false)
                <p class="setup-status" role="status">The last connection did not finish, so no accounts were linked. You can try again, or upload a statement instead.</p>
            @endif
            @if (session('error'))
                <p class="setup-error" role="alert">{{ session('error') }}</p>
            @endif
            @if ($providerList->isEmpty())
                <p class="setup-error" role="alert">Brokerage connections are temporarily unavailable. You can upload a statement instead, or try again later.</p>
            @else
                <form method="POST" action="{{ route('brokerage-connections.connect') }}" x-data="{ provider: @js($defaultProvider) }">
                    @csrf
                    <input type="hidden" name="onboarding" value="1">
                    @if ($providerList->count() === 1)
                        <input type="hidden" name="provider" value="{{ $defaultProvider }}">
                    @else
                        <div class="setup-fields">
                            @if ($providerList->contains('snaptrade'))
                                <label class="setup-choice"><input type="radio" name="provider" value="snaptrade" x-model="provider"> Connect a brokerage</label>
                            @endif
                            @if ($providerList->contains('fake'))
                                <label class="setup-choice"><input type="radio" name="provider" value="fake" x-model="provider"> Use sample data for testing</label>
                            @endif
                        </div>
                    @endif
                    <ul class="setup-points">
                        <li>Read-only access to balances, holdings, and transactions</li>
                        <li>Helmio cannot buy, sell, or move money</li>
                        <li>You can disconnect later</li>
                    </ul>
                    <button type="submit" class="setup-submit">
                        <span x-show="provider !== 'fake'">Continue to secure portal</span>
                        @if ($providerList->contains('fake'))
                            <span x-show="provider === 'fake'" x-cloak>Create test connection</span>
                        @endif
                    </button>
                </form>
            @endif
            <p class="setup-footer-note"><a href="{{ route('statements.create') }}">Upload a statement instead</a></p>
            <p class="setup-footer-note"><a href="{{ route('onboarding.profile') }}">Back</a> · <a href="{{ route('support.index') }}">Get help</a></p>
        </section>
    </div>
@endsection
