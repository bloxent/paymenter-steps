<?php

namespace Paymenter\Extensions\Others\BloxentSteps\Models;

use App\Models\Model;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** The way a piece of work goes, for some products. Steps are kept as a list, each with a key of its own. */
class Track extends Model
{
    public const array KINDS = ['team' => 'You do it', 'ask' => 'The customer gives something', 'show' => 'The customer looks at it and says yes'];

    public const array ASKS = ['line' => 'A line', 'text' => 'Longer text', 'choice' => 'A choice', 'file' => 'Files', 'secret' => 'Something secret'];

    protected $table = 'ext_bloxent_steps_tracks';

    protected $guarded = [];

    protected $casts = ['products' => 'array', 'steps' => 'array', 'shows_time' => 'boolean', 'counts_later' => 'boolean', 'is_on' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (self $track): void {
            $seen = [];
            $track->steps = array_values(array_map(function (array $one) use (&$seen): array {
                $key = (string) ($one['key'] ?? '');
                // A copied step would share the times of the first one.
                $key = $key === '' || isset($seen[$key]) ? (string) Str::ulid() : $key;
                $seen[$key] = true;

                return ['key' => $key] + $one;
            }, array_filter((array) $track->steps, 'is_array')));
        });
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public static function for(int $product): ?self
    {
        return self::where('is_on', true)->whereJsonContains('products', $product)->first() ?? self::where('is_on', true)->whereJsonContains('products', (string) $product)->first();
    }

    /** What the owner wrote for this language, else what they wrote at all. */
    public static function word(mixed $words, ?string $language = null): string
    {
        $words = array_filter((array) $words, fn ($one): bool => is_string($one) && trim($one) !== '');

        return (string) ($words[$language ?? app()->getLocale()] ?? $words[config('app.locale')] ?? (reset($words) ?: ''));
    }
}
