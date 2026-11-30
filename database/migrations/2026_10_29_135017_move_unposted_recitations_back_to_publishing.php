<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Published now means posted on YouTube or Facebook. Recitations that
     * reached the Published stage through the retired podcast option go back
     * to Publishing so they can be posted by hand.
     */
    public function up(): void
    {
        $postedIds = DB::table('publications')
            ->whereIn('platform', ['youtube', 'facebook'])
            ->where('status', 'completed')
            ->pluck('tilawa_id');

        DB::table('tilawat')
            ->where('production_stage', 'published')
            ->whereNotIn('id', $postedIds)
            ->update(['production_stage' => 'publishing']);
    }

    public function down(): void
    {
        //
    }
};
