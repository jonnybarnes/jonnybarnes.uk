<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\WebMention\Avatar;
use finfo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

class SaveProfileImage implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * Create a new job instance.
     *
     * @param  array|null  $author  The h-card from `Authorship::resolve()`
     */
    public function __construct(
        protected ?array $author
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $avatar = new Avatar(Arr::get($this->author ?? [], 'properties.photo.0'));

        if ($avatar->url === null) {
            return;
        }

        try {
            $image = Http::throw()->get($avatar->url)->body();
        } catch (ConnectionException|RequestException) {
            // Keep any copy we already have, otherwise the default image is shown
            return;
        }

        if (! $this->isImage($image)) {
            return;
        }

        $path = $avatar->path();
        $dir = dirname($path);
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new \RuntimeException(sprintf('Directory "%s" was not created', $dir));
        }
        file_put_contents($path, $image);
    }

    /**
     * Check the content itself, as an error page can be sent with a 200 status.
     *
     * SVGs don't count, the saved files have no extension so are served without
     * the content type browsers need to display one.
     */
    private function isImage(string $content): bool
    {
        $type = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($content);

        return str_starts_with($type, 'image/') && $type !== 'image/svg+xml';
    }
}
