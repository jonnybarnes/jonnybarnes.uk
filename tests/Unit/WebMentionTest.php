<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Note;
use App\Models\WebMention;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WebMentionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function commentable_method_links_to_notes(): void
    {
        $note = Note::factory()->create();
        $webmention = WebMention::factory()->make([
            'commentable_id' => $note->id,
            'commentable_type' => Note::class,
        ]);
        $this->assertInstanceOf(Note::class, $webmention->commentable);
    }

    #[Test]
    public function published_attribute_uses_updated_at_when_no_relevant_mf2_data(): void
    {
        $webmention = new WebMention;
        $updated_at = Carbon::now();
        $webmention->updated_at = $updated_at;
        $this->assertEquals($updated_at->toDayDateTimeString(), $webmention->published);
    }

    #[Test]
    public function published_attribute_uses_updated_at_when_error_parsing_mf2_data(): void
    {
        $webmention = new WebMention;
        $updated_at = Carbon::now();
        $webmention->updated_at = $updated_at;
        $webmention->mf2 = json_encode([
            'items' => [[
                'properties' => [
                    'published' => [
                        'error',
                    ],
                ],
            ]],
        ]);
        $this->assertEquals($updated_at->toDayDateTimeString(), $webmention->published);
    }

    #[Test]
    public function get_reply_attribute_defaults_to_null(): void
    {
        $webmention = new WebMention;
        $this->assertNull($webmention->reply);
    }

    #[Test]
    public function get_reply_attribute_with_mf2_without_html_returns_null(): void
    {
        $webmention = new WebMention;
        $webmention->mf2 = json_encode(['no_html' => 'found_here']);
        $this->assertNull($webmention->reply);
    }

    #[Test]
    public function author_attribute_returns_null_when_no_author_stored(): void
    {
        $webmention = new WebMention;
        $webmention->author = null;
        $this->assertNull($webmention->author);
    }

    #[Test]
    public function author_attribute_returns_stored_hcard_without_photo_key_when_no_photo_present(): void
    {
        $webmention = new WebMention;
        $webmention->author = [
            'type' => ['h-card'],
            'properties' => [
                'name' => ['Test Person'],
                'url' => ['https://example.com'],
            ],
        ];

        $hCard = $webmention->author;
        $this->assertSame(['Test Person'], $hCard['properties']['name']);
        $this->assertArrayNotHasKey('photo', $hCard['properties']);
    }

    #[Test]
    public function author_attribute_uses_default_image_when_photo_is_not_saved(): void
    {
        $webmention = new WebMention;
        $webmention->author = [
            'type' => ['h-card'],
            'properties' => [
                'name' => ['Test Person'],
                'photo' => [['value' => 'https://example.com/photo.jpg', 'alt' => '']],
            ],
        ];

        $this->assertSame('/assets/profile-images/default-image', $webmention->author['properties']['photo'][0]);
    }

    #[Test]
    public function author_attribute_does_not_resolve_from_mf2(): void
    {
        Http::fake();
        $webmention = new WebMention;
        $webmention->mf2 = json_encode([
            'items' => [['type' => ['h-entry'], 'properties' => ['author' => ['https://example.com/']]]],
        ]);

        $this->assertNull($webmention->author);
        Http::assertNothingSent();
    }
}
