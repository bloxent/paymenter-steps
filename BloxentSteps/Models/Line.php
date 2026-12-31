<?php

namespace Paymenter\Extensions\Others\BloxentSteps\Models;

use App\Models\Model;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\HtmlString;

/** Said while the work goes on. who: team, customer, or note (only the team reads it). */
class Line extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'ext_bloxent_steps_lines';

    protected $guarded = [];

    protected $casts = ['files' => 'array'];

    public function work(): BelongsTo
    {
        return $this->belongsTo(Work::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Plain text: escaped first, then addresses become links and line breaks stay. */
    public function html(): HtmlString
    {
        $safe = e((string) $this->text);
        $text = preg_replace_callback('~https?://[^\s<>"\']+?(?=(?:&(?:quot|lt|gt|#039);|[.,;:!?)\]])*(?:\s|$|&(?:quot|lt|gt|#039);))~u', fn (array $m): string => '<a href="'.$m[0].'" target="_blank" rel="noopener noreferrer nofollow">'.$m[0].'</a>', $safe);

        return new HtmlString(nl2br($text ?? $safe, false));
    }
}
