<?php

namespace Forumwright\Projects;

use Normalizer;
use Spoofchecker;

/**
 * A member's own name for a server, such as "My workshop" for git.example.org. "Proven" stands right beside it, so it can't say that
 * the account is somewhere it isn't: no name of a place where people keep code, nothing that looks like one, and no address that
 * isn't this server's.
 */
final class OwnName
{
    public const MOST = 40;

    /** Nowhere in a name, however it's written. */
    private const KNOWN = ['github', 'gitlab', 'codeberg', 'bitbucket', 'sourceforge', 'sourcehut'];

    /** Not as the whole name. "Our Gitea" is one that runs it. */
    private const WHOLE = ['gitea', 'giteacom', 'giteacloud'];

    /** Letters from elsewhere that look like ours. What isn't here counts as one that's wrong, and one wrong letter still looks alike. */
    private const ALIKE = [
        'а' => 'a', 'в' => 'b', 'ь' => 'b', 'ъ' => 'b', 'с' => 'c', 'ԁ' => 'd', 'е' => 'e', 'є' => 'e', 'ԍ' => 'g', 'н' => 'h', 'һ' => 'h', 'і' => 'i', 'ӏ' => 'i', 'ј' => 'i', 'к' => 'k', 'м' => 'm', 'п' => 'n', 'о' => 'o', 'р' => 'p', 'г' => 'r', 'ѕ' => 's', 'т' => 't', 'и' => 'u', 'ц' => 'u', 'ѵ' => 'v', 'ԝ' => 'w', 'ш' => 'w', 'х' => 'x', 'у' => 'y',
        'α' => 'a', 'β' => 'b', 'ε' => 'e', 'η' => 'n', 'ι' => 'i', 'κ' => 'k', 'ν' => 'v', 'ο' => 'o', 'ρ' => 'p', 'σ' => 'o', 'ς' => 'c', 'τ' => 't', 'υ' => 'u', 'χ' => 'x', 'ω' => 'w', 'γ' => 'y',
        'հ' => 'h', 'ս' => 'u', 'օ' => 'o', 'ց' => 'g', 'ո' => 'n', 'ɡ' => 'g', 'ɢ' => 'g', 'ǥ' => 'g', 'ɠ' => 'g', 'ı' => 'i', 'ɩ' => 'i', 'ɪ' => 'i', 'ɨ' => 'i', 'ł' => 'i', 'ʟ' => 'i', 'ŧ' => 't', 'ᴛ' => 't', 'ħ' => 'h', 'ʜ' => 'h', 'ɦ' => 'h', 'ᴜ' => 'u', 'ʊ' => 'u', 'ʙ' => 'b', 'ß' => 'b', 'ƅ' => 'b', 'ɓ' => 'b', 'ƀ' => 'b',
        'ᴀ' => 'a', 'ᴄ' => 'c', 'ᴅ' => 'd', 'đ' => 'd', 'ᴇ' => 'e', 'ᴋ' => 'k', 'ᴏ' => 'o', 'ø' => 'o', 'ɔ' => 'c', 'ʀ' => 'r', 'ꜱ' => 's', 'l' => 'i', 'j' => 'i', '1' => 'i', '0' => 'o', '3' => 'e', '4' => 'a', '5' => 's', '6' => 'b', '7' => 't', '8' => 'b', '9' => 'g',
    ];

    /** @return string|null the reason it can't be, a word for the language file: long, signs, known, address */
    public static function why(string $name, string $host): ?string
    {
        return match (true) {
            mb_strlen($name) > self::MOST => 'long',
            preg_match('/^[\p{L}\p{M}\p{N} .,\'’&+()_-]+$/u', $name) !== 1 || preg_match('/[\p{L}\p{N}]/u', $name) !== 1 || preg_match('/\p{M}{4}/u', $name) === 1 => 'signs', // no check mark that somebody could take for ours
            self::known($name) => 'known',
            preg_match('/\p{Latin}\p{M}*(?![\p{Latin}\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}])\p{L}|(?![\p{Latin}\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}])\p{L}\p{M}*\p{Latin}/u', $name) === 1 => 'signs', // one word in two alphabets only ever wants to look like another one
            self::elsewhere($name, strtolower($host)) => 'address',
            default => null,
        };
    }

    private static function known(string $name): bool
    {
        $bare = self::bare($name);
        if (in_array($bare, array_map(self::bare(...), self::WHOLE), true)) {
            return true;
        }
        $letters = (string) preg_replace('/[^\p{L}\p{N}]/u', '', $name);
        $eye = class_exists(Spoofchecker::class) ? new Spoofchecker : null; // it knows all the letters there are, but only compares whole names
        foreach (self::KNOWN as $service) {
            $like = self::bare($service);
            for ($i = 0, $n = strlen($like); $i < strlen($bare); $i++) {
                foreach ([$n - 1, $n, $n + 1] as $long) {
                    if ($i + $long <= strlen($bare) && levenshtein(substr($bare, $i, $long), $like) < 2) {
                        return true;
                    }
                }
            }
            if ($eye?->areConfusable(mb_strtolower($letters), $service) || $eye?->areConfusable(mb_strtoupper($letters), strtoupper($service))) {
                return true;
            }
        }

        return false;
    }

    /** What's left when only the look counts: small letters of ours, and a question mark for each other one. */
    private static function bare(string $name): string
    {
        $plain = mb_strtolower((string) preg_replace('/\p{M}+/u', '', (string) Normalizer::normalize($name, Normalizer::FORM_KD)));

        return (string) preg_replace(['/[^\p{L}\p{N}]+/u', '/[^a-z0-9]/u'], ['', '?'], strtr($plain, self::ALIKE));
    }

    /** An address that isn't this server's, or the one of the domain it's in. */
    private static function elsewhere(string $name, string $host): bool
    {
        $plain = mb_strtolower((string) Normalizer::normalize($name, Normalizer::FORM_KC));
        preg_match_all('/[\p{L}\p{N}-]*(?:\.[\p{L}\p{N}-]+)*\.\p{L}[\p{L}\p{N}-]+|\d+(?:\.\d+){3}/u', $plain, $found);
        foreach ($found[0] as $address) {
            if ($address !== $host && (substr_count($address, '.') < 1 || str_starts_with($address, '.') || ! str_ends_with($host, '.'.$address))) {
                return true;
            }
        }

        return false;
    }
}
