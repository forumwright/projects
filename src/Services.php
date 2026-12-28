<?php

namespace Forumwright\Projects;

use Forumwright\Projects\Services\Forgejo;
use Forumwright\Projects\Services\GitHub;
use Forumwright\Settings\Settings;

/** The services there are: GitHub, Codeberg, and the servers the owner has named. Members can only connect what stands here. */
final class Services
{
    private const NAMED = 'forumwright-projects.servers';

    /** @var array<string, Service> */
    private array $all;

    public function __construct(private readonly Settings $settings, private readonly Ask $ask, private readonly Pace $pace)
    {
        $this->all = ['github' => new GitHub($ask, $pace), 'codeberg.org' => new Forgejo($ask, $pace, 'codeberg.org', 'Codeberg')];
        foreach ($this->named() as $host => $kind) {
            $this->all[$host] = $this->server($host, $kind);
        }
    }

    private function server(string $host, string $kind = 'Forgejo'): Forgejo
    {
        return new Forgejo($this->ask, $this->pace, $host, $host, $kind);
    }

    /** @return array<string, string> host => what it runs */
    public function named(): array
    {
        $named = $this->settings->get(self::NAMED);

        return is_array($named) ? array_filter($named, is_string(...)) : [];
    }

    /**
     * The owner names a server of their own. It has to answer, so a typing mistake shows at once.
     *
     * @return string|null why not: address, there, silent
     */
    public function name(string $said): ?string
    {
        $host = strtolower(trim((string) preg_replace('~^https://|/.*$~i', '', trim($said))));
        if (strlen($host) > 90 || preg_match('~^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$~D', $host) !== 1 || in_array($host, ['github.com', 'www.github.com', 'gitlab.com'], true)) {
            return 'address';
        }
        if (isset($this->all[$host])) {
            return 'there';
        }
        try {
            $kind = $this->server($host)->what();
        } catch (Wait|NoAnswer) {
            $kind = null;
        }
        if ($kind === null) {
            return 'silent';
        }
        $this->settings->set(self::NAMED, $this->named() + [$host => $kind]);
        $this->all[$host] = $this->server($host, $kind);

        return null;
    }

    /** Off the list, with everything read from there, and every key for it. */
    public function takeOut(string $host): void
    {
        if (isset($this->named()[$host])) {
            $this->turn($host, false); // nobody new while we're at it. The keys go first: cut off here, it still stands in the list and can be taken out again
            Account::query()->where('service', $host)->get()->each(fn (Account $a) => $a->forget());
            $this->settings->set(self::NAMED, array_diff_key($this->named(), [$host => 1]));
            $this->settings->forget('forumwright-projects.on.'.$host);
            unset($this->all[$host]);
        }
    }

    /** Whether a member may give it a name of their own. Everybody knows the others by the ones they have. */
    public function nameable(string $key): bool
    {
        return isset($this->named()[$key]) && ! in_array($key, ['gitea.com', 'codeberg.org', 'gitlab.com', 'github.com'], true);
    }

    /** @return array<string, Service> */
    public function all(): array
    {
        return $this->all;
    }

    /** One that was taken out while somebody still looked at it answers as it did. Nobody can connect it anymore. */
    public function get(string $key): Service
    {
        return $this->all[$key] ?? $this->server($key);
    }

    public function on(string $key): bool
    {
        return isset($this->all[$key]) && (bool) $this->settings->get('forumwright-projects.on.'.$key, true);
    }

    /** @return array<string, Service> */
    public function open(): array
    {
        return array_filter($this->all, fn (Service $s): bool => $this->on($s->key()));
    }

    public function turn(string $key, bool $on): void
    {
        isset($this->all[$key]) && $this->settings->set('forumwright-projects.on.'.$key, $on);
    }
}
