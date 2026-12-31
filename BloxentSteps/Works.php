<?php

namespace Paymenter\Extensions\Others\BloxentSteps;

use App\Models\Notification;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\BloxentSteps\Models\Line;
use Paymenter\Extensions\Others\BloxentSteps\Models\Mark;
use Paymenter\Extensions\Others\BloxentSteps\Models\Track;
use Paymenter\Extensions\Others\BloxentSteps\Models\Work;

/** Everything that happens to a piece of work. All pages go through here. */
class Works
{
    /** No programs, no pages: what somebody opens here cannot do anything by itself. */
    public const string KINDS = 'png,jpg,jpeg,webp,gif,pdf,txt,csv,zip,doc,docx,odt,xls,xlsx,ods,mp3,mp4,psd,ai,ttf,otf,woff2';

    /** So many finished ones make a time that can be told. */
    public const int ENOUGH = 3;

    /** @var array<string, mixed> the settings of the extension */
    public static array $is = [];

    /** A service was paid or made: does it need work? */
    public static function paid(Service $service): void
    {
        if ($service->status !== Service::STATUS_ACTIVE || ! $service->user_id || Work::where('service_id', $service->id)->exists()) {
            return;
        }
        ($track = Track::for((int) $service->product_id)) && self::begin($service, $track);
    }

    public static function begin(Service $service, Track $track): ?Work
    {
        if (! $service->user_id || $track->steps === []) {
            return null;
        }
        $lock = Cache::lock("bxsteps-$service->id", 20);

        return $lock->block(10, fn (): ?Work => DB::transaction(function () use ($service, $track): ?Work {
            if (Work::where('service_id', $service->id)->whereIn('state', ['ours', 'customer', 'rests'])->exists()) {
                return null;
            }
            $language = auth()->id() === $service->user_id ? app()->getLocale() : null;
            $work = Work::create(['track_id' => $track->id, 'service_id' => $service->id, 'user_id' => $service->user_id, 'staff_id' => $track->staff_id, 'language' => $language ?: Work::where('user_id', $service->user_id)->whereNotNull('language')->latest('id')->value('language')]);
            foreach ($track->steps as $n => $step) {
                $work->marks()->create(['sort' => $n, 'step' => $step['key'] ?? null, 'kind' => isset(Track::KINDS[$step['kind'] ?? '']) ? $step['kind'] : 'team', 'is' => $step]);
            }
            self::enter($work->load('marks'), true);

            return $work;
        }));
    }

    /** The next step that is not done begins, or the work is done. */
    private static function enter(Work $work, bool $first = false, string $text = ''): void
    {
        $work->load('marks');
        $mark = $work->now();
        if (! $mark) {
            self::finish($work, $text);

            return;
        }
        $mark->update(['began_at' => now()]);
        $hours = (int) ($mark->is['hours'] ?? 0);
        $work->update(['state' => $mark->kind === 'team' ? 'ours' : 'customer', 'due_at' => $hours > 0 ? now()->addHours(min(8760, $hours)) : null, 'reminded_at' => null]);
        $told = $mark->kind !== 'team' || $first || ($mark->is['tells'] ?? true);
        $told && self::tell($work, fn (): string => __($mark->kind === 'team' ? ($first ? 'bxsteps::t.mail_began' : 'bxsteps::t.mail_step') : 'bxsteps::t.mail_you', ['name' => $work->called(), 'step' => $mark->called()]), fn (): string => implode("\n\n", array_filter([$text, $mark->hint()])));
        $mark->kind === 'team' && self::team($work, $first ? 'New work' : 'Your turn', $mark->called('en'));
    }

    /** The step that goes on is over. The owner of a shop may be a customer too, so the page says who speaks, not the account. */
    public static function next(Work $work, ?User $by, string $text = '', array $files = [], bool $customer = false): void
    {
        $mark = $work->load('marks')->now();
        if (! $mark || ! $work->isOpen()) {
            return;
        }
        if ($text !== '' || $files !== []) {
            self::say($work, $customer ? 'customer' : 'team', $text, $by?->id, $files);
        }
        self::close($mark, $by);
        self::enter($work, false, $customer ? '' : $text);
    }

