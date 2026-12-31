<?php

namespace Paymenter\Extensions\Others\BloxentSteps\Livewire;

use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\BloxentSteps\Models\Work;
use Paymenter\Extensions\Others\BloxentSteps\Works;

/** On the dashboard and on the page of a service: where the work stands, in one look. */
class Short extends Component
{
    #[Locked]
    public ?int $service = null;

    public static function rows(?int $service = null)
    {
        return Work::where('user_id', Auth::id())->where(fn ($q) => $q->whereIn('state', ['ours', 'customer', 'rests'])->when($service, fn ($q) => $q->orWhere('state', 'done')))->when($service, fn ($q) => $q->where('service_id', $service));
    }

    public function render()
    {
        return view('bxsteps::short', ['all' => self::rows($this->service)->with(['marks', 'service.product', 'track'])->latest('id')->limit($this->service ? 1 : 10)->get()->map(fn (Work $one): array => [$one, Works::ahead($one)])]);
    }
}
