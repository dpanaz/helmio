<x-app-layout>
    <x-slot name="header">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-blue-400">
                Account
            </p>

            <h2 class="mt-2 text-2xl font-semibold tracking-tight text-white">
                Profile
            </h2>
        </div>
    </x-slot>

    <div class="bg-slate-950 py-8">
        <div class="mx-auto max-w-3xl space-y-6 px-4 sm:px-6 lg:px-8">
            <div class="rounded-3xl border border-slate-800 bg-slate-900 p-6 sm:p-8">
                @include('profile.partials.update-profile-information-form')
            </div>

            <div class="rounded-3xl border border-slate-800 bg-slate-900 p-6 sm:p-8">
                @include('profile.partials.update-password-form')
            </div>

            <div class="rounded-3xl border border-slate-800 bg-slate-900 p-6 sm:p-8">
                @include('profile.partials.delete-user-form')
            </div>
        </div>
    </div>
</x-app-layout>
