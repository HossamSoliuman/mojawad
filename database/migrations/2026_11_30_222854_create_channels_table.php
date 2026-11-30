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
        Schema::create('channels', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->string('mode')->default('manual');
            $table->boolean('is_active')->default(true);
            $table->json('accepts');
            $table->string('handle')->nullable();
            $table->string('url')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();

        DB::table('channels')->insert(collect([
            ['key' => 'site', 'name' => 'mojawad.com', 'mode' => 'auto', 'accepts' => ['recitation'], 'url' => config('app.url')],
            ['key' => 'youtube', 'name' => 'YouTube', 'mode' => 'manual', 'accepts' => ['long_video', 'short']],
            ['key' => 'facebook', 'name' => 'Facebook', 'mode' => 'manual', 'accepts' => ['long_video', 'short', 'post']],
            ['key' => 'instagram', 'name' => 'Instagram', 'mode' => 'manual', 'accepts' => ['short', 'post'], 'is_active' => false],
            ['key' => 'tiktok', 'name' => 'TikTok', 'mode' => 'manual', 'accepts' => ['short']],
            ['key' => 'podcast', 'name' => 'Podcast', 'mode' => 'auto', 'accepts' => ['long_video'], 'is_active' => false],
        ])->map(fn (array $channel, int $index) => [
            'key' => $channel['key'],
            'name' => $channel['name'],
            'mode' => $channel['mode'],
            'is_active' => $channel['is_active'] ?? true,
            'accepts' => json_encode($channel['accepts']),
            'handle' => null,
            'url' => $channel['url'] ?? null,
            'sort_order' => $index,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all());
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('channels');
    }
};
