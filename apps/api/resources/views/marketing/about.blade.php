@extends('layouts.marketing')

@section('title', 'About Helmio')

@section(
    'meta_description',
    'Helmio is independent investment oversight. Darrell built it after he discovered his parents were being ripped off by their financial advisor.'
)

@section('canonical', route('marketing.about'))

@section('content')
    <div data-analytics-page="about" hidden></div>

    <section class="relative overflow-hidden border-b border-slate-800/70 bg-slate-950">
        <div class="pointer-events-none absolute inset-0">
            <div class="absolute left-1/2 top-[-18rem] h-[40rem] w-[64rem] -translate-x-1/2 rounded-full bg-blue-600/15 blur-3xl"></div>
        </div>

        <div class="relative mx-auto grid max-w-7xl items-center gap-12 px-4 py-16 sm:px-6 sm:py-24 lg:grid-cols-[16rem_1fr] lg:px-8 lg:py-28">
            <div
                class="flex aspect-[4/5] w-full max-w-xs items-center justify-center rounded-3xl border border-dashed border-amber-400/50 bg-slate-900/70 p-6 text-center"
                role="img"
                aria-label="Founder photo placeholder"
            >
                <p class="text-sm font-semibold text-amber-300">[TODO: founder photo]</p>
            </div>

            <div class="max-w-3xl">
                <p class="text-xs font-semibold uppercase tracking-[0.22em] text-blue-400">About</p>
                <h1 class="mt-4 text-4xl font-semibold tracking-tight text-white sm:text-5xl">Why Helmio exists</h1>
                <div class="mt-6 space-y-5 text-base leading-7 text-slate-300">
                    <p>Helmio is independent investment oversight for people who already have an advisor, and for people who want a second look at accounts they manage themselves.</p>
                    <p>I started it after I discovered my parents were being ripped off by their financial advisor. I built Helmio to protect investors so they would not have to go through what my parents went through.</p>
                    <p class="rounded-2xl border border-amber-400/30 bg-amber-500/10 px-4 py-3 text-sm leading-6 text-amber-200">[TODO: optional one or two sentences on what you found, for example [TODO: fee %] or [TODO: product type]. Do not include until you can state it accurately. Do not name the advisor unless counsel says you should.]</p>
                    <p>Helmio connects to brokerage accounts with read-only access. It cannot trade or move money. It monitors fees, performance, risk, diversification, trading, tax efficiency, and cash, and turns those signals into a Helm Score, findings, and questions you can take to your advisor.</p>
                    <p>Helmio provides monitoring and informational analysis. It does not provide investment, tax, legal, or accounting advice.</p>
                    <p>I am Darrell <span class="font-semibold text-amber-300">[TODO: last name]</span>, and I built this. If you have a question, email <span class="font-semibold text-amber-300">[TODO: your email]</span> and I will get back to you.</p>
                    <p class="text-sm text-amber-300">[TODO: legal entity name]. [TODO: city, state].</p>
                </div>
            </div>
        </div>
    </section>
@endsection
