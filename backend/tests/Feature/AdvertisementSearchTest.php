<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\Category;
use App\Models\Location;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Phase 10: search, filter and sort (REQ-12, REQ-13, REQ-14, SEC-A).
 *
 * Every ad made here has the word "qzmarkx" in its title, and every search
 * includes it, so the demo ads in your database cannot disturb the results.
 */
class AdvertisementSearchTest extends TestCase
{
    use DatabaseTransactions;

    private const MARK = 'qzmarkx';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders(['Accept' => 'application/json']);
    }

    private function ad(string $title, array $attributes = []): Advertisement
    {
        return Advertisement::factory()->create(array_merge(['title' => self::MARK.' '.$title], $attributes));
    }

    /** Searches for the marker plus extra parameters and returns the titles found. */
    private function titles(array $params = []): array
    {
        $params = array_merge(['q' => self::MARK], $params);

        return collect($this->getJson('/api/advertisements?'.http_build_query($params))
            ->assertStatus(200)
            ->json('data'))
            ->pluck('title')
            ->map(fn ($t) => trim(str_replace(self::MARK, '', $t)))
            ->all();
    }

    // ---- search (REQ-12) ----

    public function test_search_finds_words_in_the_title(): void
    {
        $this->ad('red bicycle');
        $this->ad('blue car');

        $this->assertSame(['red bicycle'], $this->titles(['q' => self::MARK.' bicycle']));
    }

    public function test_search_finds_words_in_the_description(): void
    {
        $this->ad('plain title', ['description' => 'Contains the secret word zebra inside.']);
        $this->ad('other title', ['description' => 'Nothing special here at all.']);

        $this->assertSame(['plain title'], $this->titles(['q' => self::MARK.' zebra']));
    }

    public function test_search_ignores_upper_and_lower_case(): void
    {
        $this->ad('Laptop Dell');

        $this->assertSame(['Laptop Dell'], $this->titles(['q' => strtoupper(self::MARK).' laptop']));
    }

    public function test_every_word_must_match(): void
    {
        $this->ad('red bicycle');
        $this->ad('red car');

        $this->assertSame(['red bicycle'], $this->titles(['q' => self::MARK.' red bicycle']));
    }

    public function test_percent_and_underscore_are_not_wildcards(): void
    {
        $this->ad('discount 50% today');
        $this->ad('discount 500 today');
        $this->ad('under_score item');
        $this->ad('underXscore item');

        $this->assertSame(['discount 50% today'], $this->titles(['q' => self::MARK.' 50%']));
        $this->assertSame(['under_score item'], $this->titles(['q' => self::MARK.' under_score']));
    }

    public function test_sql_injection_text_is_just_text(): void
    {
        $this->ad('normal item');

        foreach (["' OR 1=1 --", "x'; DROP TABLE advertisements; --", '" OR ""="', '\\'] as $evil) {
            $this->getJson('/api/advertisements?'.http_build_query(['q' => $evil]))
                ->assertStatus(200)
                ->assertJsonCount(0, 'data');
        }

        // The table still exists and the ad is still there.
        $this->assertSame(['normal item'], $this->titles());
    }

    public function test_a_too_long_search_text_is_refused(): void
    {
        $this->getJson('/api/advertisements?'.http_build_query(['q' => str_repeat('a', 101)]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['q']);
    }

    public function test_an_empty_search_returns_the_normal_list(): void
    {
        $this->ad('one');

        $this->getJson('/api/advertisements?q=')->assertStatus(200);
        $this->getJson('/api/advertisements')->assertStatus(200);
    }

    // ---- filters (REQ-13, REQ-14) ----

    public function test_filter_by_type(): void
    {
        $this->ad('a product');
        Advertisement::factory()->service()->create(['title' => self::MARK.' a service']);

        $this->assertSame(['a service'], $this->titles(['type' => 'service']));
        $this->assertSame(['a product'], $this->titles(['type' => 'product']));
        $this->assertCount(2, $this->titles());
    }

    public function test_an_unknown_type_is_refused(): void
    {
        $this->getJson('/api/advertisements?type=house')->assertStatus(422)->assertJsonValidationErrors(['type']);
    }

    public function test_filter_by_category(): void
    {
        [$first, $second] = Category::query()->where('type', 'product')->orderBy('id')->limit(2)->pluck('id')->all();

        $this->ad('in first', ['category_id' => $first]);
        $this->ad('in second', ['category_id' => $second]);

        $this->assertSame(['in first'], $this->titles(['category_id' => $first]));
        $this->assertSame(['in second'], $this->titles(['category_id' => $second]));
    }

    public function test_filter_by_location(): void
    {
        [$first, $second] = Location::query()->orderBy('id')->limit(2)->pluck('id')->all();

        $this->ad('in first', ['location_id' => $first]);
        $this->ad('in second', ['location_id' => $second]);

        $this->assertSame(['in second'], $this->titles(['location_id' => $second]));
    }

    public function test_filters_combine_with_search(): void
    {
        [$first, $second] = Location::query()->orderBy('id')->limit(2)->pluck('id')->all();

        $this->ad('red bicycle', ['location_id' => $first]);
        $this->ad('red bicycle', ['location_id' => $second]);
        $this->ad('blue car', ['location_id' => $first]);

        $this->assertSame(['red bicycle'], $this->titles(['q' => self::MARK.' red', 'location_id' => $first]));
    }

    public function test_filter_by_price_range(): void
    {
        $this->ad('cheap', ['price' => 100]);
        $this->ad('middle', ['price' => 500]);
        $this->ad('expensive', ['price' => 900]);

        $this->assertSame(['middle'], $this->titles(['min_price' => 200, 'max_price' => 600]));
        $this->assertEqualsCanonicalizing(['middle', 'expensive'], $this->titles(['min_price' => 500]));
        $this->assertEqualsCanonicalizing(['cheap', 'middle'], $this->titles(['max_price' => 500]));
    }

    public function test_a_price_filter_leaves_out_services_without_a_price(): void
    {
        $this->ad('priced', ['price' => 300]);
        Advertisement::factory()->service()->create(['title' => self::MARK.' no price', 'price' => null]);

        $this->assertSame(['priced'], $this->titles(['min_price' => 0]));
        $this->assertCount(2, $this->titles());
    }

    public function test_bad_price_values_are_refused(): void
    {
        foreach ([
            ['min_price' => 'abc'],
            ['min_price' => -1],
            ['min_price' => 500, 'max_price' => 100],
        ] as $params) {
            $this->getJson('/api/advertisements?'.http_build_query($params))->assertStatus(422);
        }
    }

    public function test_text_in_a_number_filter_is_refused(): void
    {
        $this->getJson('/api/advertisements?category_id=1%20OR%201=1')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['category_id']);
    }

    // ---- hidden ads stay hidden ----

    public function test_removed_and_deleted_ads_never_appear_in_search(): void
    {
        $this->ad('visible');
        $this->ad('sold one', ['status' => 'sold']);
        $this->ad('removed one', ['status' => 'removed']);
        $this->ad('deleted one')->delete();

        $this->assertEqualsCanonicalizing(['visible', 'sold one'], $this->titles());
    }

    // ---- sorting ----

    public function test_sort_by_price_puts_ads_without_a_price_last(): void
    {
        $this->ad('b', ['price' => 100]);
        $this->ad('a', ['price' => 300]);
        Advertisement::factory()->service()->create(['title' => self::MARK.' c', 'price' => null]);

        $this->assertSame(['b', 'a', 'c'], $this->titles(['sort' => 'price_asc']));
        $this->assertSame(['a', 'b', 'c'], $this->titles(['sort' => 'price_desc']));
    }

    public function test_sort_by_date(): void
    {
        $this->ad('old', ['created_at' => now()->subDays(5)]);
        $this->ad('new', ['created_at' => now()->subDay()]);

        $this->assertSame(['new', 'old'], $this->titles());
        $this->assertSame(['new', 'old'], $this->titles(['sort' => 'newest']));
        $this->assertSame(['old', 'new'], $this->titles(['sort' => 'oldest']));
    }

    public function test_an_unknown_sort_is_refused(): void
    {
        $this->getJson('/api/advertisements?sort=price;drop')->assertStatus(422)->assertJsonValidationErrors(['sort']);
    }

    // ---- pagination ----

    public function test_next_page_links_keep_the_search(): void
    {
        for ($i = 1; $i <= 13; $i++) {
            $this->ad("item $i");
        }

        $first = $this->getJson('/api/advertisements?'.http_build_query(['q' => self::MARK]))
            ->assertStatus(200)
            ->assertJsonCount(12, 'data');

        $next = $first->json('links.next');
        $this->assertStringContainsString('q='.self::MARK, $next);

        $this->getJson($next)->assertStatus(200)->assertJsonCount(1, 'data');
    }
}
