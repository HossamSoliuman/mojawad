<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Titles made from the old pattern spelled "سورة", "الآية" and "إلى" wrong.
     * Written straight to the tables so no media file is renamed.
     */
    public function up(): void
    {
        foreach (['tilawat' => 'title_ar', 'content_items' => 'title'] as $table => $column) {
            DB::table($table)
                ->where($column, 'like', 'ما تيسر من سوره %')
                ->orderBy('id')
                ->select(['id', $column])
                ->get()
                ->each(function (object $row) use ($table, $column): void {
                    DB::table($table)->where('id', $row->id)->update([
                        $column => str_replace(
                            ['ما تيسر من سوره ', ' من الايه ', ' الي الايه '],
                            ['ما تيسر من سورة ', ' من الآية ', ' إلى الآية '],
                            $row->{$column},
                        ),
                    ]);
                });
        }
    }

    public function down(): void {}
};
