<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Contact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RenameContactAvatarsTest extends TestCase
{
    use RefreshDatabase;

    private string $publicPath;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        // The command deletes files, so keep it away from the real ones
        $this->publicPath = sys_get_temp_dir().'/'.uniqid('avatars-', true);
        $this->app->usePublicPath($this->publicPath);
        $this->root = $this->publicPath.'/assets/profile-images';

        Contact::factory()->create(['homepage' => 'https://aaronparecki.com']);
        Contact::factory()->create(['homepage' => 'https://broken.example.org']);
        Contact::factory()->create(['homepage' => null]);

        foreach (['aaronparecki.com', 'broken.example.org', 'stranger.example.org', 'webmentions'] as $directory) {
            File::ensureDirectoryExists($this->root.'/'.$directory);
        }
        File::copy(base_path('tests/aaron.png'), $this->root.'/aaronparecki.com/image');
        File::copy(base_path('tests/aaron.png'), $this->root.'/stranger.example.org/image');
        File::put($this->root.'/broken.example.org/image', '<html>Not an image</html>');
        File::put($this->root.'/webmentions/hash.png', 'image');
        File::put($this->root.'/default-image', 'image');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->publicPath);
        parent::tearDown();
    }

    #[Test]
    public function it_renames_contact_avatars_and_leaves_other_files_alone(): void
    {
        $this->artisan('contacts:rename-avatars')->assertSuccessful();

        $this->assertFileEquals(base_path('tests/aaron.png'), $this->root.'/aaronparecki.com/image.png');
        $this->assertFileDoesNotExist($this->root.'/aaronparecki.com/image');
        $this->assertFileExists($this->root.'/broken.example.org/image');
        $this->assertFileExists($this->root.'/stranger.example.org/image');
        $this->assertFileExists($this->root.'/default-image');
    }

    #[Test]
    public function it_can_clean_up_files_nothing_uses(): void
    {
        $this->artisan('contacts:rename-avatars', ['--clean' => true])->assertSuccessful();

        $this->assertFileExists($this->root.'/aaronparecki.com/image.png');
        $this->assertFileExists($this->root.'/broken.example.org/image');
        $this->assertFileExists($this->root.'/webmentions/hash.png');
        $this->assertDirectoryDoesNotExist($this->root.'/stranger.example.org');
        $this->assertFileDoesNotExist($this->root.'/default-image');
    }
}
