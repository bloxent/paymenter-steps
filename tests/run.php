<?php
// tests/run.php: runs in a Paymenter with this extension in place, everything is rolled back at the end. Started by tests/run.sh.
chdir('/app');
require '/app/vendor/autoload.php';
require '/tmp/bx-assert.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Jobs\Server\{SuspendJob, UnsuspendJob};
use App\Models\{Category, Currency, Invoice, Order, Product, Role, Service, Ticket, User};
use Illuminate\Http\{Request, UploadedFile};
use Illuminate\Support\Facades\{Auth, Bus, Cache, DB, Event, Mail, Notification, RateLimiter, Schema, Storage};
use Illuminate\Support\{Once, Str};
use Livewire\Livewire;

use Paymenter\Extensions\Others\BloxentSteps\{Door, Samples, StepsMail, Works};
use Paymenter\Extensions\Others\BloxentSteps\Admin\Pages\Board;
use Paymenter\Extensions\Others\BloxentSteps\Admin\Resources\TrackResource;
use Paymenter\Extensions\Others\BloxentSteps\Admin\Resources\TrackResource\Pages\{CreateTrack, EditTrack, ListTracks};
use Paymenter\Extensions\Others\BloxentSteps\Livewire\{Follow, Short};
use Paymenter\Extensions\Others\BloxentSteps\Models\{Line, Mark, Track, Work};

$good = $bad = 0;
function is(string $what, mixed $want, mixed $got): void
{
    global $good, $bad;
    if ($want === $got) { $good++; return; }
    $bad++; echo "WRONG  $what\n       want ".json_encode($want, 320)."\n       got  ".Str::limit(json_encode($got, 320), 500)."\n";
}
function has(string $what, string $needle, string $in, bool $want = true): void { is($what, $want, str_contains(html_entity_decode($in, ENT_QUOTES), $needle)); }

