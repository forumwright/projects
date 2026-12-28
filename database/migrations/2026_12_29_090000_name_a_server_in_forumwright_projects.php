<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forumwright_projects_accounts', function (Blueprint $t) {
            $t->string('called', 40)->nullable(); // the member's own name for a server its owner has named. Empty: its address
        });
    }

    public function down(): void
    {
        Schema::table('forumwright_projects_accounts', fn (Blueprint $t) => $t->dropColumn('called'));
    }
};
