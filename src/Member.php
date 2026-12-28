<?php

namespace Forumwright\Projects;

use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * What a member has decided about their code page.
 *
 * @property int $user_id
 * @property string $word the end of their own address
 * @property string $sees who may see it, in core's words
 * @property bool $open
 * @property bool $held the team took it off the profile
 * @property bool $no_thanks
 * @property string|null $moved
 * @property-read User $user
 */
final class Member extends Model
{
    /** Without the letters and numbers people mix up. */
    private const LETTERS = '23456789abcdefghjkmnpqrstuvwxyz';

    protected $table = 'forumwright_projects_members';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $guarded = [];

    protected $attributes = ['sees' => 'everyone', 'open' => false, 'held' => false, 'no_thanks' => false];

    protected function casts(): array
    {
        return ['open' => 'boolean', 'held' => 'boolean', 'no_thanks' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function of(User $user): self
    {
        for ($try = 0; ; $try++) {
            $there = self::query()->find($user->id);
            if ($there !== null) {
                return $there;
            }
            try {
                return DB::transaction(fn (): self => self::query()->create(['user_id' => $user->id, 'word' => self::word()])->refresh());
            } catch (UniqueConstraintViolationException $e) { // made in another tab just now, or the word is taken
                if ($try > 3) {
                    throw $e;
                }
            }
        }
    }

    /** Where their address leads: community.example/code/7kq2m9xd */
    public function address(): string
    {
        return route('projects.address', $this->word);
    }

    private static function word(): string
    {
        $out = '';
        for ($i = 0; $i < 8; $i++) {
            $out .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
        }

        return $out;
    }
}
