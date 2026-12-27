<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('video_clips', function (Blueprint $table) {
            $table->json('edit')->nullable()->after('subtitles');
            $table->string('status')->default('pending')->change();
        });

        // PostgreSQL keeps the old list of allowed statuses as a check constraint,
        // which would refuse drafts.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('alter table video_clips drop constraint if exists video_clips_status_check');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('video_clips', function (Blueprint $table) {
            $table->dropColumn('edit');
        });
    }
};
