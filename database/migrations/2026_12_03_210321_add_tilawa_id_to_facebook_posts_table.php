<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A post can be written about a recitation: it then hangs in that
     * recitation's tree and links to its page.
     */
    public function up(): void
    {
        Schema::table('facebook_posts', function (Blueprint $table) {
            $table->foreignId('tilawa_id')->nullable()->after('facebook_campaign_id')->constrained('tilawat')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('facebook_posts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tilawa_id');
        });
    }
};
