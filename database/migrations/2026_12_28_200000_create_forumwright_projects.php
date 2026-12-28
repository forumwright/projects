<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a member has decided, and the word in their own address
        Schema::create('forumwright_projects_members', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $t->string('word', 16)->unique();
            $t->string('sees', 12)->default('everyone'); // core's four words, Profiles\Dossiers::VISIBILITY
            $t->boolean('open')->default(false); // nothing shows before they've looked at it
            $t->boolean('held')->default(false); // the team took it off the profile
            $t->boolean('no_thanks')->default(false); // "Not for me" on the empty card
            $t->string('moved', 160)->nullable(); // an account of theirs that somebody else has proven since
            $t->timestamps();
        });

        Schema::create('forumwright_projects_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('service', 100); // github, or the name of a server
            $t->string('remote_id', 40)->nullable(); // the service's own number: a name can be given up and taken by somebody else
            $t->string('name', 100);
            $t->string('claim', 150)->nullable()->unique(); // service and number once it's proven: one account belongs to one member
            $t->text('secret')->nullable(); // the member's own key, encrypted with the site's
            $t->string('state', 12); // waiting, proven, gone
            $t->string('stage', 12)->nullable(); // what's next in this round, nothing between two rounds
            $t->unsignedSmallInteger('page')->default(1); // of the list
            $t->date('fill_to')->nullable(); // the year is read from today backward: the next day to read, and where to stop
            $t->date('fill_from')->nullable();
            $t->dateTime('fill_at')->nullable(); // the moment to go on from, in UTC, and what's been counted of days that aren't complete yet
            $t->text('fill_part')->nullable();
            $t->boolean('filled')->default(false); // the whole year has been read once
            $t->date('swept_on')->nullable(); // the last time five weeks were read again
            $t->date('work_to')->nullable(); // private work is read day by day, from today backward, too: the next day, and where to stop
            $t->date('work_from')->nullable();
            $t->unsignedInteger('elsewhere')->default(0); // changes of this year in other people's projects
            $t->unsignedTinyInteger('fails')->default(0);
            $t->string('trouble', 20)->nullable();
            $t->dateTime('failed_at')->nullable();
            $t->boolean('skipped')->default(false); // something never answered in this round, and it went on without
            $t->dateTime('gone_at')->nullable(); // since when the service hasn't known it, once it's hidden
            $t->dateTime('proven_at')->nullable();
            $t->dateTime('round_at')->nullable(); // when this round began
            $t->dateTime('looked_at')->nullable(); // when the last one was finished
            $t->dateTime('next_at')->nullable()->index();
            $t->unsignedSmallInteger('wants')->default(0); // what its member has asked for since the last step: Account::DETAILS, WORK, ALL
            $t->timestamps();
        });

        // One small row for a year, not 365
        Schema::create('forumwright_projects_years', function (Blueprint $t) {
            $t->foreignId('account_id')->primary()->constrained('forumwright_projects_accounts')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->date('last_on'); // the newest day in it
            $t->text('days'); // numbers with commas, the newest day first
        });

        Schema::create('forumwright_projects_repositories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained('forumwright_projects_accounts')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('remote_id', 40);
            $t->string('path', 210); // owner/name
            $t->string('title', 80)->nullable(); // the member's own words for the name
            $t->string('about', 300)->nullable();
            $t->string('language', 40)->nullable();
            $t->text('languages')->nullable(); // name => size
            $t->text('versions')->nullable(); // the newest first: [name, when]
            $t->boolean('own'); // it belongs to the account itself
            $t->boolean('copy')->default(false); // a fork
            $t->string('role', 8)->nullable(); // made, helps
            $t->unsignedInteger('changes')->default(0); // theirs in it
            $t->boolean('shown')->default(false);
            $t->unsignedSmallInteger('place')->default(0);
            $t->dateTime('pushed_at')->nullable();
            $t->dateTime('asked_at')->nullable(); // when languages, versions and role were read
            $t->dateTime('seen_at'); // when the service last had it in a list
            $t->dateTime('missing_at')->nullable(); // not there anymore, or not for everybody: hidden at once, deleted when it isn't back a round later
            $t->unsignedTinyInteger('fails')->default(0); // in this round
            $t->unsignedBigInteger('work_account')->nullable(); // a private project that counts for this one: whose account, its number there, and its first day. Never its name
            $t->string('work_id', 40)->nullable();
            $t->date('work_since')->nullable();
            $t->text('work')->nullable(); // like a year: the newest day | numbers with commas
            $t->boolean('work_done')->default(false); // read back to its first day
            $t->unique(['account_id', 'remote_id'], DB::getTablePrefix().'projects_one_of_each'); // Laravel's own name would be too long for MySQL with a longer prefix
            $t->index(['user_id', 'shown']);
        });
    }

    public function down(): void
    {
        foreach (['repositories', 'years', 'accounts', 'members'] as $table) {
            Schema::dropIfExists('forumwright_projects_'.$table);
        }
    }
};
