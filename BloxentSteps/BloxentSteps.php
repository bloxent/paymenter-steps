<?php

namespace Paymenter\Extensions\Others\BloxentSteps;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Helpers\ExtensionHelper;
use App\Livewire\Dashboard;
use App\Livewire\Products\Show as ProductPage;
use App\Livewire\Services\Show as ServicePage;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentSteps\Livewire\Follow;
use Paymenter\Extensions\Others\BloxentSteps\Livewire\Short;
use Paymenter\Extensions\Others\BloxentSteps\Models\Line;
use Paymenter\Extensions\Others\BloxentSteps\Models\Track;
use Paymenter\Extensions\Others\BloxentSteps\Models\Work;

use function Livewire\on;

#[ExtensionMeta(
    name: 'Steps',
    description: 'Work you do by hand, step by step: customers follow it like a parcel, give what you need, and say yes to the result.',
    version: '1.0.1',
    author: 'Bloxent by Zrzur',
    url: 'https://github.com/bloxent/paymenter-steps',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMjggMTI4IiBmaWxsPSJub25lIj48cGF0aCBkPSJNOSA5N0g0NFY3M0g4MFY0OUgxMTlWMTE1SDlaIiBmaWxsPSIjOEU4N0UwIiBzdHJva2U9IiM4RTg3RTAiIHN0cm9rZS13aWR0aD0iOSIgc3Ryb2tlLWxpbmVqb2luPSJyb3VuZCIvPjxyZWN0IHg9IjE2IiB5PSIxMDIiIHdpZHRoPSIyMCIgaGVpZ2h0PSI3IiByeD0iMy41IiBmaWxsPSIjRUFFNkZDIi8+PHJlY3QgeD0iNTIiIHk9Ijc4IiB3aWR0aD0iMjAiIGhlaWdodD0iNyIgcng9IjMuNSIgZmlsbD0iI0VBRTZGQyIvPjxyZWN0IHg9Ijg5IiB5PSI1NCIgd2lkdGg9IjIwIiBoZWlnaHQ9IjciIHJ4PSIzLjUiIGZpbGw9IiNFQUU2RkMiLz48cmVjdCB4PSI4MyIgeT0iNiIgd2lkdGg9IjM0IiBoZWlnaHQ9IjM1IiByeD0iOSIgZmlsbD0iI0YyQUI2MiIvPjxyZWN0IHg9Ijk1IiB5PSI2IiB3aWR0aD0iMTAiIGhlaWdodD0iMTQiIHJ4PSIzIiBmaWxsPSIjRkZEOEFFIi8+PC9zdmc+Cg==',
)]
class BloxentSteps extends Extension
{
    private const string PATH = 'extensions/Others/BloxentSteps/database/migrations';

    public function getConfig($values = []): array
    {
        return [
            ['name' => 'product', 'type' => 'checkbox', 'label' => 'Show the steps on the page of the product', 'description' => 'With the time it usually takes, as soon as three were finished.', 'default' => true, 'required' => false],
            ['name' => 'mail', 'type' => 'text', 'label' => 'Tell this address about work nobody has taken', 'placeholder' => 'work@example.com', 'required' => false],
        ];
    }

    public function boot(): void
    {
        Works::$is = ['product' => (bool) ($this->config('product') ?? true), 'mail' => $this->config('mail')];
        View::addNamespace('bxsteps', __DIR__.'/resources/views');
        Lang::addNamespace('bxsteps', __DIR__.'/lang');
        Livewire::component('bxsteps.follow', Follow::class);
        Livewire::component('bxsteps.short', Short::class);
        foreach ([Track::class, Work::class] as $one) {
            Gate::policy($one, StepsPolicy::class);
        }
        Event::listen('permissions', fn (): array => ['admin.bxsteps.view' => 'See the work and what customers gave for it', 'admin.bxsteps.update' => 'Do the work: finish steps, write to customers, change the steps of a product']);

        Route::middleware(['web', 'auth'])->group(function (): void {
            Route::get('/work/{work}', Follow::class)->whereNumber('work')->name('bxsteps.work');
            Route::get('/work-file/{line}/{number}', [Door::class, 'line'])->whereNumber(['line', 'number'])->name('bxsteps.line');
            Route::get('/work-given/{mark}/{ask}/{number}', [Door::class, 'answer'])->whereNumber(['mark', 'ask', 'number'])->name('bxsteps.answer');
        });

        // The work begins when the service is paid, and ends with it.
        Event::listen(['eloquent.created: '.Service::class, 'eloquent.updated: '.Service::class], function (Service $service): void {
            if (! $service->wasRecentlyCreated && ! $service->wasChanged('status')) {
                return;
            }
            $id = $service->id;
            DB::afterCommit(function () use ($id): void {
                $service = Service::find($id);
                if ($service?->status === Service::STATUS_ACTIVE) {
                    rescue(fn () => Works::paid($service));
                } elseif ($service?->status === Service::STATUS_CANCELLED) {
                    Work::where('service_id', $id)->get()->each(fn (Work $one) => Works::stop($one));
                }
            });
        });

        on('render', function ($component): ?\Closure {
            if ($component instanceof ProductPage) {
                $track = Works::$is['product'] ? Track::for((int) $component->product->id) : null;
                $view = $track ? fn () => view('bxsteps::on-product', ['track' => $track, 'usual' => $track->shows_time ? Works::usual($track)['whole'] : null]) : null;

                return $view ? function (string $html, callable $replace) use ($view): void {
                    if (($at = strrpos($html, '</')) !== false) {
                        $replace(substr($html, 0, $at).$view()->render().substr($html, $at));
                    }
                } : null;
            }
            if (! Auth::check() || ! ($component instanceof Dashboard || $component instanceof ServicePage)) {
                return null;
            }
            $service = $component instanceof ServicePage ? (int) $component->service->id : null;

            return Short::rows($service)->exists() ? function (string $html, callable $replace) use ($service): void {
                if (preg_match('/^\s*<[a-z][^>]*>/i', $html, $start)) {
                    $replace($start[0].view('bxsteps::on-page', ['service' => $service])->render().substr($html, strlen($start[0])));
                }
            } : null;
        });

        Event::listen('bxguard.data', fn (User $user): array => ['work' => Work::with(['marks', 'lines', 'service.product'])->where('user_id', $user->id)->get()->map(fn (Work $one): array => [
            'work' => $one->called(), 'since' => (string) $one->created_at, 'done' => (string) $one->done_at,
            'given' => $one->marks->flatMap(fn ($mark) => collect($mark->asks())->reject(fn (array $ask): bool => $ask['type'] === 'secret')->map(fn (array $ask, int $n): array => ['asked' => Track::word($ask['names']), 'given' => $ask['type'] === 'file' ? array_column((array) ($mark->answers[$n] ?? []), 'name') : ($mark->answers[$n] ?? null)]))->values()->all(),
            'lines' => $one->lines->where('who', '!=', 'note')->map(fn (Line $line): array => ['from' => $line->who, 'text' => $line->text, 'at' => (string) $line->created_at])->values()->all(),
        ])->all()]);
        Event::listen('bxguard.forget', fn (User $user) => Work::where('user_id', $user->id)->get()->each(fn (Work $one) => Works::drop($one)));

        if (app()->runningInConsole()) {
            Schedule::call(fn () => Works::tick())->name('bxsteps-tick')->hourly()->withoutOverlapping(30)->onOneServer();
        }
    }

    public function installed(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function upgraded($old = null): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function uninstalled(): void
    {
        Storage::deleteDirectory('steps');
        ExtensionHelper::rollbackMigrations(self::PATH);
    }
}