    private static function close(Mark $mark, ?User $by): void
    {
        $mark->update(['ended_at' => now(), 'by_id' => $by?->id, 'minutes' => $mark->minutes + (int) ($mark->began_at?->diffInMinutes(now()) ?? 0)]);
    }

    /** Back to an earlier step, because something is missing or has to be done again. */
    public static function back(Work $work, Mark $to, ?User $by, string $text, array $files = [], bool $customer = false): bool
    {
        $now = $work->load('marks')->now();
        if ($to->work_id !== $work->id || ! in_array($work->state, ['ours', 'customer', 'rests', 'done'], true) || ($now && $to->sort >= $now->sort) || $to->ended_at === null) {
            return false;
        }
        DB::transaction(function () use ($work, $to, $now, $by, $text, $files, $customer): void {
            self::say($work, $customer ? 'customer' : 'team', $text, $by?->id, $files);
            if ($now) {
                $now->update(['minutes' => $now->minutes + (int) ($now->began_at?->diffInMinutes(now()) ?? 0), 'began_at' => null]);
            }
            $work->marks()->where('sort', '>=', $to->sort)->update(['ended_at' => null, 'by_id' => null]);
            $to->update(['rounds' => $to->rounds + 1]);
            $work->update(['done_at' => null]);
        });
        self::enter($work, false, $customer ? '' : $text);

        return true;
    }

    /** The customer wants something changed. It goes back to the last step the team did. */
    public static function change(Work $work, User $by, string $text, array $files = []): bool
    {
        $mark = $work->load('marks')->now();
        $limit = (int) ($mark?->is['rounds'] ?? 0);
        if ($mark?->kind !== 'show' || ($limit > 0 && $mark->rounds >= $limit)) {
            return false;
        }
        $to = $work->marks->filter(fn (Mark $one): bool => $one->sort < $mark->sort && $one->kind === 'team')->last();
        if (! $to) {
            return false;
        }
        $mark->update(['rounds' => $mark->rounds + 1]);

        return self::back($work, $to, $by, $text, $files, true);
    }

    /** What the customer gives. @param array<int, mixed> $given by the number of the question */
    public static function give(Work $work, User $by, array $given, array $files): void
    {
        $mark = $work->load('marks')->now();
        if ($mark?->kind !== 'ask') {
            return;
        }
        $was = (array) $mark->answers;
        $out = [];
        foreach ($mark->asks() as $n => $ask) {
            $out[$n] = $ask['type'] === 'file' ? [...(array) ($was[$n] ?? []), ...self::keep($files[$n] ?? [])] : (trim((string) ($given[$n] ?? '')) ?: ($ask['type'] === 'secret' ? ($was[$n] ?? '') : ''));
        }
        $mark->update(['answers' => $out]);
        self::next($work, $by, customer: true);
    }

    public static function say(Work $work, string $who, string $text, ?int $by, array $files = []): Line
    {
        return $work->lines()->create(['who' => $who, 'text' => $text ?: null, 'user_id' => $by, 'mark_id' => $work->marks->first(fn (Mark $one): bool => $one->ended_at === null)?->id, 'files' => self::keep($files) ?: null]);
    }

    /** Between the steps: a word to the other side. */
    public static function word(Work $work, User $by, string $text, array $files = [], bool $customer = false): void
    {
        self::say($work, $customer ? 'customer' : 'team', $text, $by->id, $files);
        $customer ? self::team($work, 'A word from the customer', $text) : self::tell($work, fn (): string => __('bxsteps::t.mail_word', ['name' => $work->called()]), fn (): string => $text);
    }

