<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Publications only ever pointed at a recitation. Deliveries point at a content
 * item instead, so long videos, shorts and posts share one record of what went
 * out to which channel. Existing recitations in production, clips and Facebook
 * posts get their content items here, and their posting history moves over.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::rename('publications', 'deliveries');

        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropUnique('publications_tilawa_id_platform_unique');
            $table->dropIndex('publications_platform_status_index');
        });

        Schema::table('deliveries', function (Blueprint $table) {
            $table->renameColumn('platform', 'channel');
        });

        Schema::table('deliveries', function (Blueprint $table) {
            $table->foreignId('content_item_id')->nullable()->after('id')->constrained('content_items')->cascadeOnDelete();
            $table->timestamp('scheduled_at')->nullable()->after('error');
        });

        $this->createLongVideoItems();
        $this->linkDeliveries();

        // The foreign key still carries the old table name, and PostgreSQL drops it
        // together with the column.
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('deliveries', function (Blueprint $table) {
                $table->dropForeign(['tilawa_id']);
            });
        }

        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropColumn('tilawa_id');
            $table->unique(['content_item_id', 'channel']);
            $table->index(['channel', 'status']);
        });

        $this->createShortItems();
        $this->createPostItems();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->foreignId('tilawa_id')->nullable()->after('id')->constrained('tilawat')->cascadeOnDelete();
        });

        DB::table('deliveries')->whereNotIn('channel', ['youtube', 'facebook', 'podcast'])->delete();

        foreach (DB::table('deliveries')->get() as $delivery) {
            $item = DB::table('content_items')->find($delivery->content_item_id);

            if ($item === null || $item->type !== 'long_video') {
                DB::table('deliveries')->where('id', $delivery->id)->delete();

                continue;
            }

            DB::table('deliveries')->where('id', $delivery->id)->update(['tilawa_id' => $item->subject_id]);
        }

        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropUnique(['content_item_id', 'channel']);
            $table->dropIndex(['channel', 'status']);
            $table->dropForeign(['content_item_id']);
        });

        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropColumn(['content_item_id', 'scheduled_at']);
            $table->renameColumn('channel', 'platform');
        });

        Schema::table('deliveries', function (Blueprint $table) {
            $table->unique(['tilawa_id', 'platform']);
            $table->index(['platform', 'status']);
        });

        Schema::rename('deliveries', 'publications');
        DB::table('content_items')->delete();
    }

    private function createLongVideoItems(): void
    {
        $now = now();
        $postedTilawaIds = DB::table('deliveries')->pluck('tilawa_id')->unique();

        DB::table('tilawat')
            ->whereNotNull('production_stage')
            ->orWhereIn('id', $postedTilawaIds)
            ->orderBy('id')
            ->get(['id', 'qari_id', 'title_ar', 'production_stage', 'updated_at'])
            ->each(fn (object $tilawa) => DB::table('content_items')->insert([
                'type' => 'long_video',
                'stage' => 'make',
                'subject_type' => 'tilawa',
                'subject_id' => $tilawa->id,
                'tilawa_id' => $tilawa->id,
                'qari_id' => $tilawa->qari_id,
                'title' => $tilawa->title_ar,
                'approved_at' => in_array($tilawa->production_stage, ['publishing', 'published'], true) ? $tilawa->updated_at : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]));
    }

    private function createShortItems(): void
    {
        $now = now();

        DB::table('video_clips')
            ->leftJoin('tilawat', 'tilawat.id', '=', 'video_clips.tilawa_id')
            ->orderBy('video_clips.id')
            ->get(['video_clips.*', 'tilawat.qari_id', 'tilawat.title_ar'])
            ->each(function (object $clip) use ($now): void {
                $itemId = DB::table('content_items')->insertGetId([
                    'type' => 'short',
                    'stage' => 'make',
                    'subject_type' => 'video_clip',
                    'subject_id' => $clip->id,
                    'tilawa_id' => $clip->tilawa_id,
                    'qari_id' => $clip->qari_id,
                    'title' => $clip->title_ar,
                    'approved_at' => $clip->tiktok_url ? $clip->updated_at : null,
                    'created_at' => $clip->created_at,
                    'updated_at' => $now,
                ]);

                if ($clip->tiktok_url) {
                    DB::table('deliveries')->insert([
                        'content_item_id' => $itemId,
                        'channel' => 'tiktok',
                        'status' => 'completed',
                        'external_url' => $clip->tiktok_url,
                        'published_at' => $clip->updated_at,
                        'created_by' => $clip->created_by,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            });
    }

    private function createPostItems(): void
    {
        $now = now();

        DB::table('facebook_posts')->orderBy('id')->get()->each(function (object $post) use ($now): void {
            $itemId = DB::table('content_items')->insertGetId([
                'type' => 'post',
                'stage' => 'make',
                'subject_type' => 'facebook_post',
                'subject_id' => $post->id,
                'tilawa_id' => null,
                'qari_id' => null,
                'title' => $post->title,
                'approved_at' => in_array($post->status, ['scheduled', 'published', 'archived'], true) ? $post->updated_at : null,
                'created_at' => $post->created_at,
                'updated_at' => $now,
            ]);

            if (in_array($post->status, ['scheduled', 'published'], true)) {
                DB::table('deliveries')->insert([
                    'content_item_id' => $itemId,
                    'channel' => 'facebook',
                    'status' => $post->status === 'published' ? 'completed' : 'pending',
                    'external_id' => $post->external_id,
                    'external_url' => $post->external_url,
                    'error' => $post->publish_error,
                    'scheduled_at' => $post->scheduled_for,
                    'published_at' => $post->published_at,
                    'created_by' => $post->created_by,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    private function linkDeliveries(): void
    {
        DB::table('content_items')
            ->where('type', 'long_video')
            ->get(['id', 'subject_id'])
            ->each(fn (object $item) => DB::table('deliveries')
                ->whereNull('content_item_id')
                ->where('tilawa_id', $item->subject_id)
                ->update(['content_item_id' => $item->id]));

        DB::table('deliveries')->whereNull('content_item_id')->delete();
    }
};
