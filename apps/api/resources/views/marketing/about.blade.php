@extends('layouts.marketing')

@section('title', 'About Helmio')

@section(
    'meta_description',
    'Helmio is independent investment oversight. Darrell built it after he saw that his parents needed an independent look at their financial advisor.'
)

@section('canonical', route('marketing.about'))

@section('content')
    <div data-analytics-page="about" hidden></div>

    <section class="relative overflow-hidden border-b border-slate-800/70 bg-slate-950">
        <div class="pointer-events-none absolute inset-0">
            <div class="absolute left-1/2 top-[-18rem] h-[40rem] w-[64rem] -translate-x-1/2 rounded-full bg-blue-600/15 blur-3xl"></div>
        </div>

        <div class="relative mx-auto max-w-3xl px-4 py-16 sm:px-6 sm:py-24 lg:py-28">
            <p class="text-xs font-semibold uppercase tracking-[0.22em] text-blue-400">About</p>
            <h1 class="mt-4 text-4xl font-semibold tracking-tight text-white sm:text-5xl">Why Helmio exists</h1>
            <div class="mt-6 space-y-5 text-base leading-7 text-slate-300">
                <p>Helmio is independent investment oversight for people who already have an advisor, and for people who want a second look at accounts they manage themselves.</p>
                <p>I started it after I saw that my parents needed an independent look at their financial advisor. I built Helmio so other families would have that second look, and would not have to go through what my parents went through.</p>
                <p>Helmio connects to brokerage accounts with read-only access. It cannot trade or move money. It monitors fees, performance, risk, diversification, trading, tax efficiency, and cash, and turns those signals into a Helm Score, findings, and questions you can take to your advisor.</p>
                <p>Helmio provides monitoring and informational analysis. It does not provide investment, tax, legal, or accounting advice.</p>
                <p>I am Darrell, and I built this. If you have a question, <a href="{{ route('contact') }}" class="font-semibold text-blue-300 hover:text-white">contact Helmio</a> and I will get back to you.</p>
            </div>
        </div>
    </section>
@endsection
