<?php

namespace Paymenter\Extensions\Others\BloxentSteps\Admin\Pages;

use App\Models\Service;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Paymenter\Extensions\Others\BloxentSteps\Admin\Resources\TrackResource;
use Paymenter\Extensions\Others\BloxentSteps\Models\Track;
use Paymenter\Extensions\Others\BloxentSteps\Models\Work;
use Paymenter\Extensions\Others\BloxentSteps\Works;

/** The page of the team: whose turn it is, what was given, and one button for "this step is done". */
class Board extends Page
{
    use WithFileUploads;

    protected string $view = 'bxsteps::board';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-route-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Steps';

    protected static ?string $title = 'Work';

    protected static ?string $slug = 'bloxent-steps';

    protected static ?int $navigationSort = 1;

    protected Width|string|null $maxContentWidth = Width::Full;

    #[Url]
    public string $tab = 'ours';

    #[Url]
    public ?int $work = null;

    #[Url]
    public string $find = '';

    public string $text = '';

    public string $to = 'customer';

    public array $files = [];

    /** The step it should go back to. */
    public ?int $back = null;

    public ?string $step = null;

    public string $seek = '';

    public ?int $service = null;

    public string $way = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxsteps.view');
    }

    public static function getNavigationBadge(): ?string
    {
        return ((string) (Work::where('state', 'ours')->count() ?: '')) ?: null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return Work::where('state', 'ours')->where('due_at', '<', now())->exists() ? 'danger' : 'primary';
    }

    private function mayWrite(): void
    {
        abort_unless((bool) auth()->user()?->hasPermission('admin.bxsteps.update'), 403);
    }

    private function one(): ?Work
    {
        return $this->work ? Work::with(['marks', 'track', 'user', 'staff', 'service.product'])->find($this->work) : null;
    }

    private function told(string $title, bool $good = true): void
    {
        $one = Notification::make()->title($title);
        ($good ? $one->success() : $one->warning())->send();
    }

    public function pick(int $id): void
    {
        $this->work = $id;
        $this->fresh();
    }

    private function fresh(): void
    {
        $this->reset('text', 'to', 'files', 'back', 'step', 'seek', 'service', 'way');
        $this->resetErrorBag();
    }

    private function check(bool $needed): void
    {
        $this->validate(['text' => ($needed && $this->files === [] ? 'required' : 'nullable').'|string|max:8000', 'files' => 'array|max:10', 'files.*' => 'file|max:12288|extensions:'.Works::KINDS], [], ['text' => 'text']);
    }

    public function dropFile(int $at): void
    {
        unset($this->files[$at]);
        $this->files = array_values($this->files);
    }

    public function say(): void
    {
        $this->mayWrite();
        $this->check(true);
        if ($one = $this->one()) {
            $this->to === 'note' ? Works::say($one, 'note', trim($this->text), auth()->id(), $this->files) : Works::word($one, auth()->user(), trim($this->text), $this->files);
            $this->reset('text', 'files');
        }
    }

    public function finish(): void
    {
        $this->mayWrite();
        $this->check(false);
        $one = $this->one();
        if ($one?->state === 'ours') {
            $one->staff_id || $one->update(['staff_id' => auth()->id()]);
            Works::next($one, auth()->user(), trim($this->text), $this->files);
            $this->fresh();
            $this->told($one->state === 'done' ? 'All steps are done. The customer knows.' : ($one->state === 'customer' ? 'Now it is the turn of the customer.' : 'On to the next step.'));
        }
    }

    public function skip(): void
    {
        $this->mayWrite();
        ($one = $this->one())?->state === 'customer' && Works::next($one, auth()->user());
    }

    public function goBack(): void
    {
        $this->mayWrite();
        $this->check(true);
        $one = $this->one();
        $mark = $one?->marks->firstWhere('id', $this->back);
        $this->told($mark && Works::back($one, $mark, auth()->user(), trim($this->text), $this->files) ? 'It is back at that step.' : 'This step is not over yet.', (bool) $mark);
        $this->fresh();
    }

    public function take(): void
    {
        $this->mayWrite();
        $this->one()?->update(['staff_id' => auth()->id()]);
    }

    public function give(int $id): void
    {
        $this->mayWrite();
        $who = User::whereNotNull('role_id')->find($id);
        if ($who?->hasPermission('admin.bxsteps.view') && ($one = $this->one())) {
            $one->update(['staff_id' => $who->id]);
            $this->told('It is with '.$who->name.' now.');
        }
    }

    public function rest(): void
    {
        $this->mayWrite();
        ($one = $this->one()) && Works::rest($one, $one->state !== 'rests', trim($this->text), auth()->user());
        $this->reset('text');
    }

    public function stop(): void
    {
        $this->mayWrite();
        ($one = $this->one()) && Works::stop($one);
    }

    public function drop(): void
    {
        $this->mayWrite();
        ($one = $this->one()) && Works::drop($one);
        $this->work = null;
        $this->told('Deleted.');
    }

    public function begin(): void
    {
        $this->mayWrite();
        $this->validate(['service' => 'required|integer|exists:services,id', 'way' => 'required|integer|exists:ext_bloxent_steps_tracks,id'], [], ['service' => 'service', 'way' => 'way']);
        $work = Works::begin(Service::findOrFail($this->service), Track::findOrFail((int) $this->way));
        if (! $work) {
            $this->addError('service', 'There is work going on for this service already, or the way has no steps.');

            return;
        }
        $this->pick($work->id);
    }

    /** @return Builder<Work> */
    private function rows(): Builder
    {
        $find = trim($this->find);
        $all = Work::with(['marks', 'user', 'staff', 'service.product']);
        if ($find !== '') {
            $like = '%'.addcslashes($find, '%_\\').'%';

            return $all->where(fn ($q) => $q->when(ctype_digit(ltrim($find, '#')), fn ($q) => $q->where('service_id', (int) ltrim($find, '#')))->orWhereHas('user', fn ($q) => $q->where('email', 'like', $like)->orWhere('first_name', 'like', $like)->orWhere('last_name', 'like', $like))->orWhereHas('service.product', fn ($q) => $q->where('name', 'like', $like)))->latest('id');
        }

        return match ($this->tab) {
            'wait' => $all->whereIn('state', ['customer', 'rests'])->orderByRaw('due_at is null')->orderBy('due_at'),
            'over' => $all->whereIn('state', ['done', 'stopped'])->orderByDesc('updated_at'),
            default => $all->where('state', 'ours')->orderByRaw('due_at is null')->orderBy('due_at')->orderBy('id'),
        };
    }

    private function services(): Collection
    {
        $seek = trim($this->seek);
        $like = '%'.addcslashes($seek, '%_\\').'%';

        return $seek === '' ? collect() : Service::with(['product', 'user'])->where('status', '!=', Service::STATUS_CANCELLED)->where(fn ($q) => $q->when(ctype_digit(ltrim($seek, '#')), fn ($q) => $q->where('id', (int) ltrim($seek, '#')))->orWhereHas('user', fn ($q) => $q->where('email', 'like', $like)->orWhere('first_name', 'like', $like)->orWhere('last_name', 'like', $like)))->latest('id')->limit(8)->get();
    }

    protected function getViewData(): array
    {
        $one = $this->one();

        return [
            'one' => $one, 'now' => $one?->isOpen() ? $one->now() : null, 'rows' => $this->rows()->limit(80)->get(), 'may' => (bool) auth()->user()?->hasPermission('admin.bxsteps.update'),
            'counts' => ['ours' => Work::where('state', 'ours')->count(), 'wait' => Work::whereIn('state', ['customer', 'rests'])->count()],
            'lines' => $one ? $one->lines()->with('user')->orderBy('id')->get() : collect(),
            'usual' => $one?->track ? Works::usual($one->track)['steps'] : [],
            'tracks' => Track::orderBy('name')->pluck('name', 'id'), 'tracksAt' => TrackResource::getUrl(),
            'services' => $this->step === 'begin' ? $this->services() : collect(), 'chosen' => $this->service,
            'team' => User::whereNotNull('role_id')->get()->filter(fn (User $who): bool => $who->id !== $one?->staff_id && $who->id !== auth()->id() && $who->hasPermission('admin.bxsteps.view'))->values(),
        ];
    }
}
