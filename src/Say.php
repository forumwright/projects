<?php

namespace Forumwright\Projects;

use Forumwright\Members\Zones;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;

/** Days and numbers in the reader's own words. */
final class Say
{
    /** Today, Yesterday, Friday, Dec 23, Dec 23, 2025. */
    public static function day(Carbon $at): string
    {
        $there = Zones::reader($at) ?? $at;
        $now = Zones::reader(now()) ?? now();
        $days = (int) round($there->copy()->startOfDay()->diffInDays($now->copy()->startOfDay()));

        return match (true) {
            $days === 0 => __('projects::page.today'),
            $days === 1 => __('projects::page.yesterday'),
            $days > 1 && $days < 7 => $there->isoFormat('dddd'),
            $there->year === $now->year => $there->isoFormat('MMM D'),
            default => $there->isoFormat('ll'),
        };
    }

    /**
     * The same with the time, for the last two days. Only for people whose clock we know: a visitor's is somewhere else, and an hour
     * that's wrong says less than none.
     */
    public static function when(Carbon $at): string
    {
        $there = auth()->user() === null ? null : Zones::reader($at);

        return $there !== null && $there->diffInDays(Zones::reader(now())) < 2 && in_array($day = self::day($at), [__('projects::page.today'), __('projects::page.yesterday')], true)
            ? __('projects::page.day_time', ['day' => $day, 'time' => $there->isoFormat('LT')]) : self::day($at);
    }

    /** When we last looked: "today, 6:40 AM", or "5 hours ago" for a visitor. */
    public static function seen(Carbon $at): string
    {
        return auth()->user() === null || $at->lt(now()->subDays(6)) ? $at->diffForHumans() : \Illuminate\Support\Str::lcfirst(self::when($at));
    }

    /** Where an account is: its member's own name for it, or the address, which only breaks behind a dot. Broken anywhere else it looks like two words. */
    public static function place(Account $a): HtmlString
    {
        return new HtmlString($a->called !== null ? e($a->called) : str_replace('.', '.<wbr>', e($a->label())));
    }

    /** "maralind · 8 projects": when it needs two lines, the number stays with its word. */
    public static function together(string $line): string
    {
        $at = strrpos($line, ' · ');

        return $at === false ? $line : substr($line, 0, $at + 4).str_replace(' ', "\u{A0}", substr($line, $at + 4));
    }

    /** For the sign on a card: the first letter or number of a name, whatever stands before it. */
    public static function first(string $name): string
    {
        return preg_match('/[\p{L}\p{N}]\p{M}*/u', $name, $m) === 1 ? mb_strtoupper($m[0]) : '#';
    }

    /** Each project has a color of its own: the first eight on a page never share one. */
    public static function mark(Repository $r): string
    {
        return ['#2b59c3', '#0a746c', '#8a3fb0', '#a3480f', '#1f6f3f', '#b03060', '#0b6a8f', '#6b5200'][max(0, $r->place - 1) % 8];
    }

    public static function date(Carbon $at): string
    {
        return (Zones::reader($at) ?? $at)->isoFormat('LL');
    }

    /** A plain day, such as 2026-11-01, that belongs to no time zone. */
    public static function plain(string $day, string $how = 'MMMM D'): string
    {
        return Carbon::parse($day.' 12:00:00', 'UTC')->locale(app()->getLocale())->isoFormat($how);
    }

    public static function n(int $n): string
    {
        return (string) Number::format($n, locale: app()->getLocale());
    }

    /** At the beginning of a sentence, small numbers are words: "Eight projects …" */
    public static function word(int $n): string
    {
        return $n > 0 && $n <= 12 ? \Illuminate\Support\Str::ucfirst(Number::spell($n, app()->getLocale())) : self::n($n);
    }

    /** Short enough for a ring, and never rounded up: 950, 1.2k, 8k. */
    public static function short(int $n): string
    {
        return \Forumwright\Admin\Hero::short($n) ?? (string) $n;
    }

    /**
     * A sentence with a number in it: the plural follows the number, and it's written the reader's way.
     *
     * @param  array<string, string>  $with
     */
    public static function many(string $key, int $n, array $with = []): string
    {
        return trans_choice('projects::'.$key, $n, ['n' => self::n($n)] + $with);
    }

    /** A language's color. The well-known ones look as people know them, darkened until they can be told from white; the others get one of their own. */
    public static function color(?string $language): string
    {
        return match ($language) {
            null => '#7f899c', 'PHP' => '#5b6cf0', 'Blade' => '#e4572e', 'JavaScript' => '#c99700', 'TypeScript' => '#2f86c9', 'Less' => '#1f9cb5', 'CSS' => '#8a4fc7', 'SCSS' => '#c2528b', 'HTML' => '#d9571b',
            'Vue' => '#35966b', 'Python' => '#3572a5', 'Rust' => '#b7683b', 'Go' => '#0c93b0', 'Ruby' => '#b3202a', 'Java' => '#b07219', 'Kotlin' => '#8d5bf0', 'Swift' => '#e2492f', 'C' => '#5f6672', 'C++' => '#d84a7b', 'C#' => '#2c8a1f',
            'Shell' => '#5f9f2c', 'Lua' => '#3a3fa8', 'Dart' => '#0a8f8a', 'Elixir' => '#7b5a94', 'Dockerfile' => '#3b5564',
            default => sprintf('hsl(%d 52%% 46%%)', crc32($language) % 360),
        };
    }
}
