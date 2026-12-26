<?php

declare(strict_types=1);

namespace App\Services\WebMention;

/**
 * Where the local copy of a webmention author's photo lives.
 *
 * Files are named by a hash of the photo's own URL. The host of either the
 * photo or the author's profile isn't enough, as many authors share a server
 * and photos are often served from a different host to the profile. The
 * extension is there so the web server sends the right content type.
 */
class Avatar
{
    public const string DEFAULT_IMAGE = '/assets/profile-images/default-image';

    private const string DIRECTORY = '/assets/profile-images/webmentions';

    public readonly ?string $url;

    /**
     * @param  mixed  $photo  A `photo` value from an h-card, either a URL or an array with `value` and `alt`
     */
    public function __construct(mixed $photo)
    {
        if (is_array($photo)) {
            $photo = $photo['value'] ?? null;
        }

        $this->url = is_string($photo) && preg_match('#^https?://#i', $photo) === 1 ? $photo : null;
    }

    public function isSaved(): bool
    {
        return $this->savedPaths() !== [];
    }

    /**
     * The absolute path to save the photo at, given the extension for its type.
     */
    public function pathFor(string $extension): string
    {
        return public_path(self::DIRECTORY.'/'.$this->hash().'.'.$extension);
    }

    /**
     * The absolute paths of any local copies. There should only be one, but we
     * don't know its extension without looking.
     *
     * @return list<string>
     */
    public function savedPaths(): array
    {
        return $this->url === null ? [] : (glob($this->pathFor('*')) ?: []);
    }

    /**
     * The link to use when displaying the photo.
     */
    public function link(): string
    {
        $path = $this->savedPaths()[0] ?? null;

        return $path === null ? self::DEFAULT_IMAGE : self::DIRECTORY.'/'.basename($path);
    }

    private function hash(): string
    {
        return hash('sha256', (string) $this->url);
    }
}
