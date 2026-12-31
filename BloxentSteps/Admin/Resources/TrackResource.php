<?php

namespace Paymenter\Extensions\Others\BloxentSteps\Admin\Resources;

use App\Models\Product;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\BloxentSteps\Models\Track;
use Paymenter\Extensions\Others\BloxentSteps\Samples;
use Paymenter\Extensions\Others\BloxentSteps\Works;

class TrackResource extends Resource
{
    protected static ?string $model = Track::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-list-ordered-2';

    protected static string|\UnitEnum|null $navigationGroup = 'Steps';

    protected static ?string $navigationLabel = 'Ways';

    protected static ?string $modelLabel = 'way';

    protected static ?string $pluralModelLabel = 'Ways';

    protected static ?string $slug = 'bloxent-steps-ways';

    protected static ?int $navigationSort = 2;

    /** The same words in every language, each behind its tab. */
    private static function words(\Closure $fields): Tabs
    {
        return Tabs::make('words')->columnSpanFull()->contained(false)->tabs(array_map(fn (string $code, string $name): Tabs\Tab => Tabs\Tab::make($name)->schema($fields($code)), array_keys(Samples::LANGUAGES), Samples::LANGUAGES));
    }

    /** Repeaters want a key for every row. */
    private static function rows(array $steps): array
    {
        return collect($steps)->mapWithKeys(fn (array $step): array => [(string) Str::uuid() => ['asks' => collect($step['asks'] ?? [])->mapWithKeys(fn (array $ask): array => [(string) Str::uuid() => $ask])->all()] + $step])->all();
    }

