<?php

namespace Database\Seeders;

use App\Models\AssetCategory;
use Illuminate\Database\Seeder;

class AssetCategorySeeder extends Seeder
{
    /** Categories a media agency owns, with a typical useful life for straight-line depreciation. */
    public function run(): void
    {
        $rows = [
            ['كاميرات', 48], ['عدسات', 60], ['إضاءة', 48], ['صوت وميكروفونات', 48], ['حوامل ومثبتات', 60],
            ['حواسيب', 36], ['شاشات', 48], ['هواتف وأجهزة لوحية', 24], ['تخزين وأقراص', 36], ['أثاث مكتبي', 84], ['أخرى', null],
        ];
        foreach ($rows as $i => [$name, $life]) {
            AssetCategory::firstOrCreate(['name' => $name], ['useful_life_months' => $life, 'sort' => $i]);
        }
    }
}
