<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\MarketDemoSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Guards the 50-ad demo data: the catalogue must follow the same rules a real
 * advertisement follows, and the seeder must be able to load it.
 */
class MarketDemoDataTest extends TestCase
{
    use DatabaseTransactions;

    private function catalog(): array
    {
        return require database_path('seeders/demo-data/catalog.php');
    }

    public function test_catalogue_has_50_entries_32_products_and_18_services(): void
    {
        $catalog = $this->catalog();

        $this->assertCount(50, $catalog);
        $this->assertSame(32, count(array_filter($catalog, fn ($e) => $e[0] === 'product')));
        $this->assertSame(18, count(array_filter($catalog, fn ($e) => $e[0] === 'service')));
    }

    public function test_every_entry_follows_the_advertisement_rules(): void
    {
        foreach ($this->catalog() as [$type, $category, $title, $description, $price, $province, $image]) {
            $this->assertContains($type, ['product', 'service']);
            $this->assertGreaterThanOrEqual(3, mb_strlen($title), $title);
            $this->assertLessThanOrEqual(150, mb_strlen($title), $title);
            $this->assertGreaterThanOrEqual(10, mb_strlen($description), $title);
            $this->assertLessThanOrEqual(5000, mb_strlen($description), $title);

            if ($type === 'product') {
                $this->assertNotNull($price, "A product needs a price: {$title}");
            }
            if ($price !== null) {
                $this->assertGreaterThan(0, $price, $title);
                $this->assertLessThanOrEqual(9999999999.99, $price, $title);
            }

            $file = database_path('seeders/demo-data/images/'.$image);
            $this->assertFileExists($file, $title);
            $info = getimagesize($file);
            $this->assertNotFalse($info, "Not a real image: {$image}");
            $this->assertLessThanOrEqual(4000, $info[0]);
            $this->assertLessThanOrEqual(4000, $info[1]);
            $this->assertLessThanOrEqual(2 * 1024 * 1024, filesize($file), "Over 2 MB: {$image}");
        }
    }

    public function test_every_category_and_province_exists_in_the_database(): void
    {
        $categories = Category::all()->map(fn ($c) => $c->type.'|'.$c->name)->all();
        $provinces = Location::pluck('province')->all();

        foreach ($this->catalog() as [$type, $category, $title, , , $province]) {
            $this->assertContains($type.'|'.$category, $categories, "Unknown category for: {$title}");
            $this->assertContains($province, $provinces, "Unknown province for: {$title}");
        }
    }

    public function test_the_seeder_gives_the_five_demo_sellers_50_ads_with_50_pictures(): void
    {
        Storage::fake('public');
        $this->app->detectEnvironment(fn () => 'local');

        $this->seed(MarketDemoSeeder::class);

        $emails = ['demo.seller1', 'demo.seller2', 'demo.seller3', 'demo.seller4', 'demo.seller5'];
        $ids = User::whereIn('email', array_map(fn ($e) => $e.'@example.test', $emails))->pluck('id');
        $ads = Advertisement::whereIn('user_id', $ids)->get();

        $this->assertCount(5, $ids);
        $this->assertCount(50, $ads);
        $this->assertSame(50, $ads->filter(fn ($ad) => $ad->images()->count() === 1)->count());
        $this->assertSame(50, $ads->where('status', 'active')->count());
    }
}
