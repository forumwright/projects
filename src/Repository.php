<?php

namespace Forumwright\Projects;

use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A public project of a proven account, or one they've helped with. Only what's shown ever reaches anybody but its member.
 *
 * @property int $id
 * @property int $account_id
 * @property int $user_id
 * @property string $remote_id
 * @property string $path owner/name
 * @property string|null $title
 * @property string|null $about
 * @property string|null $language
 * @property array<string, int>|null $languages
 * @property list<array{0: string, 1: string}>|null $versions
 * @property bool $own
 * @property bool $copy
 * @property string|null $role
 * @property int $changes
 * @property bool $shown
 * @property int $place
 * @property Carbon|null $pushed_at
 * @property Carbon|null $asked_at
 * @property Carbon $seen_at
 * @property Carbon|null $missing_at
 * @property int $fails
 * @property int|null $work_account
 * @property string|null $work_id
 * @property string|null $work_since
 * @property string|null $work
 * @property bool $work_done
 * @property int $work_rule
 * @property-read Account $account
 * @property-read User $user
 */
final class Repository extends Model
{
    public const MADE = 'made';

    public const HELPS = 'helps';

    public const COPY = 'copy';

    /** Shown, but the service hasn't been asked yet how much of it is theirs. */
    public const READING = 'reading';

    /** At most this many stand on somebody's page. */
    public const SHOWN = 24;

    /** No private project counts for it. */
    public const NO_WORK = ['work_account' => null, 'work_id' => null, 'work_since' => null, 'work' => null, 'work_done' => false, 'work_rule' => 0];

    protected $table = 'forumwright_projects_repositories';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['languages' => 'array', 'versions' => 'array', 'own' => 'boolean', 'copy' => 'boolean', 'shown' => 'boolean', 'changes' => 'integer', 'place' => 'integer', 'pushed_at' => 'datetime', 'asked_at' => 'datetime', 'seen_at' => 'datetime', 'missing_at' => 'datetime', 'fails' => 'integer', 'work_account' => 'integer', 'work_done' => 'boolean', 'work_rule' => 'integer'];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function owner(): string
    {
        return explode('/', $this->path, 2)[0];
    }

    /** The last part of its address: "social-groups". */
    public function folder(): string
    {
        return explode('/', $this->path, 2)[1] ?? $this->path;
    }

    /** What it's called on the page: the member's words, or a title made from its folder. */
    public function name(): string
    {
        return $this->title ?? Text::title($this->folder());
    }

    /** What it's about, without links. */
    public function says(): ?string
    {
        return Text::linkless($this->about);
    }

    /** Changes of the last year in the private project that counts for this one, once they've been read. */
    public function privately(string $today): ?int
    {
        return $this->work_account !== null && $this->work_done && $this->work !== null ? Year::unpack($this->work)->total($today) : null;
    }

    public function part(): ?string
    {
        return $this->own ? ($this->copy ? self::COPY : self::MADE) : ($this->role ?? ($this->shown && $this->asked_at === null ? self::READING : null));
    }
}
