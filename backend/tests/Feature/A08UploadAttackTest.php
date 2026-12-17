<?php

namespace Tests\Feature\Security;

use App\Models\Advertisement;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase 17, Task 4a: attacks through the picture upload (REQ-8, REQ-30).
 * The basic cases (php renamed to jpg, svg, 2 MB, 4500 px, trailing code,
 * owner checks) are already in AdImageUploadTest. These are DIFFERENT attacks.
 * Files go to a FAKE disk, so your real storage folder stays untouched.
 * A test passes when the attack FAILS.
 */
class A08UploadAttackTest extends TestCase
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
        return $this->actingAs($user)->post('/api/advertisements/'.$ad->id.'/images', ['images' => $files], ['Accept' => 'application/json']);
    }

    private function scene(): array
    {
        $owner = User::factory()->create();

        return [$owner, Advertisement::factory()->create(['user_id' => $owner->id])];
    }

    /** Real image bytes made by GD. */
    private function image(string $type = 'jpeg', int $w = 60, int $h = 60): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 200, 40, 40));
        ob_start();
        match ($type) {
            'png' => imagepng($im),
            'gif' => imagegif($im),
            default => imagejpeg($im),
        };
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    // ---------------------------------------------------------------
    // Attack 1: code hidden INSIDE the file (not only glued to the end)
    // ---------------------------------------------------------------

    public function test_attack_php_hidden_in_a_jpeg_comment_segment_is_destroyed(): void
    {
        [$owner, $ad] = $this->scene();

        $jpeg = $this->image('jpeg');
        $payload = '<?php system($_GET["c"]); ?>';
        // JPEG layout: FFD8 (start) + our own FFFE comment segment + the rest of the real picture.
        $evil = substr($jpeg, 0, 2)."\xFF\xFE".pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);

        $this->upload($owner, $ad, [UploadedFile::fake()->createWithContent('holiday.jpg', $evil)])->assertStatus(201);

        $stored = Storage::disk('public')->get($ad->images()->first()->file_path);

        $this->assertStringNotContainsString('<?php', $stored);
        $this->assertStringNotContainsString('system(', $stored);
    }

    // ---------------------------------------------------------------
    // Attack 2: lying about the type (name says one thing, content another)
    // ---------------------------------------------------------------

    public function test_attack_the_server_decides_the_type_from_the_content_not_the_name(): void
    {
        [$owner, $ad] = $this->scene();

        // A real PNG that the attacker names ".jpg".
        $this->upload($owner, $ad, [UploadedFile::fake()->createWithContent('photo.jpg', $this->image('png'))])->assertStatus(201);

        $path = $ad->images()->first()->file_path;

        $this->assertStringEndsWith('.png', $path, 'The stored extension must come from the real content.');
        $this->assertSame('image/png', (new \finfo(FILEINFO_MIME_TYPE))->buffer(Storage::disk('public')->get($path)));
    }

    public function test_attack_an_animated_type_that_we_do_not_allow_is_refused(): void
    {
        [$owner, $ad] = $this->scene();

        $this->upload($owner, $ad, [UploadedFile::fake()->createWithContent('funny.jpg', $this->image('gif'))])->assertStatus(422);

        $this->assertSame(0, $ad->images()->count());
    }

    public function test_attack_double_extensions_never_reach_the_stored_name(): void
    {
        [$owner, $ad] = $this->scene();

        foreach (['shell.php.jpg', 'shell.jpg.php', 'shell.phtml', '../../shell.jpg'] as $name) {
            $response = $this->upload($owner, $ad, [UploadedFile::fake()->createWithContent($name, $this->image('jpeg'))]);

            $this->assertContains($response->getStatusCode(), [201, 422], "Unexpected status for $name");
        }

        foreach ($ad->images()->get() as $image) {
            $this->assertMatchesRegularExpression('#^ad-images/\d+/[0-9a-f-]{36}\.(jpg|png|webp)$#', $image->file_path);
        }
    }

    // ---------------------------------------------------------------
    // Attack 3: broken and hostile files must never cause a 500 error
    // ---------------------------------------------------------------

    public function test_attack_a_truncated_jpeg_gives_a_clean_answer(): void
    {
        [$owner, $ad] = $this->scene();

        $broken = substr($this->image('jpeg', 400, 400), 0, 300);

        $status = $this->upload($owner, $ad, [UploadedFile::fake()->createWithContent('cut.jpg', $broken)])->getStatusCode();

        $this->assertContains($status, [201, 422]);
    }

    public function test_attack_an_empty_and_a_text_file_with_an_image_name_are_refused(): void
    {
        [$owner, $ad] = $this->scene();

        $this->upload($owner, $ad, [UploadedFile::fake()->createWithContent('empty.png', '')])->assertStatus(422);
        $this->upload($owner, $ad, [UploadedFile::fake()->createWithContent('text.png', 'just some text')])->assertStatus(422);
        $this->assertSame(0, $ad->images()->count());
    }

    public function test_attack_a_giant_but_tiny_file_a_decompression_bomb_gives_a_clean_answer(): void
    {
        [$owner, $ad] = $this->scene();

        // 4000 x 4000 pixels of one colour: only a few KB on disk, 64 MB once decoded in memory.
        $bomb = $this->image('png', 4000, 4000);
        $this->assertLessThan(2 * 1024 * 1024, strlen($bomb), 'The bomb must be small on disk.');

        $status = $this->upload($owner, $ad, [UploadedFile::fake()->createWithContent('bomb.png', $bomb)])->getStatusCode();

        // 201 (we handled it) or 422 (we refused it) are both fine. A 500 means memory ran out.
        $this->assertContains($status, [201, 422], 'The server must not crash on a decompression bomb.');
    }

    /** @return array<string, array{0: mixed}> */
    public static function badShapes(): array
    {
        return [
            'images is a string' => ['not-a-file'],
            'images contains text' => [['just text']],
            'images contains nested arrays' => [[['a', 'b']]],
            'images is a number' => [12345],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badShapes')]
    public function test_attack_wrong_shapes_of_the_images_field_give_422(mixed $value): void
    {
        [$owner, $ad] = $this->scene();

        $this->actingAs($owner)->postJson('/api/advertisements/'.$ad->id.'/images', ['images' => $value])->assertStatus(422);
    }

    // ---------------------------------------------------------------
    // Attack 4: all-or-nothing and limits
    // ---------------------------------------------------------------

    public function test_attack_one_bad_file_among_good_ones_stores_nothing(): void
    {
        [$owner, $ad] = $this->scene();

        $this->upload($owner, $ad, [
            UploadedFile::fake()->createWithContent('good.jpg', $this->image('jpeg')),
            UploadedFile::fake()->createWithContent('evil.jpg', '<?php echo 1; ?>'),
        ])->assertStatus(422);

        $this->assertSame(0, $ad->images()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_attack_the_five_picture_limit_cannot_be_beaten_with_several_requests(): void
    {
        [$owner, $ad] = $this->scene();
        $three = fn () => array_map(fn ($i) => UploadedFile::fake()->createWithContent("p$i.jpg", $this->image('jpeg')), [1, 2, 3]);

        $this->upload($owner, $ad, $three())->assertStatus(201);
        $this->upload($owner, $ad, $three())->assertStatus(422);

        $this->assertSame(3, $ad->images()->count());
    }

    public function test_attack_a_suspended_user_cannot_upload(): void
    {
        $suspended = User::factory()->suspended()->create();
        $ad = Advertisement::factory()->create(['user_id' => $suspended->id]);

        $this->upload($suspended, $ad, [UploadedFile::fake()->image('a.jpg', 50, 50)])->assertForbidden();
    }

    // ---------------------------------------------------------------
    // Invariant: after all these attacks only safe picture files exist
    // ---------------------------------------------------------------

    public function test_invariant_only_jpg_png_webp_files_are_ever_stored(): void
    {
        [$owner, $ad] = $this->scene();

        $this->upload($owner, $ad, [
            UploadedFile::fake()->createWithContent('a.php.jpg', $this->image('jpeg')),
            UploadedFile::fake()->createWithContent('b.png', $this->image('png')),
        ]);

        foreach (Storage::disk('public')->allFiles() as $file) {
            $this->assertMatchesRegularExpression('#\.(jpg|png|webp)$#', $file, "Unexpected file stored: $file");
        }
    }
}
