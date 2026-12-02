@if (session('onboarding_notice') || session('status'))
    <div role="status" class="border-b border-blue-400/30 bg-blue-500/10 px-4 py-3 text-sm leading-6 text-blue-100">
        <div class="mx-auto max-w-7xl space-y-1">
            @if (session('onboarding_notice'))<p>{{ session('onboarding_notice') }}</p>@endif
            @if (session('status'))<p>{{ session('status') }}</p>@endif
        </div>
    </div>
@endif
