<?php

namespace Paymenter\Extensions\Others\BloxentSteps;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Paymenter\Extensions\Others\BloxentSteps\Models\Line;
use Paymenter\Extensions\Others\BloxentSteps\Models\Mark;
use Paymenter\Extensions\Others\BloxentSteps\Models\Work;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Door
{
    public function line(Line $line, int $number): StreamedResponse
    {
        return $this->file($line->who === 'note' ? null : $line->work, $line->files[$number] ?? null);
    }

    public function answer(Mark $mark, int $ask, int $number): StreamedResponse
    {
        abort_unless(($mark->asks()[$ask]['type'] ?? '') === 'file', 404);

        return $this->file($mark->work, ((array) ($mark->answers[$ask] ?? []))[$number] ?? null);
    }

    private function file(?Work $work, mixed $file): StreamedResponse
    {
        abort_unless(($work && $work->user_id === Auth::id()) || Auth::user()?->hasPermission('admin.bxsteps.view'), 404);
        abort_unless(is_array($file) && Storage::exists($file['path'] ?? ''), 404);
        $head = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600', 'Content-Security-Policy' => "default-src 'none'; sandbox"];

        return self::shown($file) ? Storage::response($file['path'], $file['name'], ['Content-Type' => $file['mime']] + $head) : Storage::download($file['path'], $file['name'], ['Content-Type' => 'application/octet-stream'] + $head);
    }

    public static function shown(array $file): bool
    {
        return in_array($file['mime'] ?? '', ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true);
    }
}
