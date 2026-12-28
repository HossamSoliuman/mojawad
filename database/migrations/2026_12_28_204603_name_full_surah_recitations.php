<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Recitations checked against their audio and original file names:
     * id => [title it had, corrected columns].
     *
     * @var array<int, array{0: string, 1: array<string, int|string|null>}>
     */
    private const CORRECTIONS = [
        87 => ['ما تيسر من سورة التين', ['title_ar' => 'سورة التين كاملة', 'ayah_from' => 1, 'ayah_to' => 8, 'ayah_confidence' => 'high']],
        88 => ['ما تيسر من سورة الشرح', ['title_ar' => 'سورة الشرح كاملة', 'ayah_from' => 1, 'ayah_to' => 8, 'ayah_confidence' => 'high']],
        89 => ['ما تيسر من سورة الضحى', ['title_ar' => 'سورة الضحى كاملة', 'ayah_from' => 1, 'ayah_to' => 11, 'ayah_confidence' => 'high']],
        91 => ['ما تيسر من سورة القلم', ['title_ar' => 'سورة القلم كاملة', 'ayah_from' => 1, 'ayah_to' => 52, 'ayah_confidence' => 'high']],
        118 => ['ما تيسر من سورة الإخلاص من الآية 1 إلى الآية 4', ['title_ar' => 'سورة الإخلاص كاملة', 'ayah_from' => 1, 'ayah_to' => 4, 'ayah_confidence' => 'high']],
        119 => ['ما تيسر من سورة البروج', ['title_ar' => 'سورة البروج كاملة', 'ayah_from' => 1, 'ayah_to' => 22, 'ayah_confidence' => 'high']],
        120 => ['ما تيسر من سورتي الشرح والإخلاص', ['title_ar' => 'سورتا الشرح والإخلاص كاملتان']],
        121 => ['ما تيسر من سورتي الشرح والقدر', ['title_ar' => 'سورتا الشرح والقدر كاملتان']],
        122 => ['ما تيسر من سورة الشمس من الآية 1 إلى الآية 14', ['title_ar' => 'سورة الشمس كاملة', 'ayah_from' => 1, 'ayah_to' => 15, 'ayah_confidence' => 'high']],
        123 => ['ما تيسر من سورة الشمس (الجزء الثاني)', ['title_ar' => 'سورة الشمس كاملة', 'ayah_from' => 1, 'ayah_to' => 15, 'ayah_confidence' => 'high']],
        124 => ['ما تيسر من سورة الضحى من الآية 1 إلى الآية 4', ['title_ar' => 'سورة الضحى كاملة', 'ayah_from' => 1, 'ayah_to' => 11, 'ayah_confidence' => 'high']],
        125 => ['ما تيسر من سورة الفجر من الآية 1 إلى الآية 30', ['title_ar' => 'سورة الفجر كاملة', 'ayah_from' => 1, 'ayah_to' => 30, 'ayah_confidence' => 'high']],
        126 => ['ما تيسر من سورة القمر من الآية 8 إلى الآية 55', ['title_ar' => 'سورة القمر كاملة', 'ayah_from' => 1, 'ayah_to' => 55, 'ayah_confidence' => 'high']],
        127 => ['ما تيسر من سورة ق من الآية 26 إلى الآية 45', ['title_ar' => 'سورة ق كاملة', 'ayah_from' => 1, 'ayah_to' => 45, 'ayah_confidence' => 'high']],
        128 => ['ما تيسر من سورة لقمان من الآية 1 إلى الآية 32', ['title_ar' => 'سورة لقمان كاملة', 'ayah_from' => 1, 'ayah_to' => 34, 'ayah_confidence' => 'high']],
        141 => ['ما تيسر من سورتي الإسراء والقدر', ['title_ar' => 'ما تيسر من سورة الإسراء وسورة القدر كاملة']],
        154 => ['ما تيسر من سورتي القصص والقدر', ['title_ar' => 'ما تيسر من سورة القصص وسورة القدر كاملة']],
        169 => ['ما تيسر من سورة الإنسان', ['title_ar' => 'سورة الإنسان كاملة', 'ayah_from' => 1, 'ayah_to' => 31, 'ayah_confidence' => 'high']],
        170 => ['ما تيسر من سورة الجمعة', ['title_ar' => 'سورة الجمعة كاملة', 'ayah_from' => 1, 'ayah_to' => 11, 'ayah_confidence' => 'high']],
        171 => ['ما تيسر من سورة الشرح', ['title_ar' => 'سورة الشرح كاملة', 'ayah_from' => 1, 'ayah_to' => 8, 'ayah_confidence' => 'high']],
        172 => ['ما تيسر من سورة الصف', ['title_ar' => 'سورة الصف كاملة', 'ayah_from' => 1, 'ayah_to' => 14, 'ayah_confidence' => 'high']],
        173 => ['ما تيسر من سورة الصف (الجزء الأول)', ['title_ar' => 'سورة الصف كاملة', 'ayah_from' => 1, 'ayah_to' => 14, 'ayah_confidence' => 'high']],
        174 => ['ما تيسر من سورة الضحى', ['title_ar' => 'سورة الضحى كاملة', 'ayah_from' => 1, 'ayah_to' => 11, 'ayah_confidence' => 'high']],
        175 => ['ما تيسر من سورة الطارق', ['title_ar' => 'سورة الطارق كاملة', 'ayah_from' => 1, 'ayah_to' => 17, 'ayah_confidence' => 'high']],
        176 => ['ما تيسر من سورة العلق', ['title_ar' => 'سورة العلق كاملة', 'ayah_from' => 1, 'ayah_to' => 19, 'ayah_confidence' => 'high']],
        177 => ['ما تيسر من سور العلق والقارعة والنصر', ['title_ar' => 'سور العلق والقارعة والنصر كاملة']],
        178 => ['ما تيسر من سورتي العلق والكوثر', ['title_ar' => 'سورتا العلق والكوثر كاملتان']],
        179 => ['ما تيسر من سورتي الفاتحة والبقرة', ['title_ar' => 'سورة الفاتحة كاملة وما تيسر من سورة البقرة']],
        180 => ['ما تيسر من سورتي الفاتحة والبقرة', ['title_ar' => 'سورة الفاتحة كاملة وما تيسر من سورة البقرة']],
        182 => ['ما تيسر من سورة الفجر', ['title_ar' => 'سورة الفجر كاملة', 'ayah_from' => 1, 'ayah_to' => 30, 'ayah_confidence' => 'high']],
        183 => ['ما تيسر من سورة الفجر (الجزء الأول)', ['title_ar' => 'سورة الفجر كاملة', 'ayah_from' => 1, 'ayah_to' => 30, 'ayah_confidence' => 'high']],
        184 => ['ما تيسر من سورة القدر', ['title_ar' => 'سورة القدر كاملة', 'ayah_from' => 1, 'ayah_to' => 5, 'ayah_confidence' => 'high']],
        185 => ['ما تيسر من سورة يس', ['title_ar' => 'سورة يس كاملة', 'ayah_from' => 1, 'ayah_to' => 83, 'ayah_confidence' => 'high']],
        244 => ['ما تيسر من سورتي مريم والتكوير', ['title_ar' => 'ما تيسر من سورة مريم وسورة التكوير كاملة']],
        253 => ['ما تيسر من سورة المدثر', ['title_ar' => 'سورة المدثر كاملة', 'ayah_from' => 1, 'ayah_to' => 56, 'ayah_confidence' => 'high']],
        259 => ['ما تيسر من سورة المزمل', ['title_ar' => 'سورة المزمل كاملة', 'ayah_from' => 1, 'ayah_to' => 20, 'ayah_confidence' => 'high']],
        265 => ['ما تيسر من سورتي الحشر والتكوير', ['title_ar' => 'ما تيسر من سورة الحشر وسورة التكوير كاملة']],
        267 => ['ما تيسر من سورة الانفطار', ['title_ar' => 'سورة الانفطار كاملة', 'ayah_from' => 1, 'ayah_to' => 19, 'ayah_confidence' => 'high']],
        278 => ['ما تيسر من سورتي التكوير والفجر', ['title_ar' => 'سورة التكوير كاملة وما تيسر من سورة الفجر']],
        279 => ['ما تيسر من سورة القيامة', ['title_ar' => 'سورة القيامة كاملة', 'ayah_from' => 1, 'ayah_to' => 40, 'ayah_confidence' => 'high']],
        286 => ['ما تيسر من سورة التكوير', ['title_ar' => 'سورة التكوير كاملة', 'ayah_from' => 1, 'ayah_to' => 29, 'ayah_confidence' => 'high']],
        287 => ['050-تسجيل خارجي1', ['title_ar' => 'سورة الغاشية كاملة', 'surah_number' => 88, 'ayah_from' => 1, 'ayah_to' => 26, 'ayah_confidence' => 'high']],
        289 => ['ما تيسر من سورة الفجر', ['title_ar' => 'سورة الفجر كاملة', 'ayah_from' => 1, 'ayah_to' => 30, 'ayah_confidence' => 'high']],
        293 => ['ما تيسر من سورة الشمس', ['title_ar' => 'سورة الشمس كاملة وما تيسر من سورة الضحى', 'surahs' => '[91,93]']],
        296 => ['ما تيسر من سورة الفاتحة', ['title_ar' => 'سورة الفاتحة كاملة وما تيسر من سورة البقرة', 'surahs' => '[1,2]']],
        300 => ['ما تيسر من سور الضحى والشرح والتين', ['title_ar' => 'سور الضحى والشرح والتين كاملة']],
        303 => ['ما تيسر من سورتي الضحى والشرح', ['title_ar' => 'سورتا الضحى والشرح كاملتان']],
        304 => ['ما تيسر من سورة البينة', ['title_ar' => 'سورة البينة كاملة', 'ayah_from' => 1, 'ayah_to' => 8, 'ayah_confidence' => 'high']],
        305 => ['ما تيسر من سورتي الفاتحة والبقرة', ['title_ar' => 'سورة الفاتحة كاملة وما تيسر من سورة البقرة']],
        307 => ['ما تيسر من سور الإخلاص والفلق والناس', ['title_ar' => 'سور الإخلاص والفلق والناس كاملة']],
        309 => ['ما تيسر من سورة الشرح', ['title_ar' => 'سورة الشرح كاملة', 'ayah_from' => 1, 'ayah_to' => 8, 'ayah_confidence' => 'high']],
        310 => ['ما تيسر من سورة التين', ['title_ar' => 'سورة التين كاملة', 'ayah_from' => 1, 'ayah_to' => 8, 'ayah_confidence' => 'high']],
        311 => ['ما تيسر من سورة الضحى', ['title_ar' => 'سورة الضحى كاملة', 'ayah_from' => 1, 'ayah_to' => 11, 'ayah_confidence' => 'high']],
        320 => ['ما تيسر من سورتي يوسف والأنفال', ['title_ar' => 'ما تيسر من سورة الأنفال', 'qari_id' => 19, 'surah_number' => 8, 'surahs' => null, 'ayah_from' => 41, 'ayah_to' => 68, 'ayah_confidence' => 'high']],
        327 => ['ما تيسر من سورة الكهف', ['title_ar' => 'ما تيسر من سورتي الإسراء والكهف', 'surah_number' => 17, 'surahs' => '[17,18]']],
        337 => ['ما تيسر من سورتي الفاتحة والبقرة', ['title_ar' => 'سورة الفاتحة كاملة وما تيسر من سورة البقرة']],
        338 => ['ما تيسر من سورة الإنسان من الآية 1 إلى الآية 31', ['title_ar' => 'سورة الإنسان كاملة', 'ayah_from' => 1, 'ayah_to' => 31, 'ayah_confidence' => 'high']],
        339 => ['ما تيسر من سورة البروج من الآية 1 إلى الآية 22', ['title_ar' => 'سورة البروج كاملة', 'ayah_from' => 1, 'ayah_to' => 22, 'ayah_confidence' => 'high']],
        340 => ['ما تيسر من سورة البينة', ['title_ar' => 'سورة البينة كاملة', 'ayah_from' => 1, 'ayah_to' => 8, 'ayah_confidence' => 'high']],
        341 => ['ما تيسر من سورة البينة (الجزء الثاني)', ['title_ar' => 'سورة البينة كاملة', 'ayah_from' => 1, 'ayah_to' => 8, 'ayah_confidence' => 'high']],
        342 => ['ما تيسر من سورة التكاثر', ['title_ar' => 'سورة التكاثر كاملة', 'ayah_from' => 1, 'ayah_to' => 8, 'ayah_confidence' => 'high']],
        343 => ['ما تيسر من سورة التين', ['title_ar' => 'سورة التين كاملة', 'ayah_from' => 1, 'ayah_to' => 8, 'ayah_confidence' => 'high']],
        344 => ['ما تيسر من سورة الجن', ['title_ar' => 'سورة الجن كاملة', 'ayah_from' => 1, 'ayah_to' => 28, 'ayah_confidence' => 'high']],
        345 => ['ما تيسر من سورة الرحمن', ['title_ar' => 'سورة الرحمن كاملة', 'ayah_from' => 1, 'ayah_to' => 78, 'ayah_confidence' => 'high']],
        346 => ['ما تيسر من سورة الزلزلة', ['title_ar' => 'سورة الزلزلة كاملة', 'ayah_from' => 1, 'ayah_to' => 8, 'ayah_confidence' => 'high']],
        347 => ['ما تيسر من سورة الضحى', ['title_ar' => 'سورتا الضحى والشرح كاملتان', 'surahs' => '[93,94]']],
        348 => ['ما تيسر من سورة العاديات', ['title_ar' => 'سورة العاديات كاملة', 'ayah_from' => 1, 'ayah_to' => 11, 'ayah_confidence' => 'high']],
        349 => ['ما تيسر من سورة العصر', ['title_ar' => 'سورة العصر كاملة', 'ayah_from' => 1, 'ayah_to' => 3, 'ayah_confidence' => 'high']],
        350 => ['ما تيسر من سورة الفاتحة', ['title_ar' => 'سورة الفاتحة كاملة', 'ayah_from' => 1, 'ayah_to' => 7, 'ayah_confidence' => 'high']],
        351 => ['ما تيسر من سورة الفيل', ['title_ar' => 'سورة الفيل كاملة', 'ayah_from' => 1, 'ayah_to' => 5, 'ayah_confidence' => 'high']],
        352 => ['ما تيسر من سورة القارعة', ['title_ar' => 'سورة القارعة كاملة', 'ayah_from' => 1, 'ayah_to' => 11, 'ayah_confidence' => 'high']],
        353 => ['ما تيسر من سورة القدر', ['title_ar' => 'سورة القدر كاملة', 'ayah_from' => 1, 'ayah_to' => 5, 'ayah_confidence' => 'high']],
        354 => ['ما تيسر من سورة القيامة', ['title_ar' => 'سورة القيامة كاملة', 'ayah_from' => 1, 'ayah_to' => 40, 'ayah_confidence' => 'high']],
        355 => ['ما تيسر من سورة المزمل', ['title_ar' => 'سورة المزمل كاملة', 'ayah_from' => 1, 'ayah_to' => 20, 'ayah_confidence' => 'high']],
        356 => ['ما تيسر من سورة المزمل (الجزء الثاني)', ['title_ar' => 'سورة المزمل كاملة', 'ayah_from' => 1, 'ayah_to' => 20, 'ayah_confidence' => 'high']],
        357 => ['ما تيسر من سورة المطففين', ['title_ar' => 'سورة المطففين كاملة', 'ayah_from' => 1, 'ayah_to' => 36, 'ayah_confidence' => 'high']],
        358 => ['ما تيسر من سورة الهمزة', ['title_ar' => 'سورة الهمزة كاملة', 'ayah_from' => 1, 'ayah_to' => 9, 'ayah_confidence' => 'high']],
        359 => ['ما تيسر من سورة قريش', ['title_ar' => 'سورة قريش كاملة', 'ayah_from' => 1, 'ayah_to' => 4, 'ayah_confidence' => 'high']],
    ];

    /**
     * Written straight to the tables so no media file is renamed. A title
     * edited by hand since then is left alone.
     */
    public function up(): void
    {
        foreach (self::CORRECTIONS as $id => [$oldTitle, $columns]) {
            if (isset($columns['qari_id']) && DB::table('qaris')->where('id', $columns['qari_id'])->doesntExist()) {
                unset($columns['qari_id']);
            }

            $updated = DB::table('tilawat')->where('id', $id)->where('title_ar', $oldTitle)->update($columns);

            if ($updated === 0) {
                continue;
            }

            DB::table('content_items')
                ->where('tilawa_id', $id)
                ->where('title', $oldTitle)
                ->update(['title' => $columns['title_ar']]);

            if (isset($columns['qari_id'])) {
                DB::table('content_items')->where('tilawa_id', $id)->update(['qari_id' => $columns['qari_id']]);
            }
        }
    }

    public function down(): void {}
};
