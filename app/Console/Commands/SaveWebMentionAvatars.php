<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\SaveProfileImage;
use App\Models\WebMention;
use App\Services\WebMention\Avatar;
use Illuminate\Console\Command;

class SaveWebMentionAvatars extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'webmentions:save-avatars';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Queue downloads of any webmention author photos we don’t have a local copy of';

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $queued = [];

        WebMention::whereNotNull('author')->lazyById()->each(function (WebMention $webmention) use (&$queued) {
            // The accessor swaps the photo for our local copy, we need the original
            $author = json_decode($webmention->getRawOriginal('author'), true);
            $avatar = new Avatar($author['properties']['photo'][0] ?? null);

            if (! $avatar->shouldBeSaved() || $avatar->isSaved() || isset($queued[$avatar->url])) {
                return;
            }

            dispatch(new SaveProfileImage($author));
            $queued[$avatar->url] = true;
        });

        $this->info('Queued '.count($queued).' avatars.');
    }
}
