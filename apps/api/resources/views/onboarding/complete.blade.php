@extends('layouts.onboarding')

@section('title', 'Your first review')

@section('content')
    @include('onboarding.partials.steps', ['current' => 4])
    <div class="bg-slate-950">
        <div class="mx-auto max-w-5xl space-y-6">
            <p class="text-sm font-semibold text-blue-400">Your first review</p>
            @include('review.summary', ['review' => $dashboard, 'isOnboarding' => true])
            <form method="POST" action="{{ route('onboarding.finish') }}">@csrf
                <button class="w-full rounded-xl bg-blue-600 px-6 py-3 font-semibold text-white hover:bg-blue-500">Go to dashboard</button>
            </form>
        </div>
    </div>
@endsection
