<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\SaveProfileImage;
use App\Models\WebMention;
use App\Services\WebMention\Avatar;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SaveProfileImageJobTest extends TestCase
{
    private const string ALICE = 'https://proxy.example.org/cache/alice.png';

    private const string BOB = 'https://proxy.example.org/cache/bob.png';

    protected function tearDown(): void
    {
        foreach ([self::ALICE, self::BOB] as $photo) {
            $path = (new Avatar($photo))->path();
            if (file_exists($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    private function author(mixed $photo, string $url = 'https://social.example.com/@someone'): array
    {
        return ['type' => ['h-card'], 'properties' => ['photo' => [$photo], 'url' => [$url]]];
    }

    private function displayedPhoto(array $author): string
    {
        $webmention = new WebMention;
        $webmention->author = $author;

        return $webmention->author['properties']['photo'][0];
    }

    #[Test]
    public function nothing_is_saved_when_there_is_no_author_or_photo(): void
    {
        Http::fake();
        (new SaveProfileImage(null))->handle();
        (new SaveProfileImage(['properties' => ['name' => ['Fred']]]))->handle();

        Http::assertNothingSent();
    }

    #[Test]
    public function twitter_images_are_linked_to_directly(): void
    {
        Http::fake();
        $author = $this->author('http://pbs.twimg.com/abc.jpg');
        (new SaveProfileImage($author))->handle();

        Http::assertNothingSent();
        $this->assertSame('https://pbs.twimg.com/abc.jpg', $this->displayedPhoto($author));
    }

    #[Test]
    public function authors_sharing_a_server_each_get_their_own_photo(): void
    {
        Http::fake([
            self::ALICE => Http::response('alice image'),
            self::BOB => Http::response('bob image'),
        ]);
        $alice = $this->author(self::ALICE, 'https://social.example.com/@alice');
        $bob = $this->author(self::BOB, 'https://social.example.com/@bob');

        (new SaveProfileImage($alice))->handle();
        (new SaveProfileImage($bob))->handle();

        $this->assertSame('alice image', file_get_contents(public_path().$this->displayedPhoto($alice)));
        $this->assertSame('bob image', file_get_contents(public_path().$this->displayedPhoto($bob)));
    }

    #[Test]
    public function photo_objects_with_alt_text_are_saved(): void
    {
        Http::fake(['*' => Http::response('alice image')]);
        $author = $this->author(['value' => self::ALICE, 'alt' => '']);
        (new SaveProfileImage($author))->handle();

        $this->assertSame('alice image', file_get_contents(public_path().$this->displayedPhoto($author)));
    }

    #[Test]
    public function default_image_is_shown_when_the_download_fails(): void
    {
        Http::fake(['*' => Http::response('', 404)]);
        $author = $this->author(self::ALICE);
        (new SaveProfileImage($author))->handle();

        $this->assertFileDoesNotExist((new Avatar(self::ALICE))->path());
        $this->assertSame(Avatar::DEFAULT_IMAGE, $this->displayedPhoto($author));
    }

    #[Test]
    public function a_failed_download_keeps_the_existing_copy(): void
    {
        Http::fake(['*' => Http::sequence()->push('alice image')->push('', 500)]);
        $author = $this->author(self::ALICE);
        (new SaveProfileImage($author))->handle();
        (new SaveProfileImage($author))->handle();

        $this->assertSame('alice image', file_get_contents((new Avatar(self::ALICE))->path()));
    }
}
