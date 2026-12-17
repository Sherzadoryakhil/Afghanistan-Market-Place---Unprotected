<?php

namespace Database\Seeders;

use App\Models\Advertisement;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use App\Services\ImageSanitizer;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Fills the marketplace with 50 sample advertisements (32 products and 18
 * services), each with one picture, from database/seeders/demo-data/.
 *
 * Run on purpose:   php artisan db:seed --class=MarketDemoSeeder
 * Works only when APP_ENV=local. Needs the categories and provinces first
 * (php artisan db:seed) and the link  php artisan storage:link.
 *
 * Safe to run twice: if the five demo sellers already have ads, it does nothing.
 * The pictures go through the SAME ImageSanitizer as real uploads, so a photo
 * you put in demo-data/images/ is checked and re-saved like any upload.
 */
class MarketDemoSeeder extends Seeder
{
    /** Five demo sellers. Nobody can log in as them: the password is random. */
    private const SELLERS = [
        ['Ahmad Rahimi', 'demo.seller1@example.test'],
        ['Maryam Karimi', 'demo.seller2@example.test'],
        ['Hamid Safi', 'demo.seller3@example.test'],
        ['Zarmina Noori', 'demo.seller4@example.test'],
        ['Farid Ahmadi', 'demo.seller5@example.test'],
    ];

    public function run(): void
    {
        if (! app()->isLocal()) {
            $this->command?->error('Demo data can only be created when APP_ENV=local.');

            return;
        }

        $categories = Category::all()->keyBy(fn (Category $c) => $c->type.'|'.$c->name);
        $locations = Location::pluck('id', 'province');

        if ($categories->isEmpty() || $locations->isEmpty()) {
            $this->command?->error('Categories or provinces are missing. Run  php artisan db:seed  first.');

            return;
        }

        $sellers = collect(self::SELLERS)->map(fn (array $s) => User::firstOrCreate(
            ['email' => $s[1]],
            ['name' => $s[0], 'password' => Str::random(32).'aA1']
        ))->values();

        if (Advertisement::whereIn('user_id', $sellers->pluck('id'))->exists()) {
            $this->command?->info('The demo ads already exist. Nothing to do.');

            return;
        }

        $catalog = require database_path('seeders/demo-data/catalog.php');
        $sanitizer = app(ImageSanitizer::class);
        $products = $services = $pictures = $skipped = 0;

        foreach ($catalog as $i => [$type, $categoryName, $title, $description, $price, $province, $imageFile]) {
            $category = $categories->get($type.'|'.$categoryName);
            $locationId = $locations->get($province);

            if (! $category || ! $locationId) {
                $this->command?->warn("Skipped \"{$title}\": unknown category or province.");
                $skipped++;

                continue;
            }

            $ad = $sellers[$i % $sellers->count()]->advertisements()->create([
                'category_id' => $category->id,
                'location_id' => $locationId,
                'type' => $type,
                'title' => $title,
                'description' => $description,
                'price' => $price,
            ]);

            // status and dates are not mass-assignable on purpose, so set them directly.
            $when = now()->subDays(random_int(0, 29))->subMinutes(random_int(0, 1400));
            $ad->forceFill(['status' => 'active', 'created_at' => $when, 'updated_at' => $when])->save();

            $type === 'service' ? $services++ : $products++;

            $file = database_path('seeders/demo-data/images/'.$imageFile);

            if (! is_file($file)) {
                $this->command?->warn("No picture file for \"{$title}\".");

                continue;
            }

            try {
                $clean = $sanitizer->clean(new UploadedFile($file, $imageFile, null, null, true));
            } catch (ValidationException) {
                $this->command?->warn("Picture rejected for \"{$title}\": {$imageFile}");

                continue;
            }

            $stored = 'ad-images/'.$ad->id.'/'.Str::uuid().'.'.$clean['extension'];
            Storage::disk('public')->put($stored, $clean['bytes']);
            $ad->images()->create(['file_path' => $stored, 'sort_order' => 1]);
            $pictures++;
        }

        $this->command?->info("Created {$products} products and {$services} services with {$pictures} pictures"
            .($skipped ? " ({$skipped} skipped)." : '.'));
        $this->command?->info('Sellers: demo.seller1 to demo.seller5 @example.test (no one can log in as them).');
    }
}
