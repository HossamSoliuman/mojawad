<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const THEMES = 'shorts.photo_themes';

    private const REMOVED_LIBRARY = 'shorts.removed_library_photos';

    /**
     * What was kept about the photos in two settings moves here, one row for
     * each photo, so two people can work on different photos at once.
     */
    public function up(): void
    {
        Schema::create('short_photos', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('theme', 20)->default('general');
            $table->string('source', 500)->nullable();
            $table->string('verdict', 20)->nullable();
            $table->json('flaws')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
        });

        $rows = [];

        foreach ($this->setting(self::THEMES) as $key => $theme) {
            $rows[$key] = ['key' => $key, 'theme' => $theme, 'removed_at' => null];
        }

        foreach ($this->setting(self::REMOVED_LIBRARY) as $name) {
            $key = 'library:'.$name;
            $rows[$key] = ['key' => $key, 'theme' => $rows[$key]['theme'] ?? 'general', 'removed_at' => now()];
        }

        DB::table('short_photos')->insert(array_map(
            fn (array $row) => [...$row, 'created_at' => now(), 'updated_at' => now()],
            array_values($rows),
        ));

        DB::table('settings')->whereIn('key', [self::THEMES, self::REMOVED_LIBRARY])->delete();
    }

    public function down(): void
    {
        Schema::dropIfExists('short_photos');
    }

    /**
     * @return array<int|string, string>
     */
    private function setting(string $key): array
    {
        return (array) json_decode((string) DB::table('settings')->where('key', $key)->value('value'), true);
    }
};
