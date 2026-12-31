<?php

namespace Paymenter\Extensions\Others\BloxentSteps\Models;

use App\Models\Model;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A step of one piece of work: what it asks, what was given, and how long it took. */
class Mark extends Model
{
    public $timestamps = false;

    protected $table = 'ext_bloxent_steps_marks';

    protected $guarded = [];

    protected $hidden = ['answers'];

    protected $casts = ['is' => 'array', 'answers' => 'encrypted:array', 'began_at' => 'datetime', 'ended_at' => 'datetime'];

    public function work(): BelongsTo
    {
        return $this->belongsTo(Work::class);
    }

    public function by(): BelongsTo
    {
        return $this->belongsTo(User::class, 'by_id');
    }

    public function called(?string $language = null): string
    {
        return Track::word($this->is['names'] ?? [], $language) ?: 'Step '.($this->sort + 1);
    }

    public function hint(?string $language = null): string
    {
        return Track::word($this->is['hints'] ?? [], $language);
    }

    /** @return array<int, array{type: string, needed: bool, names: array, choices: array}> */
    public function asks(): array
    {
        return array_values(array_map(fn (array $one): array => ['type' => isset(Track::ASKS[$one['type'] ?? '']) ? $one['type'] : 'line', 'needed' => (bool) ($one['needed'] ?? false), 'names' => (array) ($one['names'] ?? []), 'choices' => array_values(array_filter((array) ($one['choices'] ?? []), 'is_string'))], array_filter((array) ($this->is['asks'] ?? []), 'is_array')));
    }
}
