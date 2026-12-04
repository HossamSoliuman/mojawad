<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Radio listening has no recitation or reciter, so both become optional.
     */
    public function up(): void
    {
        Schema::table('listen_events', function (Blueprint $t) {
            $t->unsignedBigInteger('tilawa_id')->nullable()->change();
            $t->unsignedBigInteger('qari_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('listen_events')->whereNull('tilawa_id')->delete();

        Schema::table('listen_events', function (Blueprint $t) {
            $t->unsignedBigInteger('tilawa_id')->nullable(false)->change();
            $t->unsignedBigInteger('qari_id')->nullable(false)->change();
        });
    }
};
