@php use Paymenter\Extensions\Others\BloxentSteps\{Works, Models\Track}; @endphp
<section class="bx" style="margin-top: 1.5rem">
    @include('bxsteps::kit') @include('bxsteps::way')
    <div class="bx-box bx-stack">
        <div class="bx-row is-apart"><h2 class="bx-head">{{ __('bxsteps::t.how_it_goes') }}</h2>@if ($usual !== null) <p class="bx-quiet">{{ __('bxsteps::t.usually', ['time' => Works::long($usual)]) }}</p> @endif</div>
        <ol class="bxt-way">@foreach ($track->steps as $n => $step) <li><strong>{{ Track::word($step['names'] ?? []) ?: __('bxsteps::t.step', ['n' => $n + 1]) }}</strong>@if ($hint = Track::word($step['hints'] ?? [])) <p class="bx-quiet">{{ $hint }}</p> @endif</li> @endforeach</ol>
    </div>
</section>
