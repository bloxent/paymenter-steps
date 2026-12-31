@php
    use App\Admin\Resources\{ServiceResource, UserResource};
    use Paymenter\Extensions\Others\BloxentSteps\{Door, Works, Models\Track, Models\Work};
    $dot = ['ours' => 'a', 'customer' => 'w', 'rests' => 'w', 'done' => 'g', 'stopped' => ''];
@endphp
<x-filament-panels::page>
@include('bxsteps::look')
@once('bxw-steps')
<style>
.bxw-steps { display: grid; gap: .15rem; padding: .75rem 1rem; border-bottom: 1px solid var(--line); max-height: 40%; overflow-y: auto; }
.bxw-steps li { display: flex; gap: .75rem; align-items: baseline; font-size: .875rem; padding: .3rem .5rem; border-radius: .5rem; border: 2px solid transparent; } .bxw-steps li.now { border-color: var(--primary-500); font-weight: 600; } .bxw-steps li.later { color: var(--soft); } .bxw-steps li > span:first-of-type { flex: 1; min-width: 0; } .bxw-steps .q { font-weight: 400; white-space: nowrap; }
.bxw-small { color: var(--go); font-size: .8125rem; cursor: pointer; font-weight: 500; } .bxw-small:hover { text-decoration: underline; }
</style>
@endonce
<div class="bxw" wire:poll.20s.visible>
    <div @class(['bxw-three', 'is-two' => ! $one])>
        <nav class="bxw-box bxw-list" aria-label="Work">
            <div class="top">
                <input type="search" wire:model.live.debounce.400ms="find" placeholder="Number, person, product" aria-label="Search in all work">
                <div class="bxw-tabs">@foreach (['ours' => 'Yours', 'wait' => 'Waits', 'over' => 'Over'] as $key => $label) <button type="button" aria-pressed="{{ $tab === $key && $find === '' ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')" x-on:click="$wire.find = ''">{{ $label }}{{ ($counts[$key] ?? 0) ? ' '.$counts[$key] : '' }}</button> @endforeach</div>
                @if ($may) <button type="button" class="bxw-key" wire:click="$set('step', 'begin')">Begin work by hand</button> @endif
            </div>
            <div class="all">
                @forelse ($rows as $row)
                    @php $late = $row->due_at?->isPast() && $row->isOpen(); @endphp
                    <button type="button" class="bxw-one" wire:key="c{{ $row->id }}" wire:click="pick({{ $row->id }})" aria-current="{{ $one?->id === $row->id ? 'true' : 'false' }}">
                        <span><b>{{ $row->called() }}</b><small>{{ $row->created_at->diffForHumans(null, true, true) }}</small></span>
                        <small>{{ $row->user?->name }}{{ $row->staff ? ', with '.$row->staff->first_name : '' }}</small>
                        <span class="bxw-state {{ $late ? 'b' : $dot[$row->state] }}" style="justify-content: start">{{ $row->isOpen() ? ($row->now()?->called('en') ?? '') : Work::STATES[$row->state] }}{{ $late ? ', late' : ($row->due_at ? ', until '.$row->due_at->isoFormat('D MMM') : '') }}</span>
                    </button>
                @empty
                    <p class="q" style="padding: .75rem">{{ $find !== '' ? 'Nothing found.' : ($tab === 'ours' ? 'All done.' : 'Nothing here.') }}</p>
                @endforelse
            </div>
        </nav>

        <div class="bxw-box bxw-mid">
        @if ($step === 'begin' && $may)
            <form class="top" wire:submit="begin" style="display: grid; gap: .75rem">
                <h2>Begin work by hand</h2><p class="q">For a service that is there already, or whose product has no steps of its own.</p>
                @if ($tracks->isEmpty()) <p>First make a way with its steps, under <a href="{{ $tracksAt }}">Ways</a>.</p>
                @else
                <label class="q">Service <input type="text" wire:model.live.debounce.400ms="seek" placeholder="Number, name or email"></label>
                <div class="bxw-pick">@foreach ($services as $service) <button type="button" wire:key="s{{ $service->id }}" wire:click="$set('service', {{ $service->id }})" aria-pressed="{{ $chosen === $service->id ? 'true' : 'false' }}"><b>{{ $service->product?->name ?? 'Service' }}, number {{ $service->id }}</b><span class="q">{{ $service->user?->name }}, {{ $service->status }}</span></button> @endforeach</div>
                <label class="q">Way <select wire:model="way"><option value="">Choose</option>@foreach ($tracks as $id => $name) <option value="{{ $id }}">{{ $name }}</option> @endforeach</select></label>
                @error('service') <p class="bad">{{ $message }}</p> @enderror @error('way') <p class="bad">{{ $message }}</p> @enderror
                @endif
                <div class="bxw-bar">@if ($tracks->isNotEmpty()) <button type="submit" class="bxw-key go">Begin</button> @endif<button type="button" class="bxw-key" wire:click="$set('step', null)">Not now</button></div>
            </form>
        @elseif (! $one)
            <div class="bxw-none"><h2>{{ $tracks->isEmpty() ? 'No steps yet' : 'Choose some work' }}</h2><p class="q">@if ($tracks->isEmpty()) Make a way with its steps for a product, and the work comes in here as soon as somebody pays. <a href="{{ $tracksAt }}">Make the first one</a> @else What customers paid for and you do by hand comes in here. @endif</p></div>
        @else
            <div class="top bxw-bar">
                <div><h2>{{ $one->called() }}</h2><span class="bxw-state {{ $dot[$one->state] }}">{{ Work::STATES[$one->state] }}{{ $one->due_at ? ', until '.$one->due_at->isoFormat('LLL') : '' }}{{ $one->staff ? ' · with '.$one->staff->name : '' }}</span></div>
                @if ($may)
                <div class="end bxw-bar bxw-top">
                    @if ($one->isOpen() && $one->staff_id !== auth()->id()) <button type="button" class="bxw-key" wire:click="take">Take it</button> @endif
                    <div class="bxw-menu" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape="open = false"><button type="button" class="bxw-key" x-on:click="open = ! open" x-bind:aria-expanded="open">More</button>
                        <div x-show="open" x-cloak x-on:click="open = false">
                            @if ($one->isOpen())
                                @foreach ($team as $who) <button type="button" wire:click="give({{ $who->id }})">Give to {{ $who->name }}</button> @endforeach
                                <button type="button" wire:click="rest">{{ $one->state === 'rests' ? 'Go on with it' : 'Let it rest' }}</button>
                                @if ($one->state === 'customer') <button type="button" wire:click="skip" wire:confirm="Finish this step for the customer?">Finish the step for the customer</button> @endif
                                <button type="button" wire:click="stop" wire:confirm="Stop this work? The service itself stays as it is.">Stop the work</button>
                            @endif
                            <button type="button" wire:click="drop" wire:confirm="Delete this work with everything that was sent for it? It cannot be brought back.">Delete it</button>
                        </div></div>
                </div>
                @endif
            </div>
            <ol class="bxw-steps">
                @foreach ($one->marks as $mark)
                    <li @class(['now' => $now?->id === $mark->id, 'later' => ! $mark->ended_at && $now?->id !== $mark->id]) wire:key="m{{ $mark->id }}"><span>{{ $mark->called('en') }}{{ $mark->rounds ? ', '.($mark->rounds + 1).' times' : '' }}</span>
                        <span class="q">{{ $mark->ended_at ? 'took '.\Carbon\CarbonInterval::minutes($mark->minutes)->cascade()->forHumans(['parts' => 2, 'short' => true, 'minimumUnit' => 'minute']) : ($now?->id === $mark->id ? 'now' : (isset($usual[$mark->step]) ? 'usually '.\Carbon\CarbonInterval::minutes((int) ($usual[$mark->step] * 60))->cascade()->forHumans(['parts' => 2, 'short' => true, 'minimumUnit' => 'minute']) : '')) }}</span>
                        @if ($may && $mark->ended_at && $one->state !== 'stopped') <button type="button" class="bxw-small" wire:click="$set('back', {{ $mark->id }})">Back to it</button> @endif</li>
                @endforeach
            </ol>
            <div class="bxw-log" x-data x-init="$nextTick(() => $el.scrollTop = $el.scrollHeight)" wire:key="log{{ $one->id }}">
                @forelse ($lines as $line)
                    <div @class(['bxw-line', 'us' => $line->who !== 'customer', 'note' => $line->who === 'note']) wire:key="l{{ $line->id }}"><span class="q">{{ $line->who === 'note' ? 'Note of ' : '' }}{{ $line->user?->name ?? 'Somebody' }} · {{ $line->created_at->isoFormat('D MMM, HH:mm') }}</span>{{ $line->html() }}
                        @foreach ($line->files ?? [] as $n => $file) @php $to = route('bxsteps.line', [$line->id, $n]); @endphp <a href="{{ $to }}" target="_blank" rel="noopener" style="display: block">@if (Door::shown($file)) <img src="{{ $to }}" alt="{{ $file['name'] }}" loading="lazy"> @else {{ $file['name'] }} @endif</a> @endforeach</div>
                @empty <p class="bxw-word">Nobody has written yet.</p> @endforelse
            </div>
            @if ($may && $one->state !== 'stopped' && ($one->isOpen() || $back))
            <form class="foot" wire:submit="{{ $back ? 'goBack' : 'say' }}">
                @if ($back) <p><b>Back to “{{ $one->marks->firstWhere('id', $back)?->called('en') }}”.</b> <span class="q">Say what is missing or has to be done again. The customer reads it.</span></p>
                @else <div class="bxw-tabs" role="group" aria-label="Whom is it for?">@foreach (['customer' => 'To the customer', 'note' => 'Note'] as $key => $label) <button type="button" aria-pressed="{{ $to === $key ? 'true' : 'false' }}" wire:click="$set('to', '{{ $key }}')">{{ $label }}</button> @endforeach</div> @endif
                <textarea wire:model="text" rows="3" maxlength="8000" aria-label="Your text" placeholder="{{ $to === 'note' && ! $back ? 'Only your team reads it' : 'Your text, and what belongs to it' }}"></textarea>
                @foreach ($files as $n => $file) @if (is_object($file)) <p class="bxw-bar q"><span>{{ $file->getClientOriginalName() }}</span> <button type="button" class="bxw-key" wire:click="dropFile({{ $n }})">Remove</button></p> @endif @endforeach
                @foreach (['text', 'files', 'files.*'] as $field) @error($field) <p class="bad">{{ $message }}</p> @enderror @endforeach
                <div class="bxw-bar">
                    <label class="bxw-key" style="position: relative">File <input type="file" multiple wire:model="files" aria-label="Files" style="position: absolute; inset: 0; opacity: 0; width: 100%; cursor: pointer"></label>
                    @if ($back) <button type="button" class="bxw-key end" wire:click="$set('back', null)">Not now</button><button type="submit" class="bxw-key go" wire:loading.attr="disabled" wire:target="goBack,files">Send it back</button>
                    @else <button type="submit" class="bxw-key end" wire:loading.attr="disabled" wire:target="say,files">{{ $to === 'note' ? 'Keep the note' : 'Only send' }}</button>
                        @if ($one->state === 'ours' && $to === 'customer') <button type="button" class="bxw-key go" wire:click="finish" wire:loading.attr="disabled" wire:target="finish,files">Step is done</button> @endif @endif
                </div>
            </form>
            @endif
        @endif
        </div>

        @if ($one && $step !== 'begin')
        <aside class="bxw-box bxw-side" aria-label="About this work">
            @if ($now && ($now->hint('en') || ($now->is['for_team'] ?? ''))) <section><h3>This step</h3>@if ($now->is['for_team'] ?? '') <p>{!! nl2br(e($now->is['for_team'])) !!}</p> @endif @if ($now->hint('en')) <p class="q">The customer reads: {{ $now->hint('en') }}</p> @endif</section> @endif
            @foreach ($one->marks->where('kind', 'ask')->filter(fn ($mark) => $mark->answers) as $mark)
            <section wire:key="g{{ $mark->id }}"><h3>{{ $mark->called('en') }}</h3>
                @foreach ($mark->asks() as $n => $ask) @php $got = $mark->answers[$n] ?? null; @endphp
                    <div><p class="q">{{ Track::word($ask['names'], 'en') ?: Track::ASKS[$ask['type']] }}</p>
                    @if ($ask['type'] === 'file') @forelse ((array) $got as $k => $file) <p><a href="{{ route('bxsteps.answer', [$mark->id, $n, $k]) }}" target="_blank" rel="noopener">{{ $file['name'] }}</a></p> @empty <p class="q">Nothing sent</p> @endforelse
                    @elseif ($ask['type'] === 'secret') @if ($got) <div x-data="{ open: false }"><button type="button" class="bxw-small" x-on:click="open = ! open" x-text="open ? 'Hide it' : 'Show it'">Show it</button><p x-show="open" x-cloak style="overflow-wrap: anywhere; font-family: ui-monospace, monospace">{{ $got }}</p></div> @else <p class="q">{{ $got === false ? 'Deleted, the work is over' : 'Nothing given' }}</p> @endif
                    @else <p style="overflow-wrap: anywhere">{!! filled($got) ? nl2br(e($got)) : '<span class="q">Nothing given</span>' !!}</p> @endif</div>
                @endforeach
            </section>
            @endforeach
            <section><h3>The customer</h3><p>@if (UserResource::canViewAny()) <a href="{{ UserResource::getUrl('edit', ['record' => $one->user_id]) }}">{{ $one->user?->name }}</a> @else {{ $one->user?->name }} @endif</p><p class="q">{{ $one->user?->email }}@if ($one->language) <br>Reads in {{ \Locale::getDisplayLanguage($one->language, 'en') }} @endif</p></section>
            <section><h3>The service</h3><p>@if ($one->service && ServiceResource::canViewAny()) <a href="{{ ServiceResource::getUrl('edit', ['record' => $one->service_id]) }}">{{ $one->service->product?->name }}, number {{ $one->service_id }}</a> @else Number {{ $one->service_id }} @endif</p>
                @if ($one->service) <span @class(['bxw-state', 'g' => $one->service->status === 'active', 'b' => $one->service->status !== 'active'])>{{ ucfirst($one->service->status) }}</span> @endif
                <p class="q">Way: {{ $one->track?->name ?? 'deleted' }}, since {{ $one->created_at->isoFormat('LL') }}{{ $one->days_given ? '. '.$one->days_given.' days were added to the paid time' : '' }}</p></section>
        </aside>
        @endif
    </div>
</div>
</x-filament-panels::page>
