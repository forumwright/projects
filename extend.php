<?php

use Forumwright\Extend\Admin;
use Forumwright\Extend\Block;
use Forumwright\Extend\Livewire;
use Forumwright\Extend\Locales;
use Forumwright\Extend\Permission;
use Forumwright\Extend\PersonalData;
use Forumwright\Extend\Routes;
use Forumwright\Extend\Schedule;
use Forumwright\Extend\Settings;
use Forumwright\Extend\View;
use Forumwright\Projects\Admin\Overview;
use Forumwright\Projects\MembersData;
use Forumwright\Projects\OnPage;
use Forumwright\Projects\OnProfile;
use Forumwright\Projects\Pages\Own;
use Forumwright\Projects\Round;
use Forumwright\Projects\Start;
use Forumwright\Projects\Sweep;
use Illuminate\Console\Scheduling\Schedule as Scheduler;

$words = require __DIR__.'/resources/lang/en/admin.php'; // core shows these as they are, without translating them
$right = $words['right'];

return [
    new Start,

    // Without a session nobody is let into a closed community, members neither. These two files have nothing about anybody in them.
    (new Routes('web'))->file(__DIR__.'/routes.php')->openWhenClosed('projects.file', $words['files_open'], beforeOpening: true),

    (new View)->namespace('projects', __DIR__.'/resources/views')->icons('projects', [
        'folder' => 'M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z',
        'again' => 'M19 8a7.500 7.500 0 0 0-13.500 1M5 4.500V9h4.500M5 16a7.500 7.500 0 0 0 13.500-1M19 19.500V15h-4.500',
        'grip' => 'M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01',
    ])
        ->slot('profile.tabs', fn (array $about) => app(OnProfile::class)->tab($about), 5)
        ->slot('profile.under_head', fn (array $about) => app(OnProfile::class)->card($about), 5)
        ->slot('settings.tabs', 'projects::slots.settings-tab')
        ->slot('settings.erase.goes', 'projects::slots.erase-goes')
        ->slot('legal.privacy.after', 'projects::slots.privacy'),

    new Locales(__DIR__.'/resources/lang', 'projects'),

    (new Livewire)->component('forumwright-projects-own', Own::class),

    (new Block)->add(OnPage::class),

    (new Admin)->page(Overview::class),

    (new Permission)->add('projects.setup', $right[0], $right[1], section: 'Running the site'),

    (new Settings)->default('forumwright-projects.on.github', true),

    (new PersonalData)->declare(MembersData::declare(...)),

    new MembersData,

    (new Schedule)->add(function (Scheduler $schedule) {
        $schedule->call(fn () => app(Round::class)->run())->everyMinute()->name('forumwright-projects')->withoutOverlapping(3); // a run takes 20 seconds at most; killed, it's free again after three minutes
        $schedule->call(fn () => app(Sweep::class)->run())->daily()->name('forumwright-projects-sweep')->withoutOverlapping(30);
    }),
];
