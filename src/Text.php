<?php

namespace Forumwright\Projects;

use Forumwright\Profiles\EntryRules;
use Illuminate\Support\Str;

/** Words from another server. They're only ever shown as text, and this takes out what would turn a line around or hide in it. */
final class Text
{
    /** Words that aren't written as "Api" or "Github". */
    private const SPELLED = ['ai' => 'AI', 'api' => 'API', 'ci' => 'CI', 'cli' => 'CLI', 'cms' => 'CMS', 'css' => 'CSS', 'csv' => 'CSV', 'dns' => 'DNS', 'github' => 'GitHub', 'gitlab' => 'GitLab', 'graphql' => 'GraphQL', 'html' => 'HTML', 'http' => 'HTTP', 'ios' => 'iOS',
        'javascript' => 'JavaScript', 'js' => 'JS', 'json' => 'JSON', 'llm' => 'LLM', 'macos' => 'macOS', 'mcp' => 'MCP', 'mysql' => 'MySQL', 'oauth' => 'OAuth', 'pdf' => 'PDF', 'php' => 'PHP', 'postgresql' => 'PostgreSQL', 'pwa' => 'PWA', 'rss' => 'RSS', 'sdk' => 'SDK', 'seo' => 'SEO',
        'sql' => 'SQL', 'sqlite' => 'SQLite', 'ssh' => 'SSH', 'svg' => 'SVG', 'typescript' => 'TypeScript', 'ui' => 'UI', 'url' => 'URL', 'ux' => 'UX', 'vpn' => 'VPN', 'wordpress' => 'WordPress', 'xml' => 'XML', 'yaml' => 'YAML'];

    /** Small in the middle of a title, not at its ends. */
    private const SMALL = ['a', 'an', 'and', 'as', 'at', 'by', 'for', 'from', 'in', 'of', 'on', 'or', 'the', 'to', 'with'];

    private const LINK = '(?:https?://|www\.)[^\s<>]*+';

    /** Behind a link, which has a dot or a bracket at its end in it already: here a sentence or a part of the line is over. */
    private const END = '(?=\s*(?:$|[·•|–—]|-\s)|(?<=[.!?…)])\s)';

    /** What only stands there to lead to a link. */
    private const LEADS = '(?:docs?|documentation|support|help|demo|live demo|live|preview|web ?site|site|home ?page|more info(?:rmation)?|more|info|details|see also|see|read more|read|visit|download|issues|forum|discord|source|links?|blog|wiki|guide|manual|changelog|try it)';
    public static function line(mixed $said, int $most): ?string
    {
        if (! is_string($said)) {
            return null;
        }
        $line = trim((string) preg_replace('/\s+/u', ' ', EntryRules::seen(mb_substr(mb_scrub($said), 0, 4 * $most))));

        return $line === '' ? null : (mb_strlen($line) > $most ? rtrim(mb_substr($line, 0, $most - 1)).'…' : $line);
    }

    /** "social-groups" is "Social Groups". Whoever wrote a name with capitals wanted it that way, and ".github" or "example.com" is no title. */
    public static function title(string $folder): string
    {
        $words = preg_split('/[-_\s]+/u', $folder, flags: PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === [] || str_starts_with($folder, '.')) {
            return $folder;
        }

        return implode(' ', array_map(fn (string $w, int $i): string => match (true) {
            preg_match('/\p{Lu}/u', $w) === 1, str_contains($w, '.') && ! str_ends_with($w, '.js') => $w,
            $i > 0 && $i < count($words) - 1 && in_array($w, self::SMALL, true) => $w,
            default => self::SPELLED[$w] ?? Str::ucfirst($w),
        }, $words, array_keys($words)));
    }

    /**
     * What somebody says about a project, without its links and without what only leads to them ("· Support & docs: https://…"): the project itself is
     * the link. One in the middle of a sentence belongs to it and stays, as "example.com".
     */
    public static function linkless(?string $said): ?string
    {
        if ($said === null || preg_match('~'.self::LINK.'~iu', $said) !== 1) {
            return $said;
        }
        [$link, $end, $leads] = [self::LINK, self::END, '(?:(?:read|see|visit|check out)\s+)?(?:(?:the|our|my|full)\s+)*'.self::LEADS.'(?:\s*(?:&|/|,|and)\s*'.self::LEADS.')*'];
        $line = preg_replace(["~\b{$leads}\s*:\s*{$link}~iu", "~(?:^|(?<=[.!?·•|–—]\s))[^.!?·•|–—:]{1,30}:\s*{$link}~iu", "~\b{$leads}(?:\s+(?:at|on|here|is))?\s+{$link}{$end}~iu"], '', $said) ?? $said;
        $line = preg_replace_callback("~(\S*)(\s*\(?)({$link}){$end}~iu", fn (array $m): string => preg_match('/^(?:of|for|from|with|to|by|at|on|in|via|like|and|or|than|behind|powers)$/i', $m[1]) === 1 ? $m[1].$m[2].self::short($m[3]) : $m[1], $line) ?? $line;
        $line = preg_replace_callback("~{$link}~iu", fn (array $m): string => self::short($m[0]), $line) ?? $line;
        $line = preg_replace(['/\(\s*\)/u', '/[·•|–—]\s*(?=[·•|–—])/u', '/\s+(?=[.,;!?)])/u', '/([.!?])[.\s]*\1+/u', '/\s{2,}/u'], ['', '', '', '$1', ' '], $line) ?? $line;
        $line = trim((string) preg_replace(['/(?:\s*[·•|–—,;:&(\/]|\s+-)+\s*$/u', '/^\s*(?:[·•|–—,;:&.\/]\s*|-\s+)+/u'], '', trim($line)));

        return preg_match('/\p{L}/u', $line) === 1 ? $line : null;
    }

    /** "https://www.example.com/docs/" is "example.com/docs", and only its name when that's long. */
    private static function short(string $link): string
    {
        preg_match('~^(.*?)([/).,;:!?…]*)$~u', (string) preg_replace('~https?://|www\.~i', '', $link), $m);
        $bare = $m[1] ?? $link;

        return (mb_strlen($bare) > 32 ? explode('/', $bare, 2)[0] : $bare).ltrim($m[2] ?? '', '/');
    }
}
