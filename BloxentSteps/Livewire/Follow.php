<?php

namespace Paymenter\Extensions\Others\BloxentSteps\Livewire;

use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;
use Paymenter\Extensions\Others\BloxentSteps\Models\Track;
use Paymenter\Extensions\Others\BloxentSteps\Models\Work;
use Paymenter\Extensions\Others\BloxentSteps\Works;

/** The page of a piece of work, for the customer: where it stands, and what they have to do. */
class Follow extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $id = 0;

    /** @var array<int, string> */
    public array $given = [];

    /** @var array<int, array> */
    public array $sent = [];

    public string $text = '';

    public array $files = [];

    public bool $changes = false;

    public function mount(Work $work): void
    {
        abort_unless($work->user_id === Auth::id(), 404);
        $this->id = $work->id;
        $this->fresh($work);
    }

    /** What was given before stands there again. A secret does not. */
    private function fresh(Work $work): void
    {
        $mark = $work->load('marks')->now();
        $this->reset('given', 'sent', 'text', 'files', 'changes');
        foreach ($mark?->kind === 'ask' ? $mark->asks() : [] as $n => $ask) {
            $ask['type'] === 'file' || $this->given[$n] = $ask['type'] === 'secret' ? '' : (string) ($mark->answers[$n] ?? '');
        }
    }

    private function work(): Work
    {
        return Work::with(['marks', 'service.product', 'track'])->where('user_id', Auth::id())->findOrFail($this->id);
    }

    private function slow(): bool
    {
        $key = 'bxsteps:'.Auth::id();
        if (RateLimiter::tooManyAttempts($key, 30)) {
            $this->addError('text', __('bxsteps::t.slow'));

            return true;
        }
        RateLimiter::hit($key, 3600);

        return false;
    }

    public function give(): void
    {
        $work = $this->work();
        $mark = $work->now();
        if ($mark?->kind !== 'ask' || $work->state !== 'customer') {
            return;
        }
        $rules = $names = [];
        foreach ($mark->asks() as $n => $ask) {
            $has = ! empty($mark->answers[$n]);
            $need = $ask['needed'] && ! ($has && in_array($ask['type'], ['file', 'secret'], true)) ? 'required' : 'nullable';
            if ($ask['type'] === 'file') {
                $rules["sent.$n"] = "$need|array|max:10";
                $rules["sent.$n.*"] = 'file|max:12288|extensions:'.Works::KINDS;
            } else {
                $rules["given.$n"] = [$need, 'string', 'max:'.($ask['type'] === 'text' ? 8000 : 500), ...($ask['type'] === 'choice' ? [Rule::in($ask['choices'])] : [])];
            }
            $names["given.$n"] = $names["sent.$n"] = $names["sent.$n.*"] = Track::word($ask['names']);
        }
        $rules && $this->validate($rules, [], $names);
        if ($this->slow()) {
            return;
        }
        $work->update(['language' => app()->getLocale()]);
        Works::give($work, Auth::user(), $this->given, $this->sent);
        $this->fresh($this->work());
    }

    public function yes(): void
    {
        $work = $this->work();
        if ($work->now()?->kind === 'show' && $work->state === 'customer') {
            $work->update(['language' => app()->getLocale()]);
            Works::next($work, Auth::user(), customer: true);
            $this->fresh($this->work());
        }
    }

    public function change(): void
    {
        $this->check();
        $work = $this->work();
        if ($this->slow()) {
            return;
        }
        $work->state === 'customer' && Works::change($work, Auth::user(), trim($this->text), $this->files) ? $this->fresh($this->work()) : $this->addError('text', __('bxsteps::t.no_more'));
    }

    public function say(): void
    {
        $this->check();
        $work = $this->work();
        if ($work->isOpen() && ! $this->slow()) {
            Works::word($work, Auth::user(), trim($this->text), $this->files, true);
            $this->reset('text', 'files');
        }
    }

    private function check(): void
    {
        $this->validate(['text' => 'required|string|min:2|max:8000', 'files' => 'array|max:5', 'files.*' => 'file|max:12288|extensions:'.Works::KINDS], [], ['text' => __('bxsteps::t.text'), 'files' => __('bxsteps::t.files')]);
    }

    public function dropFile(int $at, ?int $ask = null): void
    {
        if ($ask === null) {
            unset($this->files[$at]);
            $this->files = array_values($this->files);
        } elseif (isset($this->sent[$ask][$at])) {
            unset($this->sent[$ask][$at]);
            $this->sent[$ask] = array_values($this->sent[$ask]);
        }
    }

    public function render()
    {
        $work = $this->work();

        return view('bxsteps::follow', ['work' => $work, 'now' => $work->isOpen() ? $work->now() : null, 'ahead' => Works::ahead($work), 'lines' => $work->lines()->where('who', '!=', 'note')->orderBy('id')->get()])
            ->layoutData(['title' => $work->called(), 'sidebar' => true]);
    }
}
