<?php

namespace Paymenter\Extensions\Others\BloxentSteps;

/** Ready ways to begin with, in all languages. Everything in them can be changed. */
class Samples
{
    public const array LANGUAGES = ['en' => 'English', 'ar' => 'Arabic', 'de' => 'German', 'fr' => 'French', 'es' => 'Spanish', 'ru' => 'Russian', 'zh' => 'Chinese'];

    public const array ALL = ['server' => 'A server set up by hand', 'website' => 'A website or a design', 'machine' => 'A machine of its own', 'move' => 'Moving a server to you', 'plain' => 'Only three steps'];

    /** @return array<int, array> */
    public static function steps(string $which): array
    {
        $ask = fn (string $type, string $key, bool $needed = true): array => ['type' => $type, 'needed' => $needed, 'names' => self::words("q_$key"), 'choices' => []];
        $step = fn (string $kind, string $key, int $hours = 0, array $more = []): array => array_merge(['kind' => $kind, 'names' => self::words("s_$key"), 'hints' => self::words("i_$key"), 'hours' => $hours, 'tells' => true, 'rounds' => 0, 'asks' => []], $more);

        return match ($which) {
            'server' => [$step('ask', 'wishes', 72, ['asks' => [$ask('line', 'servername'), $ask('text', 'wishes'), $ask('file', 'files', false)]]), $step('team', 'setup', 24), $step('team', 'check', 24), $step('show', 'try', 72, ['rounds' => 2])],
            'website' => [$step('ask', 'wishes', 168, ['asks' => [$ask('text', 'wishes'), $ask('line', 'like', false), $ask('file', 'files', false)]]), $step('team', 'draft', 72), $step('show', 'draft_yes', 168, ['rounds' => 3]), $step('team', 'finish', 72), $step('show', 'last_yes', 168, ['rounds' => 1])],
            'machine' => [$step('team', 'order', 48), $step('team', 'mount', 48), $step('ask', 'key', 72, ['asks' => [$ask('text', 'key', false), $ask('line', 'hostname', false)]]), $step('team', 'system', 24), $step('team', 'hand', 24)],
            'move' => [$step('ask', 'access', 72, ['asks' => [$ask('line', 'where'), $ask('line', 'user'), $ask('secret', 'password')]]), $step('team', 'copy', 24), $step('show', 'try', 72), $step('team', 'switch', 24)],
            default => [$step('team', 'prepare', 24), $step('team', 'make', 48), $step('team', 'hand', 24)],
        };
    }

    /** @return array<string, string> */
    private static function words(string $key): array
    {
        return array_map(fn (string $code): string => (string) __("bxsteps::t.$key", [], $code), array_combine(array_keys(self::LANGUAGES), array_keys(self::LANGUAGES)));
    }
}