if (! Schema::hasTable('ext_bloxent_steps_works')) { echo "Turn the extension on first.\n"; exit(1); }
$app->instance('db.transactions', $tm = new Illuminate\Foundation\Testing\DatabaseTransactionsManager([DB::getDefaultConnection()])); DB::connection()->setTransactionManager($tm);
DB::beginTransaction();
$end = fn () => (function () { [$all, $this->terminatingCallbacks] = [$this->terminatingCallbacks, []]; foreach ($all as $one) $this->call($one); })->call(app());
Event::listen(Illuminate\Foundation\Events\Terminating::class, $end);
try {
    Mail::fake(); Bus::fake([SuspendJob::class, UnsuspendJob::class]); Storage::fake(config('filesystems.default')); Cache::setDefaultDriver('array'); config(['cache.limiter' => 'array', 'settings.mail_disable' => false, 'settings.mail_must_verify' => false, 'settings.app_language' => 'en']);
    // A shop whose theme was never built has no list of files. The pages are the same without it.
    app()->instance(Illuminate\Foundation\Vite::class, new class extends Illuminate\Foundation\Vite { public function __invoke($entrypoints, $buildDirectory = null) { return new Illuminate\Support\HtmlString(''); } public function asset($asset, $buildDirectory = null) { return ''; } });
    Track::query()->delete(); Work::query()->delete(); Works::$is = ['product' => true, 'mail' => 'work@example.com'];
    $code = Currency::first()->code; config(['settings.default_currency' => $code]);
    $cat = Category::create(['name' => 'T', 'slug' => 't-'.Str::lower(Str::random(6))]);
    $make = fn (string $name) => tap(Product::create(['name' => $name, 'slug' => 'b-'.Str::lower(Str::random(8)), 'category_id' => $cat->id]), fn ($p) => $p->plans()->create(['name' => 'm', 'type' => 'recurring', 'billing_period' => 1, 'billing_unit' => 'month'])->prices()->create(['price' => 5, 'currency_code' => $code]));
    $product = $make('Oak'); $other = $make('Pine');
    $person = fn (?int $role = null, string $name = 'Anna') => tap(User::withoutEvents(fn () => User::create(['first_name' => $name, 'last_name' => 'Lang', 'email' => strtolower(Str::random(12)).'@example.com', 'password' => 'x', 'role_id' => $role])), fn ($u) => DB::table('users')->where('id', $u->id)->update(['email_verified_at' => now()]))->fresh();
    $service = fn (User $u, string $status = 'pending', ?Product $p = null) => Order::create(['user_id' => $u->id, 'currency_code' => $code])->services()->create(['user_id' => $u->id, 'product_id' => ($p ?? $product)->id, 'plan_id' => ($p ?? $product)->plans()->first()->id, 'status' => $status, 'quantity' => 1, 'price' => 5, 'currency_code' => $code, 'expires_at' => now()->addDays(20)])->fresh();
    $as = function (?User $u): void { Once::flush(); session()->flush(); $u ? Auth::login($u) : Auth::logout(); Once::flush(); };
    $role = fn (array $may) => Role::create(['name' => 'R'.Str::random(5), 'permissions' => $may])->id;
    $chief = $person($role(['*']), 'Chief'); $reads = $person($role(['admin.bxsteps.view']), 'Reads'); $none = $person($role(['admin.users.view']), 'None');
    $mails = fn (string $to) => Mail::queued(StepsMail::class, fn ($m) => $m->hasTo($to));
    $anna = $person(); $bob = $person(null, 'Bob');

    // Ready ways, in all languages
    foreach (array_keys(Samples::ALL) as $key) foreach (Samples::steps($key) as $n => $step) { is("sample $key $n has seven names", 7, count(array_filter($step['names'], fn ($x) => $x && ! str_contains($x, 'bxsteps')))); is("sample $key $n has seven hints", 7, count(array_filter($step['hints'], fn ($x) => $x && ! str_contains($x, 'bxsteps')))); foreach ($step['asks'] as $ask) is("sample $key $n asks in seven", 7, count(array_filter($ask['names'], fn ($x) => $x && ! str_contains($x, 'bxsteps')))); }

    $track = Track::create(['name' => 'By hand', 'products' => [$product->id], 'steps' => [
        ['kind' => 'ask', 'names' => ['en' => 'Wishes', 'de' => 'Wünsche'], 'hints' => ['en' => 'Tell us'], 'hours' => 24, 'asks' => [['type' => 'line', 'needed' => true, 'names' => ['en' => 'Server name']], ['type' => 'choice', 'needed' => true, 'names' => ['en' => 'Size'], 'choices' => ['Small, light', 'Big "one"']], ['type' => 'file', 'needed' => true, 'names' => ['en' => 'Logo']], ['type' => 'secret', 'needed' => false, 'names' => ['en' => 'Old password']]]],
        ['kind' => 'team', 'names' => ['en' => 'Build'], 'hours' => 48, 'for_team' => 'Use rack four', 'tells' => true],
        ['kind' => 'show', 'names' => ['en' => 'Your yes'], 'rounds' => 1],
        ['kind' => 'team', 'names' => ['en' => 'Hand over'], 'tells' => false],
    ]]);
    is('every step has a key', 4, count(array_unique(array_column($track->fresh()->steps, 'key'))));
    $was = array_column($track->steps, 'key'); $track->update(['steps' => [...$track->steps, $track->steps[0]]]); is('a copied step has a key of its own', 5, count(array_unique(array_column($track->steps, 'key')))); $track->update(['steps' => array_slice($track->steps, 0, 4)]); is('keys stay', $was, array_column($track->steps, 'key'));
    is('found by product', $track->id, Track::for($product->id)?->id); is('not by another', null, Track::for($other->id)?->id);
    $track->update(['products' => [(string) $product->id]]); is('found when kept as text', $track->id, Track::for($product->id)?->id); $track->update(['products' => [$product->id]]);
    $track->update(['is_on' => false]); is('off is off', null, Track::for($product->id)); $track->update(['is_on' => true]);

    // The payment begins it
    $one = $service($anna); is('not before the payment', 0, Work::count());
    $as($anna); $one->update(['status' => 'active']); $end();
    is('the payment begins it', 1, Work::count()); $work = Work::first();
    is('its steps are a copy', 4, $work->marks()->count()); is('the customer comes first', 'customer', $work->state); is('until', true, $work->due_at?->between(now()->addHours(23), now()->addHours(25)));
    is('one mail', 1, $mails($anna->email)->count()); is('its title', "Oak #$one->id: your turn, “Wishes”", $mails($anna->email)->first()?->title); has('its hint', 'Tell us', $mails($anna->email)->first()?->said ?? '');
    is('and the bell', 1, App\Models\Notification::where('user_id', $anna->id)->where('url', 'like', '%/work/%')->count());
    $one->fresh()->update(['status' => 'suspended']); $one->fresh()->update(['status' => 'active']); $end(); is('not a second time', 1, Work::count());
    $service($bob, 'active', $other); $end(); is('a product without a way', 1, Work::count());
    $made = $service($bob, 'active'); $end(); is('made as active counts too', 2, Work::count()); $bobs = Work::where('service_id', $made->id)->first();

    // Who may see it
    $http = function (string $to) use ($app) { $u = Auth::user(); Once::flush(); Auth::forgetGuards(); session()->flush(); Filament\Facades\Filament::setCurrentPanel(null); if ($u) { Auth::login($u); session(['user_session' => App\Models\UserSession::create(['user_id' => $u->id, 'ip_address' => '192.0.2.1', 'user_agent' => 'x', 'last_activity' => now()])->ulid]); } $r = Request::create($to); $r->setLaravelSession(session()->driver()); $out = $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($r); Once::flush(); Auth::forgetGuards(); $u && Auth::login($u); return $out; };
    is('the page opens', 200, $http("/work/$work->id")->getStatusCode()); is('of another person not', 404, $http("/work/$bobs->id")->getStatusCode());
    $as(null); is('without sign-in: to the login', 302, $http("/work/$work->id")->getStatusCode()); $as($anna);

    // The customer gives
    $page = fn () => Livewire::test(Follow::class, ['work' => $work->fresh()]);
    $p = $page(); foreach (['Wishes', 'Tell us', 'Server name', 'Size', 'Big "one"', 'Logo', 'Old password', 'deleted as soon as'] as $word) has("the page shows $word", $word, $p->html());
    has('not what is for the team', 'rack four', $p->html(), false);
    $p->call('give')->assertHasErrors(['given.0', 'given.1', 'sent.2']); is('nothing passed on', 'customer', $work->fresh()->state);
    $p->set('given.0', 'Kiesel')->set('given.1', 'Huge')->set('sent.2', [UploadedFile::fake()->image('logo.png')])->call('give')->assertHasErrors(['given.1']);
    $page()->set('given.0', 'K')->set('given.1', 'Small, light')->set('sent.2', [UploadedFile::fake()->create('a.php', 2)])->call('give')->assertHasErrors(['sent.2.0']);
    $p->set('given.1', 'Small, light')->set('given.3', 'pw-93-geheim')->call('give')->assertHasNoErrors();
    $work = $work->fresh(); is('now it is ours', 'ours', $work->state); $mark = $work->marks[0]; is('what was given', ['Kiesel', 'Small, light', 'logo.png', 'pw-93-geheim'], [$mark->answers[0], $mark->answers[1], $mark->answers[2][0]['name'], $mark->answers[3]]);
    is('kept encrypted', false, str_contains((string) DB::table('ext_bloxent_steps_marks')->where('id', $mark->id)->value('answers'), 'geheim')); is('the team knows', 1, $mails('work@example.com')->filter(fn ($m) => $m->title === "Your turn: Oak #$one->id")->count());
    is('and never by mail', 0, Mail::queued(StepsMail::class, fn ($m) => str_contains($m->said.$m->title, 'geheim'))->count());
    has('the page does not say it either', 'geheim', $page()->html(), false); is('language remembered', 'en', $work->language);
    $door = function (string $to) use ($http) { $r = $http($to); return $r->getStatusCode(); };
    is('own file', 200, $door("/work-given/$mark->id/2/0")); is('a file that is none', 404, $door("/work-given/$mark->id/0/0")); is('a file that is not there', 404, $door("/work-given/$mark->id/2/7")); $as($bob); is('not for others', 404, $door("/work-given/$mark->id/2/0")); $as($reads); is('for the team', 200, $door("/work-given/$mark->id/2/0")); $as($none); is('not for every role', 404, $door("/work-given/$mark->id/2/0"));

    // The team works
    $as($reads); $board = fn (?int $id = null) => Livewire::test(Board::class, $id ? ['work' => $id] : [])->set('work', $id);
    $b = $board($work->id); foreach (['Build', 'Use rack four', 'Kiesel', 'Small, light', 'logo.png', 'Your turn'] as $word) has("the board shows $word", $word, $b->html()); has('reading only', 'Step is done', $b->html(), false);
    $b->call('finish')->assertForbidden(); foreach (['say', 'skip', 'goBack', 'take', 'rest', 'stop', 'drop', 'begin'] as $may) $board($work->id)->call($may)->assertForbidden(); $board($work->id)->call('give', $chief->id)->assertForbidden();
    $as($none); is('no page without the right', false, Board::canAccess()); $as($anna); is('nor for customers', false, Board::canAccess()); $as($chief); is('the badge', '1', Board::getNavigationBadge());
    $b = $board($work->id); has('the button', 'Step is done', $b->html());
    $b->set('to', 'note')->set('text', 'She is nice')->call('say'); is('a note', 'note', $work->lines()->latest('id')->first()->who); $as($anna); has('she does not read it', 'She is nice', $page()->html(), false); $noteLine = $work->lines()->latest('id')->first(); $as($chief);
    $b = $board($work->id)->set('text', 'Question')->call('say'); $as($anna); has('she reads the word', 'Question', $page()->html()); is('and gets a mail', 1, $mails($anna->email)->filter(fn ($m) => $m->title === "A word about Oak #$one->id")->count());
    $page()->set('text', 'Answer <b>x</b> https://example.com/a?b=1&c=2.')->call('say')->assertHasNoErrors(); $h = $work->lines()->latest('id')->first()->html()->toHtml(); has('escaped', '<b>x</b>', $work->lines()->latest('id')->first()->html()->toHtml() === $h ? strip_tags($h, '<b>') : '', true); is('no tag goes through', false, str_contains($h, '<b>')); has('a link', 'href="https://example.com/a?b=1&c=2"', $h);
    $page()->set('text', '')->call('say')->assertHasErrors('text');

    $this_ = $work->marks[1]; $this_->update(['began_at' => now()->subHours(30)]); $as($chief);
    $board($work->id)->set('text', 'Here it is')->set('files', [UploadedFile::fake()->image('draft.png')])->call('finish')->assertHasNoErrors();
    $work = $work->fresh(); is('her turn again', 'customer', $work->state); is('taken by who did it', $chief->id, $work->staff_id); is('time measured', 1800, $work->marks[1]->minutes); is('by whom', $chief->id, $work->marks[1]->by_id);
    has('the text is in the mail', 'Here it is', $mails($anna->email)->last()->said);
    $as($anna); $h = $page()->html(); foreach (['Your yes', 'Here it is', 'draft.png', 'Yes, like this', 'I want something changed', 'one more time'] as $word) has("she sees $word", $word, $h);
    $line = $work->lines()->whereNotNull('files')->latest('id')->first(); is('its file', 200, $door("/work-file/$line->id/0")); $noteLine->update(['files' => $line->files]); is('a file of a note not', 404, $door("/work-file/$noteLine->id/0")); $as($chief); is('the team may', 200, $door("/work-file/$noteLine->id/0")); $as($anna);

    // Something changed
    $page()->set('changes', true)->set('text', 'Bigger please')->call('change')->assertHasNoErrors(); $work = $work->fresh();
    is('back to the team', 'ours', $work->state); is('at the step before', 'Build', $work->load('marks')->now()->called()); is('counted', [0, 1, 1, 0], $work->marks->pluck('rounds')->all()); is('the time stays', 1800, $work->marks[1]->minutes);
    $as($chief); $board($work->id)->call('finish'); $as($anna); $work = $work->fresh(); is('she looks again', 'customer', $work->state); has('no more changes', 'I want something changed', $page()->html(), false);
    $page()->set('text', 'Once more')->call('change')->assertHasErrors('text'); is('still hers', 'customer', $work->fresh()->state);
    is('another person cannot say yes', false, Works::change($bobs->fresh(), $bob, 'x'));

    // Resting, going back, being late
    $as($chief); $board($work->id)->call('rest'); is('rests', 'rests', $work->fresh()->state); $as($anna); $page()->call('yes'); is('no yes while it rests', 'rests', $work->fresh()->state); has('it says so', 'Rests for the moment', $page()->html());
    $as($chief); $board($work->id)->call('rest'); is('goes on', 'customer', $work->fresh()->state);
    $b = $board($work->id)->set('back', $work->marks[0]->id)->call('goBack')->assertHasErrors('text'); $b->set('text', 'Logo is too small')->call('goBack')->assertHasNoErrors(); $work = $work->fresh(); is('back at the first', ['customer', 'Wishes'], [$work->state, $work->load('marks')->now()->called()]);
    $as($anna); $p = $page(); is('her words are still there', 'Kiesel', $p->get('given.0')); is('not the secret', '', $p->get('given.3')); has('her file too', 'logo.png', $p->html()); $p->call('give')->assertHasNoErrors(); $work = $work->fresh(); is('without sending all again', ['ours', 'pw-93-geheim', 1], [$work->state, $work->marks[0]->answers[3], count($work->marks[0]->answers[2])]);
    is('not forward', false, Works::back($work, $work->marks[3], $chief, 'x')); is('not of other work', false, Works::back($work, $bobs->marks[0], $chief, 'x'));
    $bobs->update(['due_at' => now()->subMinute()]); $work->update(['due_at' => now()->subMinute()]); $before = $mails($bob->email)->count(); Works::tick(); is('he is reminded', $before + 1, $mails($bob->email)->count()); is('with its title', "Oak #$made->id waits for you", $mails($bob->email)->last()->title); Works::tick(); is('once', $before + 1, $mails($bob->email)->count());
    $as($chief); is('red when late', 'danger', Board::getNavigationBadgeColor()); has('late in the list', ', late', $board()->html());

    // The end
    $board($work->id)->call('finish'); $as($anna); $page()->call('yes'); $as($chief); $work->refresh(); is('the last step', 'ours', $work->state); $count = $mails($anna->email)->count();
    is('a quiet step sends nothing', 0, $mails($anna->email)->filter(fn ($m) => str_contains($m->title, 'Hand over'))->count());
    DB::table('ext_bloxent_steps_works')->where('id', $work->id)->update(['created_at' => now()->subDays(5)]); $work->marks()->where('sort', 0)->update(['minutes' => 2 * 1440]); $was = $one->fresh()->expires_at;
    $board($work->id)->set('text', 'Have fun')->call('finish'); $work = $work->fresh(); is('done', 'done', $work->state); is('one last mail', $count + 1, $mails($anna->email)->count()); is('its title', "Oak #$one->id is ready", $mails($anna->email)->last()->title);
    is('the days we worked are given back, hers not', 3, (int) round($was->diffInDays($one->fresh()->expires_at))); is('kept in the work', 3, $work->days_given); is('the password is gone', false, $work->marks[0]->answers[3]); is('the name not', 'Kiesel', $work->marks[0]->answers[0]);
    $as($anna); has('she sees the days', '3 days were added', $page()->html()); $page()->set('text', 'Hello')->call('say'); is('nothing more to say when it is over', 0, $work->lines()->where('text', 'Hello')->count());
    $as($chief); $board($work->id)->set('back', $work->marks[3]->id)->set('text', 'One thing more')->call('goBack'); is('opened again', 'ours', $work->fresh()->state); $board($work->id)->call('finish'); is('no days twice', $was->copy()->addDays(3)->toDateString(), $one->fresh()->expires_at->toDateString());

    // How long it takes
    is('not known from one', ['whole' => null, 'steps' => []], Works::usual($track)); is('so no date', null, Works::ahead($bobs->fresh()));
    foreach ([2, 4, 6] as $days) { $s = $service($anna, 'active'); $end(); $w = Work::where('service_id', $s->id)->first(); foreach ($w->marks as $m) $m->update(['began_at' => now()->subDays(2), 'ended_at' => now(), 'minutes' => $days * 360]); DB::table('ext_bloxent_steps_works')->where('id', $w->id)->update(['state' => 'done', 'created_at' => now()->subDays($days), 'done_at' => now()]); }
    $work->update(['state' => 'stopped']); Cache::flush(); $usual = Works::usual($track); is('known from three', 96.0, (float) $usual['whole']); is('and each step', 4, count($usual['steps'])); is('a step', 24.0, (float) $usual['steps'][$track->steps[1]['key']]);
    $ahead = Works::ahead($bobs->fresh()); is('a date', true, $ahead?->between(now()->addHours(90), now()->addHours(97))); $as($bob); has('he sees it', 'Probably ready', Livewire::test(Follow::class, ['work' => $bobs->fresh()])->html()); $track->update(['shows_time' => false]); is('not when it is off', null, Works::ahead($bobs->fresh())); $track->update(['shows_time' => true]);
    foreach (['en' => '4 days', 'ar' => '4 أيام', 'ru' => '4 дн.', 'zh' => '4 天'] as $l => $want) { app()->setLocale($l); is("long $l", $want, Works::long(90)); } app()->setLocale('en'); is('hours', '5 hours', Works::long(4.2)); is('short', 'less than an hour', Works::long(.4));

    // On the pages of the shop
    has('dashboard', 'Your turn', $http('/dashboard')->getContent()); has('service page', "/work/$bobs->id", $http('/services/'.$made->id)->getContent());
    $shop = $http('/products/'.$cat->slug.'/'.$product->slug)->getContent(); has('product page', 'How it goes on', $shop); has('and its time', 'Usually takes 4 days', $shop); has('not on another', 'How it goes on', $http('/products/'.$cat->slug.'/'.$other->slug)->getContent(), false); Works::$is['product'] = false; has('or when it is off', 'How it goes on', $http('/products/'.$cat->slug.'/'.$product->slug)->getContent(), false);

    // The owner as their own customer
    $s = $service($chief, 'active'); $as($chief); $w = Works::begin($s, Track::create(['name' => 'Own', 'products' => [], 'steps' => [['kind' => 'team', 'names' => ['en' => 'Do']], ['kind' => 'show', 'names' => ['en' => 'See']]]])) ?? Work::where('service_id', $s->id)->first(); $w->marks()->where('kind', 'ask')->update(['ended_at' => now()]); $w->update(['state' => 'ours']); $board($w->id)->set('text', 'Look here')->call('finish'); is('the team speaks', 'team', $w->lines()->latest('id')->value('who')); Livewire::test(Follow::class, ['work' => $w->fresh()])->set('changes', true)->set('text', 'Not so')->call('change'); is('and then the customer', 'customer', $w->lines()->latest('id')->value('who'));

    // By hand, for others, stopped
    $as($chief); $b = $board()->set('step', 'begin')->set('seek', $bob->email); has('finds the service', 'Pine, number', $b->html()); $pine = Service::where('product_id', $other->id)->first();
    $b->call('begin')->assertHasErrors(['service', 'way']); $b->set('service', $pine->id)->set('way', (string) $track->id)->call('begin')->assertHasNoErrors(); $hand = Work::where('service_id', $pine->id)->first(); is('begun by hand', 'customer', $hand?->state); is('and opened', $hand->id, $b->get('work'));
    $board()->set('step', 'begin')->set('service', $pine->id)->set('way', (string) $track->id)->call('begin')->assertHasErrors('service');
    $board($hand->id)->call('skip'); is('skipped for him', 'ours', $hand->fresh()->state); $board($hand->id)->call('give', $anna->id); is('customers get no work', null, $hand->fresh()->staff_id); $board($hand->id)->call('give', $reads->id); is('given on', $reads->id, $hand->fresh()->staff_id);
    foreach ([$bob->email, 'Pine', (string) $pine->id] as $find) has("found by $find", 'Pine', $board()->set('find', $find)->html()); has('not by nonsense', 'Nothing found.', $board()->set('find', 'zzzz%')->html());
    foreach (['ours', 'wait', 'over'] as $tab) $board()->set('tab', $tab)->assertOk();
    $pine->fresh()->update(['status' => 'cancelled']); $end(); is('ends with the service', 'stopped', $hand->fresh()->state); $board($bobs->id)->call('stop'); is('stopped', 'stopped', $bobs->fresh()->state); $as($bob); Livewire::test(Follow::class, ['work' => $bobs->fresh()])->assertOk()->assertSee('Stopped');
    $as($chief); $files = Storage::allFiles('steps'); is('there are files', true, count($files) > 0); Works::drop($work->fresh()); is('deleted with its files', [0, 0], [count(Storage::allFiles('steps')), Mark::where('work_id', $work->id)->count()]);

    // The ways
    Livewire::test(ListTracks::class)->assertOk()->assertSee('By hand')->assertSee('4 days'); is('not without the right', false, (function () use ($as, $none, $chief) { $as($none); $can = TrackResource::canViewAny(); $as($chief); return $can; })());
    foreach (array_keys(Samples::ALL) as $key) { $c = Livewire::test(CreateTrack::class)->fillForm(['products' => [$other->id]])->set('data.sample', $key)->call('create')->assertHasNoFormErrors(); $t = Track::latest('id')->first(); is("way $key saved", [Samples::ALL[$key], count(Samples::steps($key))], [$t->name, count($t->steps)]); is("$key in Arabic", (string) __('bxsteps::t.'.collect(['server' => 's_wishes', 'website' => 's_wishes', 'machine' => 's_order', 'move' => 's_access', 'plain' => 's_prepare'])[$key], [], 'ar'), $t->steps[0]['names']['ar']); }
    $t = Track::where('name', Samples::ALL['move'])->first(); $keys = array_column($t->steps, 'key'); Livewire::test(EditTrack::class, ['record' => $t->id])->set('data.name', 'Moved')->call('save')->assertHasNoFormErrors(); $t->refresh(); is('edited, keys stay', ['Moved', $keys, 'secret'], [$t->name, array_column($t->steps, 'key'), $t->steps[0]['asks'][2]['type'] ?? null]); is('no empty form key', false, in_array('', $keys, true));
    Livewire::test(CreateTrack::class)->call('create')->assertHasFormErrors(['name']); Livewire::test(CreateTrack::class)->fillForm(['name' => 'X'])->call('create'); is('a step needs a name', 0, Track::where('name', 'X')->count());

    // Data of a person
    $s = $service($anna, 'active'); $end(); $w = Work::where('service_id', $s->id)->first(); Works::give($w, $anna, ['Mine', 'Small, light', '', 'top-geheim'], []); $all = json_encode(array_merge(...array_filter(Event::dispatch('bxguard.data', [$anna]), fn ($x) => isset($x['work']))), 320); has('her data', 'Mine', $all); has('not the secret', 'top-geheim', $all, false);
    Event::dispatch('bxguard.forget', [$anna]); is('forgotten', 0, Work::where('user_id', $anna->id)->count());
    foreach (['ar', 'de', 'es', 'fr', 'ru', 'zh'] as $l) { app()->setLocale($l); $as($bob); $h = Livewire::test(Follow::class, ['work' => $bobs->fresh()])->html(); has("page in $l", (string) __('bxsteps::t.stopped'), $h); has("no raw key in $l", 'bxsteps::t.', $h, false); } app()->setLocale('en');
} catch (Throwable $e) { $bad++; echo 'BROKE  '.get_class($e).': '.$e->getMessage()."\n".$e->getFile().':'.$e->getLine()."\n".collect($e->getTrace())->map(fn ($t) => ($t['file'] ?? '').':'.($t['line'] ?? ''))->filter(fn ($x) => str_contains($x, 'tt-') || str_contains($x, 'Bloxent'))->take(5)->implode("\n")."\n"; }
while (DB::transactionLevel() > 0) DB::rollBack();
echo "$good right, $bad wrong\n"; exit($bad ? 1 : 0);