    private static function finish(Work $work, string $text = ''): void
    {
        $work->update(['state' => 'done', 'done_at' => now(), 'due_at' => null]);
        self::burn($work);
        // Days somebody paid for should not run while we were still working on it. The time we waited for them is not counted.
        $service = $work->service?->fresh();
        if ($work->days_given === null) {
            $days = $work->track?->counts_later && $service?->expires_at && $service->status === Service::STATUS_ACTIVE ? intdiv(max(0, (int) $work->created_at->diffInMinutes(now()) - (int) $work->marks()->where('kind', '!=', 'team')->sum('minutes')), 1440) : 0;
            $days > 0 && $service->update(['expires_at' => $service->expires_at->copy()->addDays($days)]);
            $work->update(['days_given' => $days]);
        }
        self::tell($work, fn (): string => __('bxsteps::t.mail_done', ['name' => $work->called()]), fn (): string => $text);
    }

    /** Passwords somebody gave us are gone when we no longer need them. */
    public static function burn(Work $work): void
    {
        foreach ($work->marks()->whereNotNull('answers')->get() as $mark) {
            $asks = $mark->asks();
            $was = (array) $mark->answers;
            $new = array_map(fn ($value, $n) => ($asks[$n]['type'] ?? '') === 'secret' && $value !== '' ? false : $value, $was, array_keys($was));
            $new === array_values($was) || $mark->update(['answers' => $new]);
        }
    }

    public static function stop(Work $work): void
    {
        if ($work->isOpen()) {
            $work->update(['state' => 'stopped', 'due_at' => null]);
            self::burn($work);
        }
    }

    /** It waits for something outside, such as a part or a third person. The clock of the step stands still. */
    public static function rest(Work $work, bool $on, string $text, User $by): void
    {
        $mark = $work->load('marks')->now();
        if (! $mark || $on === ($work->state === 'rests') || ! $work->isOpen()) {
            return;
        }
        if ($on) {
            $mark->update(['minutes' => $mark->minutes + (int) ($mark->began_at?->diffInMinutes(now()) ?? 0), 'began_at' => null]);
            $text !== '' && self::word($work, $by, $text);
            $work->update(['state' => 'rests', 'due_at' => null]);

            return;
        }
        $mark->update(['began_at' => now()]);
        $work->update(['state' => $mark->kind === 'team' ? 'ours' : 'customer']);
    }

    /**
     * How long the whole of it usually takes, and each step, in hours. Null until enough were done.
     *
     * @return array{whole: ?float, steps: array<string, float>}
     */
    public static function usual(Track $track): array
    {
        return Cache::remember("bxsteps-usual-$track->id", 600, function () use ($track): array {
            $done = Work::with('marks')->where('track_id', $track->id)->where('state', 'done')->latest('done_at')->limit(50)->get();
            $steps = $done->flatMap->marks->groupBy('step')->filter(fn ($some, $key): bool => $key !== '' && $some->count() >= self::ENOUGH)->map(fn ($some): float => round($some->median('minutes') / 60, 2))->all();

            return ['whole' => $done->count() >= self::ENOUGH ? round((float) $done->map(fn (Work $one): float => $one->created_at->diffInMinutes($one->done_at))->median() / 60, 2) : null, 'steps' => $steps];
        });
    }

    /** When it will probably be done: what is left, by how long it took others. */
    public static function ahead(Work $work): ?\Illuminate\Support\Carbon
    {
        if (! $work->track?->shows_time || $work->state !== 'ours' && $work->state !== 'customer') {
            return null;
        }
        $usual = self::usual($work->track)['steps'];
        $left = 0.0;
        foreach ($work->marks->whereNull('ended_at') as $mark) {
            if (! isset($usual[$mark->step])) {
                return null;
            }
            $gone = $mark->began_at ? ($mark->minutes + $mark->began_at->diffInMinutes(now())) / 60 : 0;
            $left += max(0, $usual[$mark->step] - $gone);
        }

        return now()->addMinutes((int) round($left * 60));
    }

    /** A day as people write it in their language. */
    public static function day(\Carbon\CarbonInterface $at, bool $time = false): string
    {
        return $at->locale(app()->getLocale())->isoFormat($time ? 'LLL' : 'LL');
    }

