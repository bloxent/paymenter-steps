@php
    use Paymenter\Extensions\Others\BloxentSteps\{Door, Works, Models\Track};
    $mine = $work->state === 'customer' && $now;
    [$look, $state] = match ($work->state) { 'done' => ['is-good', 'done'], 'stopped' => ['is-bad', 'stopped'], 'customer' => ['is-wait', 'your_turn'], 'rests' => ['is-wait', 'rests'], default => ['', 'we_work'] };
    $last = $mine && $now->kind === 'show' ? $lines->where('who', 'team')->last() : null;
    $lines = $last ? $lines->where('id', '!=', $last->id) : $lines;
@endphp
<div class="bx bx-page" @if ($work->isOpen()) wire:poll.20s.visible @endif>
    @include('bxsteps::kit') @include('bxsteps::own') @include('bxsteps::way')
    <div class="bx-stack" style="gap: .8rem">
        <div class="bx-row is-apart"><h1 class="bx-title">{{ $work->called() }}</h1><p class="bx-state {{ $look }}">{{ __("bxsteps::t.$state") }}</p></div>
        <div class="bxt-bars" role="img" aria-label="{{ __('bxsteps::t.of', ['n' => $work->marks->whereNotNull('ended_at')->count(), 'all' => $work->marks->count()]) }}">@foreach ($work->marks as $mark) <i @class(['is-done' => $mark->ended_at, 'is-now' => $now?->id === $mark->id])></i> @endforeach</div>
    </div>
    <div class="bx-two">
        <div class="bx-stack">
            @if ($mine)
            <section class="bx-box bx-stack">
                <div class="bx-stack is-close"><h2 class="bx-head">{{ $now->called() }}</h2>@if ($now->hint()) <p>{{ $now->hint() }}</p> @endif
                    @if ($work->due_at) <p class="bx-quiet">{{ __('bxsteps::t.until', ['date' => Works::day($work->due_at, true)]) }}</p> @endif</div>
                @if ($now->kind === 'ask')
                <form class="bx-stack" wire:submit="give">
                    @foreach ($now->asks() as $n => $ask)
                        @php $name = Track::word($ask['names']) ?: __('bxsteps::t.k_'.$ask['type']); @endphp
                        <div class="bx-stack is-close" wire:key="q{{ $now->id }}-{{ $n }}">
                        @if ($ask['type'] === 'text') <x-form.textarea name="given.{{ $n }}" :label="$name" placeholder=" " wire:model="given.{{ $n }}" rows="4" maxlength="8000" :required="$ask['needed']" />
                        @elseif ($ask['type'] === 'choice')
                            <fieldset class="bxt-kinds"><legend>{{ $name }}@if ($ask['needed']) <span style="color: var(--color-error)">*</span> @endif</legend>@foreach ($ask['choices'] as $choice) <label><input type="radio" wire:model="given.{{ $n }}" value="{{ $choice }}">{{ $choice }}</label> @endforeach</fieldset>
                            @error("given.$n") <p class="bxt-bad">{{ $message }}</p> @enderror
                        @elseif ($ask['type'] === 'file')
                            <p style="font-size: .875rem">{{ $name }}@if ($ask['needed']) <span style="color: var(--color-error)">*</span> @endif</p>
                            <label class="bx-pick" for="bxsteps-q{{ $n }}"><input id="bxsteps-q{{ $n }}" type="file" multiple wire:model="sent.{{ $n }}" accept=".{{ str_replace(',', ',.', Works::KINDS) }}"><span>{{ __('bxsteps::t.files') }}</span></label>
                            @foreach ((array) ($now->answers[$n] ?? []) as $k => $file) <p><a class="bx-link" href="{{ route('bxsteps.answer', [$now->id, $n, $k]) }}" target="_blank" rel="noopener">{{ $file['name'] }}</a></p> @endforeach
                            @foreach ($sent[$n] ?? [] as $k => $file) <p class="bx-row" wire:key="s{{ $n }}-{{ $k }}"><span style="overflow-wrap: anywhere">{{ $file->getClientOriginalName() }}</span><button type="button" class="bx-link" wire:click="dropFile({{ $k }}, {{ $n }})">{{ __('bxsteps::t.take_out') }}</button></p> @endforeach
                            @error("sent.$n") <p class="bxt-bad">{{ $message }}</p> @enderror @error("sent.$n.*") <p class="bxt-bad">{{ $message }}</p> @enderror
                        @else
                            <x-form.input name="given.{{ $n }}" :type="$ask['type'] === 'secret' ? 'password' : 'text'" :label="$name" placeholder=" " autocomplete="off" wire:model="given.{{ $n }}" maxlength="500" :required="$ask['needed'] && empty($now->answers[$n])" />
                            @if ($ask['type'] === 'secret') <p class="bx-quiet">{{ __('bxsteps::t.secret_about') }}</p> @endif
                        @endif
                        </div>
                    @endforeach
                    @error('text') <p class="bxt-bad">{{ $message }}</p> @enderror
                    <div class="bx-fit"><x-button.primary type="submit" wire:target="give,sent" wire:loading.attr="disabled">{{ __('bxsteps::t.send') }}</x-button.primary></div>
                </form>
                @else
                    @if ($last)
                    <div class="bxt-line"><div>{{ $last->html() }}</div>@foreach ($last->files ?? [] as $n => $file) @php $to = route('bxsteps.line', [$last->id, $n]); @endphp <p><a class="bx-link" href="{{ $to }}" target="_blank" rel="noopener">@if (Door::shown($file)) <img src="{{ $to }}" alt="{{ $file['name'] }}" style="max-width: 100%; max-height: 32rem"> @else {{ $file['name'] }} @endif</a></p> @endforeach</div>
                    @endif
                    @php $limit = (int) ($now->is['rounds'] ?? 0); $can = ($limit === 0 || $now->rounds < $limit) && $work->marks->where('kind', 'team')->where('sort', '<', $now->sort)->isNotEmpty(); @endphp
                    @if (! $changes)
                    <div class="bx-row"><x-button.primary type="button" class="bx-fit" style="width: auto" wire:click="yes" wire:confirm="{{ __('bxsteps::t.sure') }}">{{ __('bxsteps::t.yes') }}</x-button.primary>@if ($can) <button type="button" class="bx-link" wire:click="$set('changes', true)">{{ __('bxsteps::t.change') }}</button> @endif</div>
                    @if ($limit > 0) <p class="bx-quiet">{{ $can ? trans_choice('bxsteps::t.rounds', $limit - $now->rounds, ['n' => $limit - $now->rounds]) : __('bxsteps::t.no_more') }}</p> @endif
                    @else
                    <form class="bx-stack" wire:submit="change">
                        <x-form.textarea name="text" :label="__('bxsteps::t.what_change')" placeholder=" " wire:model="text" rows="4" maxlength="8000" required />
                        @include('bxsteps::files', ['id' => 'bxsteps-change'])
                        <div class="bx-row"><x-button.primary type="submit" style="width: auto" wire:target="change,files" wire:loading.attr="disabled">{{ __('bxsteps::t.send') }}</x-button.primary><button type="button" class="bx-link" wire:click="$set('changes', false)">{{ __('bxsteps::t.not_now') }}</button></div>
                    </form>
                    @endif
                @endif
            </section>
            @endif
            <section class="bx-box bx-stack">
                <h2 class="bx-head">{{ __('bxsteps::t.words') }}</h2>
                @forelse ($lines as $line)
                    <div @class(['bxt-line', 'is-me' => $line->who === 'customer']) wire:key="l{{ $line->id }}"><p class="bx-quiet">{{ $line->who === 'customer' ? __('bxsteps::t.you') : config('settings.company_name', config('app.name')) }} · {{ Works::day($line->created_at, true) }}</p>
                        <div>{{ $line->html() }}</div>
                        @foreach ($line->files ?? [] as $n => $file) @php $to = route('bxsteps.line', [$line->id, $n]); @endphp <p><a class="bx-link" href="{{ $to }}" target="_blank" rel="noopener">@if (Door::shown($file)) <img src="{{ $to }}" alt="{{ $file['name'] }}" loading="lazy"> @else {{ $file['name'] }} @endif</a></p> @endforeach
                    </div>
                @empty <p class="bx-quiet">{{ __('bxsteps::t.no_words') }}</p> @endforelse
                @if ($work->isOpen() && ! $changes)
                <form class="bx-stack" wire:submit="say">
                    <x-form.textarea name="text" :label="__('bxsteps::t.write')" placeholder=" " wire:model="text" rows="3" maxlength="8000" required />
                    @include('bxsteps::files', ['id' => 'bxsteps-say'])
                    <div class="bx-fit"><x-button.secondary type="submit" wire:target="say,files" wire:loading.attr="disabled">{{ __('bxsteps::t.send') }}</x-button.secondary></div>
                </form>
                @endif
            </section>
        </div>
        <aside class="bx-box bx-stack">
            @if ($ahead) <div><p class="bx-quiet">{{ __('bxsteps::t.ready') }}</p><p class="bx-head">{{ Works::day($ahead) }}</p><p class="bx-quiet">{{ __('bxsteps::t.guess') }}</p></div> @endif
            @if ($work->days_given) <p class="bx-state is-good">{{ trans_choice('bxsteps::t.given', $work->days_given, ['n' => $work->days_given]) }}</p> @endif
            <ol class="bxt-way">
                @foreach ($work->marks as $mark)
                    <li @class(['is-done' => $mark->ended_at, 'is-now' => $now?->id === $mark->id, 'is-later' => ! $mark->ended_at && $now?->id !== $mark->id]) @if ($now?->id === $mark->id) aria-current="step" @endif wire:key="m{{ $mark->id }}"><strong>{{ $mark->called() }}</strong><p class="bx-quiet">{{ $mark->ended_at ? Works::day($mark->ended_at) : ($now?->id === $mark->id ? __($work->state === 'customer' ? 'bxsteps::t.your_turn' : ($work->state === 'rests' ? 'bxsteps::t.rests' : 'bxsteps::t.now')) : __('bxsteps::t.later')) }}</p></li>
                @endforeach
            </ol>
            <p class="bx-quiet">{{ __('bxsteps::t.since', ['date' => Works::day($work->created_at)]) }}</p>
            <a class="bx-link" href="{{ route('services.show', $work->service_id) }}" wire:navigate>{{ __('bxsteps::t.service') }}</a>
        </aside>
    </div>
</div>
