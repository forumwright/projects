<?php

namespace Forumwright\Projects;

use Forumwright\Extend\BaseExtender;
use Forumwright\Extensions\Extension;
use Forumwright\Members\ExportingAccount;
use Forumwright\Privacy\PersonalData as Data;
use Illuminate\Contracts\Foundation\Application;

/**
 * What's kept about members: in their own download, and gone with their account. The answers are a plain list on purpose: core can
 * then erase somebody while this extension is off, or has been taken out with its tables left behind.
 */
final class MembersData extends BaseExtender
{
    public static function declare(Data $data): Data
    {
        $tables = array_map(fn (string $t): string => 'forumwright_projects_'.$t, ['members', 'accounts', 'years', 'repositories']);
        foreach (array_reverse($tables) as $table) {
            $data->table($table, ['user_id' => Data::DELETE]);
        }

        return $data->inDownload('projects/projects.json', ...$tables);
    }

    public function boot(Application $app, Extension $extension): void
    {
        $app['events']->listen(ExportingAccount::class, function (ExportingAccount $export): void {
            $me = Member::query()->find($export->user->id);
            if ($me === null) {
                return;
            }
            $accounts = [];
            foreach (Account::query()->where('user_id', $export->user->id)->orderBy('id')->get() as $a) {
                $year = Year::read($a->id);
                $accounts[] = [
                    'service' => $a->at()->label(), 'your_name_for_it' => $a->called, 'name' => $a->name, 'its_number_there' => $a->remote_id, 'key' => $a->secret === null ? null : __('projects::data.key'),
                    'state' => __('projects::data.state.'.$a->state), 'proven' => $a->proven_at?->toIso8601String(), 'last_looked_at' => $a->looked_at?->toIso8601String(),
                    'changes_by_day' => $year === null ? [] : $year->all(),
                    'projects' => $a->repositories()->orderByDesc('shown')->orderBy('place')->orderBy('path')->get()->map(fn (Repository $r): array => array_filter([
                        'address' => $a->at()->url($r->path), 'your_title' => $r->title, 'about' => $r->about, 'languages' => $r->languages, 'versions' => $r->versions,
                        'part' => $r->part() === null ? null : __('projects::page.part.'.$r->part()), 'changes_by_you' => $r->own ? null : $r->changes, 'last_change' => $r->pushed_at?->toIso8601String(), 'on_your_page' => $r->shown, 'private_changes_in_a_year' => $r->privately(gmdate('Y-m-d')),
                    ], fn (mixed $v): bool => $v !== null && $v !== []))->all(),
                ];
            }
            $export->zip->addFromString('projects/projects.json', json_encode([
                'your_address' => $me->address(), 'on_your_profile' => $me->open && ! $me->held, 'who_sees_it' => __('projects::own.sees.'.$me->sees), 'taken_down_by_the_team' => $me->held, 'accounts' => $accounts,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
        });
    }
}
