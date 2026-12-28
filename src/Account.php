<?php

namespace Forumwright\Projects;

use Forumwright\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * An account somewhere that a member says is theirs, and then has proven.
 *
 * @property int $id
 * @property int $user_id
 * @property string $service
 * @property string|null $remote_id
 * @property string $name
 * @property string|null $claim
 * @property string|null $called
 * @property string $state
 * @property string|null $stage
 * @property int $page
 * @property string|null $fill_to
 * @property string|null $fill_from
 * @property Carbon|null $fill_at
 * @property array<string, int>|null $fill_part
 * @property bool $filled
 * @property string|null $secret
 * @property string|null $work_to
 * @property string|null $work_from
 * @property bool $skipped
 * @property string|null $feed
 * @property string|null $counted
 * @property Carbon|null $gone_at
 * @property string|null $swept_on
 * @property int $elsewhere
 * @property int $fails
 * @property string|null $trouble gone, silent, key
 * @property Carbon|null $failed_at
 * @property Carbon|null $proven_at
 * @property Carbon|null $round_at
 * @property Carbon|null $looked_at
 * @property Carbon|null $next_at
 * @property int $wants
 * @property Carbon|null $created_at
 * @property-read User $user
 */
final class Account extends Model
{
    public const WAITING = 'waiting';

    public const PROVEN = 'proven';

    /** The service didn't know it on three days. Nobody else sees it, and after thirty days it's deleted. */
    public const GONE = 'gone';

    /** What a member can ask for between two steps. A run may be in the middle of one, so it's only written down, and the next step begins with it. */
    public const DETAILS = 1;

    public const WORK = 2;

    public const ALL = 4;

    /** With a key it sees more than before: the whole year once more. */
    public const YEAR = 8;

    protected $table = 'forumwright_projects_accounts';

    protected $guarded = [];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['filled' => 'boolean', 'skipped' => 'boolean', 'gone_at' => 'datetime', 'fill_at' => 'datetime', 'fill_part' => 'array', 'page' => 'integer', 'elsewhere' => 'integer', 'fails' => 'integer', 'wants' => 'integer', 'failed_at' => 'datetime', 'proven_at' => 'datetime', 'round_at' => 'datetime', 'looked_at' => 'datetime', 'next_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Repository, $this> */
    public function repositories(): HasMany
    {
        return $this->hasMany(Repository::class);
    }

    /** For names and addresses on a page: it has no key in it. */
    public function at(): Service
    {
        return app(Services::class)->get($this->service);
    }

    /** What the place is called on a page: the member's own name for it, or its address. The address is always beside it, as the link or in the title. */
    public function label(): string
    {
        return $this->called ?? $this->at()->label();
    }

    /** For asking, with the member's key when there is one. */
    public function asks(): Service
    {
        return $this->at()->as($this->key());
    }

    /** Encrypted with the site's own key. When that one has changed, nobody can read it anymore: then it's as if the service didn't take it. */
    private function key(): ?string
    {
        try {
            return $this->secret === null ? null : Crypt::decryptString($this->secret);
        } catch (DecryptException) {
            return '-';
        }
    }

    public function lock(#[SensitiveParameter] string $key): void
    {
        $this->secret = Crypt::encryptString($key);
    }

    /** @return array<string, mixed> never the key, also when somebody looks into it for a mistake */
    public function __debugInfo(): array
    {
        return ['id' => $this->id, 'service' => $this->service, 'state' => $this->state];
    }

    /** A date as it's kept: some databases give it back with a time. */
    public function day(string $column): ?string
    {
        $v = $this->getAttribute($column);

        return $v === null ? null : substr((string) $v, 0, 10);
    }

    /** With everything read from there. Said out loud for each table: not every database is told to do it by itself. */
    public function forget(): void
    {
        DB::transaction(function (): void {
            Repository::query()->where('user_id', $this->user_id)->where('work_account', $this->id)->update(Repository::NO_WORK);
            Repository::query()->where('account_id', $this->id)->delete();
            DB::table('forumwright_projects_years')->where('account_id', $this->id)->delete();
            self::query()->whereKey($this->id)->delete();
            if (! self::query()->where('user_id', $this->user_id)->where('state', '!=', self::WAITING)->exists()) {
                Member::query()->whereKey($this->user_id)->update(['open' => false]); // the next account is looked at first, too
            }
        }, 3);
        $this->exists = false;
    }
}
