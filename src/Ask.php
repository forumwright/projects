<?php

namespace Forumwright\Projects;

use Forumwright\Links\SafeFetcher;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * The one place that asks another server. Core's SafeFetcher says whether an address may be called, and ties the call to the
 * address it has checked. Its get() isn't enough here: it gives the text or nothing, and we need to know why, how much we may
 * still ask, and packed answers (a page of commits is 800 KB, packed it's 75).
 */
class Ask
{
    private const SECONDS = 10;

    /** After unpacking. */
    public const MOST = 3 * 1024 * 1024;

    private const HOPS = 2;

    /**
     * @param  array<string, string>  $headers
     * @param  string|null  $key  a member's: it goes to this one address, and never along with a redirect
     */
    public function get(string $url, array $headers = [], #[SensitiveParameter] ?string $key = null): Answer
    {
        if ($key !== null) {
            return $this->once('GET', $url, $headers, $key);
        }
        $host = parse_url($url, PHP_URL_HOST);
        for ($hop = 0; $hop <= self::HOPS; $hop++) {
            $answer = $this->once('GET', $url, $headers);
            if (! in_array($answer->status, [301, 302, 307, 308], true)) {
                return $answer;
            }
            $url = (string) SafeFetcher::resolve($url, $answer->headers['location'] ?? '');
            if (parse_url($url, PHP_URL_HOST) !== $host) {
                break; // renamed on the same service is fine, anywhere else isn't
            }
        }

        return new Answer(Answer::USELESS);
    }

    /** With an empty object: only ever for questions that can't change anything (Services\Forgejo::TRIES). */
    public function tries(string $verb, string $url, #[SensitiveParameter] string $key): Answer
    {
        return $this->once($verb, $url, ['Accept' => 'application/json'], $key, '{}');
    }

    /** @param  array<string, string>  $headers */
    private function once(string $verb, string $url, array $headers, #[SensitiveParameter] ?string $key = null, ?string $body = null): Answer
    {
        $options = $this->options($url);
        if ($options === null || ! function_exists('curl_exec')) { // without cURL the tie to the checked address would be ignored
            return new Answer(0);
        }
        [$head, $much] = [null, false];
        try {
            $response = Http::withOptions($options + [
                'decode_content' => false, // unpacked below, with a limit
                'on_headers' => function (ResponseInterface $r) use (&$head): void {
                    $head = $r;
                },
                'progress' => function ($total, $received) use (&$much): void {
                    if ($received > self::MOST) {
                        $much = true;
                        throw new RuntimeException('Too much.');
                    }
                },
            ])->withHeaders($headers + ['User-Agent' => 'Forumwright Projects', 'Accept-Encoding' => 'gzip'] + ($key === null ? [] : ['Authorization' => 'token '.$key]))->connectTimeout(4)->timeout(self::SECONDS)
                ->send($verb, $url, $body === null ? [] : ['body' => $body, 'headers' => ['Content-Type' => 'application/json']]);
            $all = [];
            foreach ($response->headers() as $name => $values) {
                $all[strtolower((string) $name)] = (string) (is_array($values) ? end($values) : $values);
            }
            $said = self::unpack($response->body(), strtolower($all['content-encoding'] ?? ''));
            if ($said === null || ($key !== null && $response->status() >= 300 && $response->status() < 400)) {
                return new Answer(Answer::USELESS);
            }

            return new Answer($response->status(), $key === null ? $said : str_replace($key, '', $said), $all); // Forgejo repeats a key it doesn't know
        } catch (Throwable) { // the client writes addresses into its messages: none of them goes anywhere
            return new Answer($much ? Answer::USELESS : 0);
        }
    }

    /** @return array<string, mixed>|null null when it mustn't be called. Tests have a server of their own, so they answer this one themselves */
    protected function options(string $url): ?array
    {
        return str_starts_with($url, 'https://') ? SafeFetcher::options($url) : null;
    }

    private static function unpack(string $body, string $how): ?string
    {
        if ($how === '' || $how === 'identity') {
            return strlen($body) > self::MOST ? null : $body;
        }
        $z = $how === 'gzip' ? inflate_init(ZLIB_ENCODING_GZIP) : false;
        if ($z === false) {
            return null;
        }
        $out = '';
        foreach (str_split($body, 2048) as $piece) { // a piece unpacks to 2 MB at most
            $more = @inflate_add($z, $piece);
            if ($more === false || strlen($out) + strlen($more) > self::MOST) {
                return null;
            }
            $out .= $more;
        }

        return inflate_get_status($z) === ZLIB_STREAM_END ? $out : null; // cut off is broken
    }
}
