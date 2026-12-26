<?php

declare(strict_types=1);

namespace App\Services;

use finfo;

/**
 * Picks the file extension for an image that came from somewhere else.
 */
class ImageExtension
{
    /**
     * Get the extension from the content itself, as the response headers can be
     * wrong and an error page can be sent with a 200 status.
     *
     * SVGs are left out on purpose, they can contain scripts.
     *
     * @return string|null `null` when the content isn't an image we accept
     */
    public static function fromContent(string $content): ?string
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
