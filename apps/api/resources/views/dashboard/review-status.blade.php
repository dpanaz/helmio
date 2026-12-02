<x-app-layout>
    <x-slot name="header">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-amber-300">Review status</p>
            <h2 class="mt-2 text-2xl font-semibold text-white">{{ $explanation['headline'] }}</h2>
        </div>
    </x-slot>

    <div class="min-h-screen bg-[#080d18] py-8">
        <div class="mx-auto max-w-3xl space-y-6 px-4 sm:px-6">
            <a href="{{ route('dashboard') }}" class="text-sm text-blue-300 hover:underline">← Back to the dashboard</a>

            <section class="rounded-3xl border border-amber-500/30 bg-slate-900 p-6 shadow-lg sm:p-8">
                <p class="text-base leading-7 text-slate-200">{{ $explanation['summary'] }}</p>
                <dl class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Last attempt</dt>
                        <dd class="mt-1 text-sm text-white">
                            {{ $explanation['attempted_at']?->timezone(config('app.timezone'))->format('M j, Y g:i A') ?? 'Not available' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Where it stopped</dt>
                        <dd class="mt-1 text-sm text-white">{{ $explanation['step_label'] ?? 'Not available' }}</dd>
                    </div>
                </dl>
            </section>

            <section class="rounded-3xl border border-slate-800 bg-slate-900 p-6 sm:p-8">
                <h3 class="text-lg font-semibold text-white">What Helmio could not use</h3>
                <ul class="mt-4 space-y-4">
                    @forelse ($explanation['issues'] as $issue)
                        <li class="rounded-2xl border border-slate-800 bg-slate-950 px-4 py-3">
                            <p class="font-medium text-white">{{ $issue['title'] }}</p>
                            <p class="mt-1 text-sm leading-6 text-slate-400">{{ $issue['detail'] }}</p>
                        </li>
                    @empty
                        <li class="text-sm text-slate-400">No specific missing account or data was recorded for this attempt.</li>
                    @endforelse
                </ul>
            </section>

            <section class="rounded-3xl border border-slate-800 bg-slate-900 p-6 sm:p-8">
                <h3 class="text-lg font-semibold text-white">What you can do</h3>
                <div class="mt-4 space-y-3">
                    @foreach ($explanation['actions'] as $action)
                        <div class="rounded-2xl border border-slate-800 bg-slate-950 px-4 py-3">
                            <p class="text-sm text-slate-400">{{ $action['description'] }}</p>
                            @if ($action['method'] === 'post')
                                <form method="POST" action="{{ route($action['route']) }}" class="mt-3">
                                    @csrf
                                    <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-500">{{ $action['label'] }}</button>
                                </form>
                            @else
                                <a href="{{ route($action['route']) }}" class="mt-3 inline-block text-sm font-semibold text-blue-300 hover:underline">{{ $action['label'] }} →</a>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
