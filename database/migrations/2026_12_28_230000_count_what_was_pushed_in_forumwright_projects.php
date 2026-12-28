<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forumwright_projects_accounts', function (Blueprint $t) {
            $t->mediumText('feed')->nullable(); // a day that's too long for one run: what's been read of it so far
            $t->string('counted', 16)->nullable(); // a mark of the year as it was written last. 0.1.0 leaves another one, or none
        });
        Schema::table('forumwright_projects_repositories', function (Blueprint $t) {
            $t->unsignedTinyInteger('work_rule')->default(0); // how its private work was counted: Round::RULE
        });
        // 0.1.0 took every event at a Forgejo or Gitea for a change, tags and new branches, too. Those years are read again, from the
        // beginning and by themselves. The wrong numbers go now: until the right ones are there, the page says that it's still reading
        $there = DB::table('forumwright_projects_accounts')->where('service', '!=', 'github')->pluck('id');
        foreach ($there->chunk(500) as $some) {
            DB::table('forumwright_projects_years')->whereIn('account_id', $some)->delete();
            DB::table('forumwright_projects_accounts')->whereIn('id', $some)->update(['filled' => false, 'fill_to' => null, 'fill_from' => null, 'fill_at' => null, 'fill_part' => null, 'work_to' => null, 'work_from' => null]);
            DB::table('forumwright_projects_accounts')->whereIn('id', $some)->where('state', 'proven')->update(['stage' => null, 'next_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('forumwright_projects_accounts', fn (Blueprint $t) => $t->dropColumn(['feed', 'counted']));
        Schema::table('forumwright_projects_repositories', fn (Blueprint $t) => $t->dropColumn('work_rule'));
    }
};
