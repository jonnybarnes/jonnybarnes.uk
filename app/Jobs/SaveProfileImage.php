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

        $extension = $this->extensionFor($image);
        if ($extension === null) {
            return;
        }

        $path = $avatar->pathFor($extension);
        $dir = dirname($path);
        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new \RuntimeException(sprintf('Directory "%s" was not created', $dir));
        }
        if (file_put_contents($path, $image) === false) {
            throw new \RuntimeException(sprintf('Unable to write "%s"', $path));
        }

        // The photo may have changed type since we last saved it
        foreach (array_diff($avatar->savedPaths(), [$path]) as $oldPath) {
            unlink($oldPath);
        }
    }

    /**
     * Get the extension from the content itself, as the response headers can be
     * wrong and an error page can be sent with a 200 status.
     *
     * SVGs are left out on purpose, they can contain scripts.
     */
    private function extensionFor(string $content): ?string
    {
        return match ((new finfo(FILEINFO_MIME_TYPE))->buffer($content)) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'image/avif' => 'avif',
            'image/jxl' => 'jxl',
            default => null,
        };
    }
}
