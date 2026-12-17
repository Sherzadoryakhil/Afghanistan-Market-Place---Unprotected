<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            'product' => [
                'Electronics',
                'Vehicles',
                'Real estate',
                'Home and furniture',
                'Clothing',
                'Agriculture',
                'Books and education',
                'Other products',
            ],
            'service' => [
                'Construction and repair',
                'Education and tutoring',
                'Transport and delivery',
                'IT and design',
                'Health and beauty',
                'Cleaning',
                'Other services',
            ],
        ];

        foreach ($categories as $type => $names) {
            foreach ($names as $name) {
                // updateOrCreate prevents duplicates if the seeder runs twice.
                Category::updateOrCreate(
                    ['slug' => Str::slug($name)],
                    ['name' => $name, 'type' => $type]
                );
            }
        }
    }
}
