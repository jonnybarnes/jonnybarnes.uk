<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\WebMention\Avatar;
use Illuminate\Support\Facades\File;

/**
 * Where the avatar for a contact lives.
 *
 * Files are stored by the host of the contact's homepage, as on the IndieWeb
 * a person's domain is their identity.
 */
class ContactAvatar
{
    public const string DIRECTORY = '/assets/profile-images';

    public readonly ?string $host;

    public function __construct(?string $homepage)
    {
        $this->host = parse_url($homepage ?? '', PHP_URL_HOST) ?: null;
    }

    /**
     * Save the image, replacing any we already have.
     *
     * @return bool `false` when there is no host, or the content isn't an image we accept
     */
    public function save(string $image): bool
    {
        $extension = ImageExtension::fromContent($image);
        if ($this->host === null || $extension === null) {
            return false;
        }

        $path = $this->directory().'/image.'.$extension;
        File::ensureDirectoryExists($this->directory());
        if (File::put($path, $image) === false) {
            throw new \RuntimeException(sprintf('Unable to write "%s"', $path));
        }

        // The type may have changed, and older files have no extension
        File::delete(array_diff([...$this->savedPaths(), $this->legacyPath()], [$path]));

        return true;
    }

    /**
     * The link to use when displaying the avatar.
     */
    public function link(): string
    {
        $path = $this->savedPaths()[0] ?? null;

        return $path === null
            ? Avatar::DEFAULT_IMAGE
            : self::DIRECTORY.'/'.$this->host.'/'.basename($path);
    }

    /**
     * Where avatars were saved before they were given an extension.
     */
    public function legacyPath(): string
    {
        return $this->directory().'/image';
    }

    /**
     * @return list<string>
     */
    private function savedPaths(): array
    {
        return $this->host === null ? [] : (glob($this->directory().'/image.*') ?: []);
    }

    private function directory(): string
    {
        return public_path(self::DIRECTORY.'/'.$this->host);
    }
}
