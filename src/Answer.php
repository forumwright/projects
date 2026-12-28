<?php

namespace Forumwright\Projects;

/** What a service said. Whoever asks looks at the status first: 0 means nobody answered. */
final readonly class Answer
{
    /** Somebody answered, but with something we don't take: too big, cut off, or a way to somewhere else. */
    public const USELESS = 1;

    /** @param  array<string, string>  $headers  their names in small letters */
    public function __construct(public int $status, public string $body = '', public array $headers = []) {}

    public function ok(): bool
    {
        return $this->status === 200;
    }

    /** @return array<array-key, mixed>|null null when it isn't what it should be */
    public function json(): ?array
    {
        $said = $this->ok() ? json_decode($this->body, true, 32) : null;

        return is_array($said) ? $said : null;
    }

    public function number(string $header): ?int
    {
        $v = $this->headers[$header] ?? '';

        return ctype_digit($v) ? (int) $v : null;
    }
}
