<?php

declare(strict_types=1);

namespace App\Services\WebMention;

/**
 * Where the local copy of a webmention author's photo lives.
 *
 * Files are named by a hash of the photo's own URL. The host of either the
 * photo or the author's profile isn't enough, as many authors share a server
 * and photos are often served from a different host to the profile.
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

    /**
     * Twitter images are linked to directly, everything else is saved locally.
     */
    public function shouldBeSaved(): bool
    {
        return $this->url !== null
            && ! in_array(parse_url($this->url, PHP_URL_HOST), ['pbs.twimg.com', 'twitter.com'], true);
    }

    public function isSaved(): bool
    {
        return $this->url !== null && is_file($this->path());
    }

    /**
     * The absolute path of the local copy, whether or not it exists yet.
     */
    public function path(): string
    {
        return public_path().$this->localLink();
    }

    /**
     * The link to use when displaying the photo.
     */
    public function link(): string
    {
        if ($this->url !== null && parse_url($this->url, PHP_URL_HOST) === 'pbs.twimg.com') {
            // make sure we use HTTPS, we know twitter supports it
            return str_replace('http://', 'https://', normalize_url($this->url));
        }

        return $this->isSaved() ? $this->localLink() : self::DEFAULT_IMAGE;
    }

    private function localLink(): string
    {
        return self::DIRECTORY.'/'.hash('sha256', (string) $this->url);
    }
}
