<?php

namespace Paymenter\Extensions\Others\BloxentSteps\Models;

use App\Models\Model;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One piece of work for one customer. Its steps are a copy: a changed track does not change work that is going on. */
class Work extends Model
{
    public const array STATES = ['ours' => 'Your turn', 'customer' => 'Waits for the customer', 'rests' => 'Rests', 'done' => 'Done', 'stopped' => 'Stopped'];

    protected $table = 'ext_bloxent_steps_works';

    protected $guarded = [];

    protected $casts = ['due_at' => 'datetime', 'reminded_at' => 'datetime', 'done_at' => 'datetime'];

    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function marks(): HasMany
    {
        return $this->hasMany(Mark::class)->orderBy('sort');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(Line::class);
    }

    public function now(): ?Mark
    {
        return $this->marks->first(fn (Mark $one): bool => $one->ended_at === null);
    }

    public function isOpen(): bool
    {
        return in_array($this->state, ['ours', 'customer', 'rests'], true);
    }

    public function called(): string
    {
        return $this->service?->baseLabel ?: ($this->service?->product?->name ?? 'Work '.$this->id);
    }
}
