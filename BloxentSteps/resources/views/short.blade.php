@php use Paymenter\Extensions\Others\BloxentSteps\Works; @endphp
<div @class(['bx' => $all->isNotEmpty()]) @if ($all->isNotEmpty()) wire:poll.60s.visible @endif>
@if ($all->isNotEmpty())
    @include('bxsteps::kit') @include('bxsteps::way')
    <div class="bx-box bx-list">
        @foreach ($all as [$one, $ahead])
            @php $now = $one->isOpen() ? $one->now() : null; @endphp
            <div class="bx-stack" style="gap: .7rem" wire:key="w{{ $one->id }}">
                <div class="bx-row is-apart">
                    <div class="bx-stack" style="gap: .25rem"><strong>{{ $one->called() }}</strong>
                        <p @class(['bx-state', 'is-good' => $one->state === 'done', 'is-wait' => $one->state === 'customer', 'is-bad' => $one->state === 'stopped'])>{{ $one->state === 'customer' ? __('bxsteps::t.your_turn') : ($now ? ($one->state === 'rests' ? __('bxsteps::t.rests') : $now->called()) : __("bxsteps::t.$one->state")) }}@if ($ahead && $one->state === 'ours') · {{ __('bxsteps::t.ready_about', ['date' => Works::day($ahead)]) }} @endif</p></div>
                    <div class="bx-fit">@if ($one->state === 'customer') <x-button.primary type="button" x-on:click="Livewire.navigate('{{ route('bxsteps.work', $one) }}')">{{ __($now?->kind === 'show' ? 'bxsteps::t.look' : 'bxsteps::t.go_give') }}</x-button.primary> @else <a class="bx-link" href="{{ route('bxsteps.work', $one) }}" wire:navigate>{{ __('bxsteps::t.follow') }}</a> @endif</div>
                </div>
                <div class="bxt-bars" role="img" aria-label="{{ __('bxsteps::t.of', ['n' => $one->marks->whereNotNull('ended_at')->count(), 'all' => $one->marks->count()]) }}">@foreach ($one->marks as $mark) <i @class(['is-done' => $mark->ended_at, 'is-now' => $now?->id === $mark->id])></i> @endforeach</div>
            </div>
        @endforeach
    </div>
@endif
</div>