    private static function title(array $state, string $else): string
    {
        return Str::limit(Track::word($state['names'] ?? [], 'en') ?: $else, 70);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->label('Name')->helperText('Only your team reads it.')->required()->maxLength(120),
                Select::make('products')->label('For these products')->multiple()->options(fn (): array => Product::orderBy('name')->pluck('name', 'id')->all())->searchable()->native(false)->helperText('The work begins by itself as soon as one of them is paid.'),
                Select::make('staff_id')->label('Goes to')->placeholder('Whoever takes it')->options(fn (): array => User::whereNotNull('role_id')->get()->filter(fn (User $one): bool => $one->hasPermission('admin.bxsteps.view'))->mapWithKeys(fn (User $one): array => [$one->id => $one->name])->all())->native(false),
                Select::make('sample')->label('Begin with')->placeholder('Nothing')->options(Samples::ALL)->native(false)->live()->dehydrated(false)->visibleOn('create')->helperText('Fills the steps in seven languages. You can change all of it.')
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                        if (isset(Samples::ALL[$state ?? ''])) {
                            $set('steps', self::rows(Samples::steps($state)));
                            filled($get('name')) || $set('name', Samples::ALL[$state]);
                        }
                    }),
                Toggle::make('shows_time')->label('Say when it will probably be done')->helperText('Counted from the ones you finished, from the third on.')->default(true),
                Toggle::make('counts_later')->label('Give back the days you worked on it')->helperText('The paid time gets longer by them. Days you waited for the customer are not counted.')->default(true),
                Toggle::make('is_on')->label('On')->default(true),
            ]),
            Repeater::make('steps')->label('Steps')->required()->minItems(1)->maxItems(30)->defaultItems(1)->collapsible()->collapsed(fn (string $operation): bool => $operation === 'edit')->cloneable()->reorderable()->addActionLabel('One more step')->itemLabel(fn (array $state): string => self::title($state, 'New step'))->columns(2)->schema([
                TextInput::make('key')->hidden()->dehydratedWhenHidden(),
                self::words(fn (string $code): array => [
                    TextInput::make("names.$code")->label('Name of the step')->maxLength(120)->requiredWithoutAll($code === 'en' ? array_map(fn (string $other): string => "names.$other", array_keys(array_diff_key(Samples::LANGUAGES, ['en' => 1]))) : []),
                    TextInput::make("hints.$code")->label('What the customer reads about it')->maxLength(500),
                ]),
                Select::make('kind')->label('Whose turn is it?')->options(Track::KINDS)->default('team')->required()->live()->native(false)->selectablePlaceholder(false),
                TextInput::make('hours')->label('Hours for it')->integer()->minValue(0)->maxValue(8760)->default(0)->helperText('After that you see it as late, or the customer is reminded once. 0: no limit.'),
                Textarea::make('for_team')->label('For your team')->rows(2)->maxLength(2000)->placeholder('What has to be done here')->columnSpanFull(),
                Toggle::make('tells')->label('Tell the customer when it begins')->default(true)->visible(fn (Get $get): bool => $get('kind') === 'team'),
                TextInput::make('rounds')->label('How often changes may be asked for')->integer()->minValue(0)->maxValue(50)->default(0)->helperText('0: as often as needed.')->visible(fn (Get $get): bool => $get('kind') === 'show'),
                Repeater::make('asks')->label('What you need')->columnSpanFull()->visible(fn (Get $get): bool => $get('kind') === 'ask')->maxItems(20)->collapsible()->collapsed(fn (string $operation): bool => $operation === 'edit')->cloneable()->addActionLabel('One more question')->itemLabel(fn (array $state): string => self::title($state, 'New question'))->columns(2)->schema([
                    self::words(fn (string $code): array => [TextInput::make("names.$code")->label('Question')->maxLength(200)]),
                    Select::make('type')->label('Kind')->options(Track::ASKS)->default('line')->required()->live()->native(false)->selectablePlaceholder(false)->helperText(fn (Get $get): ?string => $get('type') === 'secret' ? 'Kept encrypted, and deleted as soon as the work is over.' : null),
                    Toggle::make('needed')->label('Has to be answered')->default(true)->inline(false),
                    TagsInput::make('choices')->label('Choices')->placeholder('Write one and press Enter')->columnSpanFull()->visible(fn (Get $get): bool => $get('type') === 'choice')->required(fn (Get $get): bool => $get('type') === 'choice'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->emptyStateHeading('No ways yet')->emptyStateDescription('A way is the list of steps from the payment to the finished work.')
            ->columns([
                TextColumn::make('name')->label('Name')->searchable(),
                TextColumn::make('products')->label('Products')->state(fn (Track $record): string => Product::whereIn('id', (array) $record->products)->pluck('name')->implode(', ') ?: 'Only by hand')->wrap(),
                TextColumn::make('steps')->label('Steps')->state(fn (Track $record): int => count((array) $record->steps)),
                TextColumn::make('usual')->label('Usually takes')->state(fn (Track $record): string => ($hours = Works::usual($record)['whole']) === null ? 'Known from the third on' : self::long($hours)),
                TextColumn::make('slow')->label('Longest step')->state(function (Track $record): string {
                    $steps = Works::usual($record)['steps'];
                    arsort($steps);
                    $one = collect($record->steps)->firstWhere('key', array_key_first($steps));

                    return $one ? Track::word($one['names'] ?? [], 'en').', '.self::long((float) reset($steps)) : '';
                }),
                TextColumn::make('is_on')->label('On')->state(fn (Track $record): string => $record->is_on ? 'Yes' : 'No'),
            ])
            ->recordActions([EditAction::make(), ReplicateAction::make()->label('Copy')->mutateRecordDataUsing(fn (array $data): array => ['name' => Str::limit($data['name'], 110, '').' 2', 'products' => []] + $data), DeleteAction::make()->modalDescription('Work that goes on with it stays as it is.')]);
    }

    private static function long(float $hours): string
    {
        return $hours < 1 ? 'less than an hour' : ($hours < 36 ? ceil($hours).' h' : ceil($hours / 24).' days');
    }

    public static function getPages(): array
    {
        return ['index' => TrackResource\Pages\ListTracks::route('/'), 'create' => TrackResource\Pages\CreateTrack::route('/create'), 'edit' => TrackResource\Pages\EditTrack::route('/{record}/edit')];
    }
}
