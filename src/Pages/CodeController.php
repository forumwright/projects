<?php

namespace Forumwright\Projects\Pages;

use Forumwright\Members\Handle;
use Forumwright\Models\User;
use Forumwright\Profiles\Dossiers;
use Forumwright\Projects\Account;
use Forumwright\Projects\Connect;
use Forumwright\Projects\Everybody;
use Forumwright\Projects\Member;
use Forumwright\Projects\Shown;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Somebody's code page: plain Blade, read from our own tables only. */
final class CodeController extends Controller
{
    public function show(Request $request, string $handle, Shown $shown, Dossiers $dossiers): View|RedirectResponse
    {
        $viewer = self::viewer($request);
        $user = User::query()->where('handle', Handle::normalize($handle))->first();
        abort_if($user === null || ! self::there($user, $viewer), 404);
        if ($handle !== $user->handle) {
            return redirect()->route('projects.of', $user->handle, 301);
        }
        $code = $shown->to($viewer, $user) ?? abort(404);

        return view('projects::page', ['user' => $user, 'code' => $code, 'about' => self::about($dossiers, $user, $viewer)]);
    }

    /** Everybody's projects, as far as this visitor may see them: where the page builder's block leads. */
    public function all(Request $request, Everybody $everybody): View
    {
        $viewer = self::viewer($request);
        $projects = $everybody->all($viewer);
        abort_if($projects->isEmpty() && $projects->currentPage() > 1, 404);

        return view('projects::everybody', ['projects' => $projects, 'members' => $projects->isEmpty() ? 0 : $everybody->members($viewer)]);
    }

    /** The short address somebody has on their profile elsewhere. It leads to their code page, or to their profile while there's none. */
    public function address(Request $request, string $word, Shown $shown): RedirectResponse
    {
        [$viewer, $user] = [self::viewer($request), Member::query()->where('word', strtolower($word))->first()?->user];
        abort_if($user === null || ! self::there($user, $viewer), 404); // it doesn't say whose it is, either

        return redirect()->route($shown->to($viewer, $user) === null ? 'forumwright.profile' : 'projects.of', $user->handle)->header('X-Robots-Tag', 'noindex');
    }

    public function noThanks(Request $request): RedirectResponse
    {
        $me = self::viewer($request) ?? abort(403);
        Member::of($me)->update(['no_thanks' => true]);

        return redirect()->route('forumwright.profile', $me->handle)->with('status', __('projects::page.empty.gone'));
    }

    public function again(Request $request, Connect $connect): RedirectResponse
    {
        $me = self::viewer($request) ?? abort(403);

        return redirect()->route('forumwright.profile', $me->handle)->with('status', $connect->again($me));
    }

    public function disconnect(Request $request, Connect $connect): RedirectResponse
    {
        $me = self::viewer($request) ?? abort(403);
        $account = Account::query()->where('user_id', $me->id)->find($request->integer('account'));

        return redirect()->route('forumwright.profile', $me->handle)->with('status', $account === null ? null : $connect->end($account));
    }

    /** Whether core would show this profile at all. */
    private static function there(User $user, ?User $viewer): bool
    {
        return $user->anonymized_at === null && $user->email_verified_at !== null && ! $user->isSuspended() && $user->showsTo($viewer);
    }

    /**
     * What core's professional profile says at the top, as far as this viewer may read it.
     *
     * @return array{line: string|null, jobs: string|null}
     */
    private static function about(Dossiers $dossiers, User $user, ?User $viewer): array
    {
        if (! $dossiers->enabled()) {
            return ['line' => null, 'jobs' => null];
        }
        $d = $dossiers->find($user);
        $may = $dossiers->visibility($d);

        return [
            'line' => $dossiers->sees($may['about'], $user, $viewer) ? $d->headline : null,
            'jobs' => in_array('jobs', (array) $d->open_to, true) && $dossiers->sees($may['open_to'], $user, $viewer) ? ($dossiers->openToOptions()['jobs'] ?? null) : null,
        ];
    }

    private static function viewer(Request $request): ?User
    {
        return $request->user() instanceof User ? $request->user() : null;
    }
}
