<header class="border-b border-slate-800 bg-slate-950">
    <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6">
        <a href="{{ route('onboarding.index') }}" class="flex min-w-0 items-center gap-3">
            <img src="{{ asset('icons/logo-96.png') }}" alt="" class="h-9 w-9 rounded-xl">
            <span class="truncate text-base font-semibold text-white">Helmio</span>
            <span class="hidden text-xs font-semibold uppercase tracking-[0.16em] text-slate-500 sm:inline">Setup</span>
        </a>
        @php
            $unreadSupportCount = auth()->user()->isStaff()
                ? 0
                : app(\App\Services\Support\UnreadSupportService::class)->countFor(auth()->id());
        @endphp
        <nav aria-label="Setup links" class="flex items-center gap-4 text-sm font-medium">
            <a href="{{ route('billing.pricing') }}" class="text-slate-300 hover:text-white">Plans</a>
            <a href="{{ route('support.index') }}" class="text-slate-300 hover:text-white">
                Help
                @if ($unreadSupportCount > 0)
                    <span aria-label="{{ $unreadSupportCount }} unread support conversations" class="ml-1 rounded-full bg-red-500 px-1.5 py-0.5 text-[10px] font-bold text-white">{{ $unreadSupportCount }}</span>
                @endif
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="text-slate-400 hover:text-white">Log out</button>
            </form>
        </nav>
    </div>
</header>