    /** In words people use: some hours, or days. */
    public static function long(float $hours): string
    {
        return $hours < 1 ? __('bxsteps::t.under_hour') : ($hours < 36 ? trans_choice('bxsteps::t.hours', $n = (int) ceil($hours), ['n' => $n]) : trans_choice('bxsteps::t.days', $n = (int) ceil($hours / 24), ['n' => $n]));
    }

    /** Every hour: remind the customer once, and the team of what is late. */
    public static function tick(): void
    {
        foreach (Work::with(['marks', 'service.product', 'user'])->whereIn('state', ['ours', 'customer'])->whereNotNull('due_at')->where('due_at', '<', now())->whereNull('reminded_at')->get() as $work) {
            rescue(function () use ($work): void {
                $work->update(['reminded_at' => now()]);
                $mark = $work->now();
                $work->state === 'customer' ? self::tell($work, fn (): string => __('bxsteps::t.mail_wait', ['name' => $work->called()]), fn (): string => (string) $mark?->called()) : self::team($work, 'Late', (string) $mark?->called('en'));
            });
        }
        // The service ended while the work went on.
        Work::with('service')->whereIn('state', ['ours', 'customer', 'rests'])->get()->filter(fn (Work $one): bool => $one->service?->status === Service::STATUS_CANCELLED)->each(fn (Work $one) => self::stop($one));
    }

    public static function drop(Work $work): void
    {
        foreach ($work->lines as $line) {
            Storage::delete(array_column($line->files ?? [], 'path'));
        }
        foreach ($work->marks as $mark) {
            foreach ($mark->asks() as $n => $ask) {
                $ask['type'] === 'file' && Storage::delete(array_column((array) ($mark->answers[$n] ?? []), 'path'));
            }
        }
        $work->delete();
    }

    /** @param array<UploadedFile> $files */
    private static function keep(array $files): array
    {
        $out = [];
        foreach (array_slice(array_values($files), 0, 10) as $one) {
            $kind = strtolower($one->getClientOriginalExtension());
            $is = ['name' => mb_substr(basename($one->getClientOriginalName()), -120), 'mime' => (string) $one->getMimeType(), 'size' => (int) $one->getSize()];
            $path = in_array($kind, explode(',', self::KINDS), true) ? $one->storeAs('steps', Str::ulid().'.'.$kind) : false;
            $path && $out[] = ['path' => $path] + $is;
        }

        return $out;
    }

    /** To the customer, by mail and with the bell of the shop, in their language. */
    private static function tell(Work $work, \Closure $title, \Closure $text): void
    {
        if (! $user = $work->user) {
            return;
        }
        $was = app()->getLocale();
        app()->setLocale($language = $work->language ?: (string) (config('settings.app_language') ?: config('app.locale')));
        try {
            [$title, $text, $go, $to] = [$title(), $text(), __('bxsteps::t.mail_go'), route('bxsteps.work', $work)];
            config('settings.mail_disable') || Mail::to($user->email)->queue((new StepsMail($title, $text, $to, $go))->locale($language));
            Notification::create(['user_id' => $user->id, 'title' => mb_substr($title, 0, 190), 'body' => mb_substr($text, 0, 200), 'url' => $to]);
        } catch (\Throwable $e) {
            report($e);
        } finally {
            app()->setLocale($was);
        }
    }

    private static function team(Work $work, string $title, string $text): void
    {
        $to = $work->staff?->hasPermission('admin.bxsteps.view') ? $work->staff->email : trim((string) (self::$is['mail'] ?? ''));
        if ($to && filter_var($to, FILTER_VALIDATE_EMAIL) && ! config('settings.mail_disable') && $work->staff_id !== auth()->id()) {
            rescue(fn () => Mail::to($to)->queue(new StepsMail("$title: ".$work->called(), mb_substr($text, 0, 600), url('/admin/bloxent-steps?work='.$work->id), 'Open the work')));
        }
    }
}
