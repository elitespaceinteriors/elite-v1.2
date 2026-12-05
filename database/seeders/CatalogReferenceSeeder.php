<?php

namespace Database\Seeders;

use App\Models\BillingUnit;
use App\Models\MboqCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CatalogReferenceSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            'Civil Works', 'Electrical', 'Flooring & Stone', 'Furniture & Joinery',
            'Metal & Facade', 'Other / Review', 'Painting', 'Partitions & Ceilings', 'Plumbing & Sanitary',
        ];
        foreach ($categories as $position => $name) {
            $slug = Str::slug($name);
            MboqCategory::query()->firstOrCreate(['name' => $name], [
                'code' => Str::upper($slug), 'slug' => $slug, 'is_active' => true, 'sort_order' => $position + 1,
            ]);
        }
        $units = [
            ['SFT', 'Square foot'], ['SQM', 'Square metre'], ['RFT', 'Running foot'], ['RMT', 'Running metre'],
            ['CFT', 'Cubic foot'], ['CUM', 'Cubic metre'], ['KG', 'Kilogram'], ['No.', 'Number'],
            ['Point', 'Point'], ['Set', 'Set'], ['Lumsum', 'Lump sum'],
        ];
        foreach ($units as [$code, $label]) {
            BillingUnit::query()->firstOrCreate(['code' => $code], ['label' => $label, 'is_active' => true]);
        }
    }
}
