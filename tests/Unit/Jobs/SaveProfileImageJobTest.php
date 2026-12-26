<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\SaveProfileImage;
use App\Models\WebMention;
use App\Services\WebMention\Avatar;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SaveProfileImageJobTest extends TestCase
{
    private const string ALICE = 'https://proxy.example.org/cache/alice.png';

    private const string BOB = 'https://proxy.example.org/cache/bob.png';

    // Just enough of a GIF to be recognised as one
    private const string ALICE_IMAGE = "GIF89a\x01\x00\x01\x00alice";

    private const string BOB_IMAGE = "GIF89a\x01\x00\x01\x00bob";

    protected function tearDown(): void
    {
        foreach ([self::ALICE, self::BOB] as $photo) {
            array_map(unlink(...), (new Avatar($photo))->savedPaths());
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
    public function authors_sharing_a_server_each_get_their_own_photo(): void
    {
        Http::fake([
            self::ALICE => Http::response(self::ALICE_IMAGE),
            self::BOB => Http::response(self::BOB_IMAGE),
        ]);
        $alice = $this->author(self::ALICE, 'https://social.example.com/@alice');
        $bob = $this->author(self::BOB, 'https://social.example.com/@bob');

        (new SaveProfileImage($alice))->handle();
        (new SaveProfileImage($bob))->handle();

        $this->assertSame(self::ALICE_IMAGE, file_get_contents(public_path().$this->displayedPhoto($alice)));
        $this->assertSame(self::BOB_IMAGE, file_get_contents(public_path().$this->displayedPhoto($bob)));
    }

    #[Test]
    public function photo_objects_with_alt_text_are_saved(): void
    {
        Http::fake(['*' => Http::response(self::ALICE_IMAGE)]);
        $author = $this->author(['value' => self::ALICE, 'alt' => '']);
        (new SaveProfileImage($author))->handle();

        $this->assertSame(self::ALICE_IMAGE, file_get_contents(public_path().$this->displayedPhoto($author)));
    }

    #[Test]
    public function default_image_is_shown_when_the_download_fails(): void
    {
        Http::fake(['*' => Http::response('', 404)]);
        $author = $this->author(self::ALICE);
        (new SaveProfileImage($author))->handle();

        $this->assertFalse((new Avatar(self::ALICE))->isSaved());
        $this->assertSame(Avatar::DEFAULT_IMAGE, $this->displayedPhoto($author));
    }

    #[Test]
    public function a_failed_download_keeps_the_existing_copy(): void
    {
        Http::fake(['*' => Http::sequence()->push(self::ALICE_IMAGE)->push('', 500)]);
        $author = $this->author(self::ALICE);
        (new SaveProfileImage($author))->handle();
        (new SaveProfileImage($author))->handle();

        $this->assertSame(self::ALICE_IMAGE, file_get_contents(public_path().$this->displayedPhoto($author)));
    }

    #[Test]
    #[DataProvider('unusableContent')]
    public function a_successful_response_without_a_usable_image_keeps_the_existing_copy(string $content): void
    {
        Http::fake(['*' => Http::sequence()->push(self::ALICE_IMAGE)->push($content)]);
        $author = $this->author(self::ALICE);
        (new SaveProfileImage($author))->handle();
        (new SaveProfileImage($author))->handle();

        Http::assertSentCount(2);
        $this->assertSame(self::ALICE_IMAGE, file_get_contents(public_path().$this->displayedPhoto($author)));
    }

    public static function unusableContent(): array
    {
        return [
            'html page' => ['<!DOCTYPE html><html><body>Not found</body></html>'],
            'empty body' => [''],
            'svg' => ['<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"></svg>'],
        ];
    }

    #[Test]
    #[DataProvider('imageTypes')]
    public function photos_are_saved_unchanged_with_the_extension_for_their_type(string $content, string $extension): void
    {
        // The content decides, not the header
        Http::fake(['*' => Http::response($content, 200, ['Content-Type' => 'text/plain'])]);
        $author = $this->author(self::ALICE);
        (new SaveProfileImage($author))->handle();

        $photo = $this->displayedPhoto($author);
        $this->assertStringEndsWith('.'.$extension, $photo);
        $this->assertSame($content, file_get_contents(public_path().$photo));
    }

    public static function imageTypes(): array
    {
        return [
            'jpeg' => ["\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00", 'jpg'],
            'png' => ["\x89PNG\r\n\x1A\n\x00\x00\x00\x0DIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00", 'png'],
            'gif' => [self::ALICE_IMAGE, 'gif'],
            'webp' => ["RIFF\x1A\x00\x00\x00WEBPVP8L\x0D\x00\x00\x00\x2F\x00\x00\x00", 'webp'],
            'avif' => ["\x00\x00\x00\x1Cftypavif\x00\x00\x00\x00avifmif1miaf", 'avif'],
            'jpeg xl' => ["\x00\x00\x00\x0CJXL \x0D\x0A\x87\x0A\x00\x00\x00\x14ftypjxl \x00\x00\x00\x00jxl ", 'jxl'],
            'bare jpeg xl' => ["\xFF\x0A\x00\x10\x00\x00\x00\x00\x00\x00\x00\x00", 'jxl'],
        ];
    }

    #[Test]
    public function a_photo_that_changes_type_replaces_the_old_copy(): void
    {
        $png = self::imageTypes()['png'][0];
        Http::fake(['*' => Http::sequence()->push(self::ALICE_IMAGE)->push($png)]);
        $author = $this->author(self::ALICE);
        (new SaveProfileImage($author))->handle();
        (new SaveProfileImage($author))->handle();

        $this->assertSame([(new Avatar(self::ALICE))->pathFor('png')], (new Avatar(self::ALICE))->savedPaths());
    }
}
