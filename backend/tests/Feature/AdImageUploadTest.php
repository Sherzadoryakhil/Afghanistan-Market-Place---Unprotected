<?php

namespace Tests\Feature;

use App\Models\AdImage;
use App\Models\Advertisement;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase 8, Task 5: secure image upload (REQ-8, REQ-30).
 * Files go to a FAKE disk, so your real storage folder stays untouched.
 */
class AdImageUploadTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
            'Accept' => 'application/json',
        ]);
    }

    private function upload(User $user, Advertisement $ad, array $files)
    {
        return $this->actingAs($user)->post('/api/advertisements/'.$ad->id.'/images', ['images' => $files]);
    }

    public function test_the_owner_can_upload_images(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        $response = $this->upload($owner, $ad, [
            UploadedFile::fake()->image('phone.jpg', 600, 400),
            UploadedFile::fake()->image('box.png', 300, 300),
        ])->assertStatus(201);

        $response->assertJsonCount(2, 'data.images');
        $this->assertSame(2, $ad->images()->count());

        foreach ($ad->images as $image) {
            Storage::disk('public')->assertExists($image->file_path);
        }

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $owner->id,
            'action' => 'image_uploaded',
            'subject_id' => $ad->id,
        ]);
    }

    public function test_the_stored_name_is_made_by_the_server_not_the_client(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        $this->upload($owner, $ad, [UploadedFile::fake()->image('../../evil name.jpg', 100, 100)])
            ->assertStatus(201);

        $path = $ad->images()->first()->file_path;

        $this->assertMatchesRegularExpression('#^ad-images/'.$ad->id.'/[0-9a-f-]{36}\.jpg$#', $path);
        $this->assertStringNotContainsString('evil', $path);
    }

    public function test_a_php_script_renamed_to_jpg_is_rejected(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        $fake = UploadedFile::fake()->createWithContent('shell.jpg', '<?php echo "pwned"; ?>');

        $this->upload($owner, $ad, [$fake])->assertStatus(422)->assertJsonValidationErrors(['images.0']);
        $this->assertSame(0, $ad->images()->count());
    }

    public function test_a_php_file_is_rejected(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        $this->upload($owner, $ad, [UploadedFile::fake()->create('shell.php', 5, 'application/x-php')])
            ->assertStatus(422);
    }

    public function test_svg_is_rejected(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';

        $this->upload($owner, $ad, [UploadedFile::fake()->createWithContent('logo.svg', $svg)])
            ->assertStatus(422);
    }

    public function test_a_file_over_2_mb_is_rejected(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        $this->upload($owner, $ad, [UploadedFile::fake()->image('big.jpg', 100, 100)->size(3000)])
            ->assertStatus(422);
    }

    public function test_an_image_with_huge_dimensions_is_rejected(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        $this->upload($owner, $ad, [UploadedFile::fake()->image('wide.png', 4500, 10)])
            ->assertStatus(422);
    }

    public function test_code_hidden_after_a_real_image_is_removed(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        // A genuine JPEG with PHP code glued to its end (a "polyglot").
        $tmp = tempnam(sys_get_temp_dir(), 'img');
        $im = imagecreatetruecolor(50, 50);
        imagejpeg($im, $tmp);
        imagedestroy($im);
        $evil = file_get_contents($tmp).'<?php system($_GET["c"]); ?>';
        unlink($tmp);

        $this->upload($owner, $ad, [UploadedFile::fake()->createWithContent('photo.jpg', $evil)])
            ->assertStatus(201);

        $stored = Storage::disk('public')->get($ad->images()->first()->file_path);

        $this->assertStringNotContainsString('<?php', $stored);
        $this->assertStringNotContainsString('system(', $stored);
        // ... and what is stored is still a real JPEG.
        $this->assertSame('image/jpeg', (new \finfo(FILEINFO_MIME_TYPE))->buffer($stored));
    }

    public function test_no_files_gives_422(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)->postJson('/api/advertisements/'.$ad->id.'/images', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['images']);
    }

    public function test_more_than_five_images_per_ad_is_rejected(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        $four = array_map(fn ($i) => UploadedFile::fake()->image("a$i.jpg", 50, 50), range(1, 4));
        $this->upload($owner, $ad, $four)->assertStatus(201);

        // 4 stored + 2 new = 6 > 5
        $two = array_map(fn ($i) => UploadedFile::fake()->image("b$i.jpg", 50, 50), range(1, 2));
        $this->upload($owner, $ad, $two)->assertStatus(422)->assertJsonValidationErrors(['images']);

        $this->assertSame(4, $ad->images()->count());
    }

    public function test_another_user_cannot_upload_to_my_ad(): void
    {
        $ad = Advertisement::factory()->create();

        $this->upload(User::factory()->create(), $ad, [UploadedFile::fake()->image('x.jpg')])
            ->assertStatus(403);

        $this->assertSame(0, $ad->images()->count());
    }

    public function test_a_guest_cannot_upload(): void
    {
        $ad = Advertisement::factory()->create();

        $this->post('/api/advertisements/'.$ad->id.'/images', ['images' => [UploadedFile::fake()->image('x.jpg')]])
            ->assertStatus(401);
    }

    public function test_the_owner_can_delete_an_image_and_the_file_goes_too(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);
        $this->upload($owner, $ad, [UploadedFile::fake()->image('x.jpg')])->assertStatus(201);
        $image = $ad->images()->first();

        $this->actingAs($owner)->deleteJson("/api/advertisements/{$ad->id}/images/{$image->id}")
            ->assertStatus(204);

        $this->assertDatabaseMissing('ad_images', ['id' => $image->id]);
        Storage::disk('public')->assertMissing($image->file_path);
    }

    public function test_another_user_cannot_delete_my_image(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);
        $this->upload($owner, $ad, [UploadedFile::fake()->image('x.jpg')])->assertStatus(201);
        $image = $ad->images()->first();

        $this->actingAs(User::factory()->create())
            ->deleteJson("/api/advertisements/{$ad->id}/images/{$image->id}")
            ->assertStatus(403);

        $this->assertDatabaseHas('ad_images', ['id' => $image->id]);
    }

    public function test_an_image_of_another_ad_cannot_be_deleted_through_my_ad(): void
    {
        $owner = User::factory()->create();
        $mine = Advertisement::factory()->create(['user_id' => $owner->id]);
        $theirs = Advertisement::factory()->create();
        $theirImage = $theirs->images()->create(['file_path' => 'ad-images/x/theirs.jpg', 'sort_order' => 1]);

        // The ad in the URL is mine (passes ownership), the image is not mine.
        $this->actingAs($owner)->deleteJson("/api/advertisements/{$mine->id}/images/{$theirImage->id}")
            ->assertStatus(404);

        $this->assertDatabaseHas('ad_images', ['id' => $theirImage->id]);
    }
}
