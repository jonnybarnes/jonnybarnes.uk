<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SaveProfileImage;
use App\Models\WebMention;
use App\Services\WebMention\Avatar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SaveWebMentionAvatarsTest extends TestCase
{
    use RefreshDatabase;

    private const string SAVED = 'https://proxy.example.org/cache/already-saved.png';

    protected function tearDown(): void
    {
        File::delete((new Avatar(self::SAVED))->path());
        parent::tearDown();
    }

    #[Test]
    public function it_queues_each_missing_avatar_once(): void
    {
        Queue::fake();
        $saved = new Avatar(self::SAVED);
        File::ensureDirectoryExists(dirname($saved->path()));
        File::put($saved->path(), 'image');

        $photos = [
            'https://proxy.example.org/cache/missing.png',
            'https://proxy.example.org/cache/missing.png',
            self::SAVED,
            'https://pbs.twimg.com/abc.jpg',
        ];
        foreach ($photos as $photo) {
            WebMention::factory()->create(['author' => ['type' => ['h-card'], 'properties' => ['photo' => [$photo]]]]);
        }
        WebMention::factory()->create(['author' => ['type' => ['h-card'], 'properties' => ['name' => ['Fred']]]]);
        WebMention::factory()->create(['author' => null]);

        $this->artisan('webmentions:save-avatars')
            ->expectsOutput('Queued 1 avatars.')
            ->assertSuccessful();

        Queue::assertPushed(SaveProfileImage::class, 1);
    }
}
