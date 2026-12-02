<x-app-layout>
    <x-slot name="header">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-blue-400">{{ auth()->user()->onboarding_completed_at === null ? 'Step 2 of 3 · Link accounts' : 'Accounts' }}</p>
            <h2 class="mt-2 text-2xl font-semibold text-white">Upload a brokerage statement</h2>
            <p class="mt-2 max-w-2xl text-sm text-slate-400">Helmio reads the positions from the PDF, shows them for you to confirm, then runs the same review used for connected accounts.</p>
        </div>
    </x-slot>

    <div class="min-h-screen bg-[#080d18] py-8">
        <div class="mx-auto max-w-xl px-4 sm:px-6">
            <form method="POST" action="{{ route('statements.store') }}" enctype="multipart/form-data" class="rounded-3xl border border-slate-800 bg-slate-900 p-6 shadow-lg sm:p-8">
                @csrf
                <label class="block text-sm font-medium text-slate-300" for="statement">PDF statement</label>
                <input id="statement" name="statement" type="file" accept="application/pdf,.pdf" required class="mt-3 block w-full text-sm text-slate-300 file:mr-4 file:rounded-xl file:border-0 file:bg-blue-600 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white">
                <p class="mt-3 text-xs leading-5 text-slate-500">PDF only, up to 10 MB. The file stays in private storage and is not shown on a public page.</p>
                @error('statement')
                    <p class="mt-3 text-sm text-amber-300">{{ $message }}</p>
                @enderror
                <button type="submit" class="mt-6 rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-500">Read holdings</button>
            </form>
        </div>
    </div>
</x-app-layout>
