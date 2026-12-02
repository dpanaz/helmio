<x-app-layout>
    <x-slot name="header">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-blue-400">Confirm holdings</p>
            <h2 class="mt-2 text-2xl font-semibold text-white">Check the statement before the review</h2>
            <p class="mt-2 max-w-2xl text-sm text-slate-400">{{ $import->original_filename }}. Edit anything that looks wrong, then run the review.</p>
        </div>
    </x-slot>

    <div class="min-h-screen bg-[#080d18] py-8">
        <div class="mx-auto max-w-4xl px-4 sm:px-6">
            <form method="POST" action="{{ route('statements.confirm', $import) }}" class="space-y-4">
                @csrf
                @error('holdings')
                    <p class="rounded-xl border border-amber-500/30 bg-amber-950/30 px-4 py-3 text-sm text-amber-200">{{ $message }}</p>
                @enderror
                @foreach ($holdings as $index => $holding)
                    <fieldset class="rounded-2xl border border-slate-800 bg-slate-900 p-4">
                        <label class="flex items-center gap-2 text-sm text-slate-300">
                            <input type="checkbox" name="holdings[{{ $index }}][include]" value="1" checked class="rounded border-slate-600 bg-slate-950 text-blue-500">
                            Include in the review
                        </label>
                        <div class="mt-4 grid gap-3 sm:grid-cols-2">
                            <label class="text-xs text-slate-500">Symbol
                                <input name="holdings[{{ $index }}][symbol]" value="{{ old('holdings.'.$index.'.symbol', $holding['symbol'] ?? '') }}" class="mt-1 w-full rounded-xl border-slate-700 bg-slate-950 text-sm text-white">
                            </label>
                            <label class="text-xs text-slate-500">Name
                                <input name="holdings[{{ $index }}][name]" value="{{ old('holdings.'.$index.'.name', $holding['name'] ?? '') }}" required class="mt-1 w-full rounded-xl border-slate-700 bg-slate-950 text-sm text-white">
                            </label>
                            <label class="text-xs text-slate-500">Quantity
                                <input name="holdings[{{ $index }}][quantity]" value="{{ old('holdings.'.$index.'.quantity', $holding['quantity'] ?? '') }}" required class="mt-1 w-full rounded-xl border-slate-700 bg-slate-950 text-sm text-white">
                            </label>
                            <label class="text-xs text-slate-500">Value
                                <input name="holdings[{{ $index }}][value]" value="{{ old('holdings.'.$index.'.value', $holding['value'] ?? '') }}" required class="mt-1 w-full rounded-xl border-slate-700 bg-slate-950 text-sm text-white">
                            </label>
                            <label class="text-xs text-slate-500 sm:col-span-2">Account type
                                <select name="holdings[{{ $index }}][account_type]" class="mt-1 w-full rounded-xl border-slate-700 bg-slate-950 text-sm text-white">
                                    @foreach (['individual' => 'Taxable', 'traditional_ira' => 'Traditional IRA', 'roth_ira' => 'Roth IRA', '401k' => '401(k)', 'annuity' => 'Annuity'] as $value => $label)
                                        <option value="{{ $value }}" @selected(old('holdings.'.$index.'.account_type', $holding['account_type'] ?? 'individual') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                    </fieldset>
                @endforeach
                <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-500">Confirm and run the review</button>
            </form>
        </div>
    </div>
</x-app-layout>
