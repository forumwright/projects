<?php

namespace Forumwright\Projects;

use Forumwright\Models\User;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/** The tab and the card on somebody's profile. */
final class OnProfile
{
    public function __construct(private readonly Shown $shown, private readonly Services $services) {}

    /** @param  array<string, mixed>  $about */
    public function tab(array $about): Htmlable
    {
        $user = $about['user'] ?? null;
        $code = $user instanceof User ? $this->shown->to(self::viewer(), $user) : null;

        return new HtmlString($code === null ? '' : view('projects::slots.tab', ['user' => $user, 'n' => $code->projects->count()])->render());
    }

    /** @param  array<string, mixed>  $about */
    public function card(array $about): Htmlable
    {
        $user = $about['user'] ?? null;
        if (! $user instanceof User) {
            return new HtmlString('');
        }
        $code = $this->shown->to(self::viewer(), $user);
        if ($code !== null) {
            return new HtmlString(view('projects::card', ['user' => $user, 'code' => $code])->render());
        }

        return new HtmlString(self::viewer()?->is($user) ? $this->own($user) : '');
    }

    /** What only they see on their own profile while there's nothing for others. */
    private function own(User $user): string
    {
        if ($this->services->open() === [] || ! $user->hasVerifiedEmail()) {
            return '';
        }
        $me = Member::query()->find($user->id);
        $account = $me === null ? null : Account::query()->where('user_id', $user->id)->where('state', '!=', Account::WAITING)->orderByDesc('id')->first();
        if ($account === null) {
            return $me?->no_thanks ? '' : view('projects::parts.empty')->render();
        }
        if ($account->state === Account::GONE) {
            return view('projects::parts.gone', ['account' => $account])->render();
        }

        return $me->open || $me->held || ! $this->services->on($account->service) ? '' : view('projects::parts.nearly')->render();
    }

    private static function viewer(): ?User
    {
        $me = auth()->user();

        return $me instanceof User ? $me : null;
    }
}
