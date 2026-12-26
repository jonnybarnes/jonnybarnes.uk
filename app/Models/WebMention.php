<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\WebMention\Avatar;
use App\Traits\FilterHtml;
use Exception;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Table('webmentions')]
#[Guarded(['id'])]
class WebMention extends Model
{
    use FilterHtml;
    use HasFactory;

    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The author's h-card, as resolved by `Authorship::resolve()` when the
     * webmention was saved. The photo is swapped for our local copy, or the
     * default image if we don't have one.
     */
    protected function author(): Attribute
    {
        return Attribute::make(
            get: function (?string $value): ?array {
                if ($value === null) {
                    return null;
                }

                $hCard = json_decode($value, true);

                if (! is_array($hCard) || ! is_array($hCard['properties'] ?? null)) {
                    return null;
                }

                if (isset($hCard['properties']['photo'][0])) {
                    $hCard['properties']['photo'][0] = (new Avatar($hCard['properties']['photo'][0]))->link();
                }

                return $hCard;
            },
            set: fn (?array $value): ?string => $value === null ? null : json_encode($value),
        );
    }

    protected function published(): Attribute
    {
        return Attribute::get(
            get: function ($value, $attributes) {
                $mf2 = $attributes['mf2'] ?? '';
                $microformats = json_decode($mf2, true);
                if (isset($microformats['items'][0]['properties']['published'][0])) {
                    try {
                        $published = carbon()->parse(
                            $microformats['items'][0]['properties']['published'][0]
                        )->toDayDateTimeString();
                    } catch (Exception) {
                        $published = $this->updated_at->toDayDateTimeString();
                    }
                } else {
                    $published = $this->updated_at->toDayDateTimeString();
                }

                return $published;
            }
        );
    }

    protected function reply(): Attribute
    {
        return Attribute::get(
            get: function ($value, $attributes) {
                if (
                    ! array_key_exists('mf2', $attributes) ||
                    $attributes['mf2'] === null
                ) {
                    return null;
                }

                $microformats = json_decode($attributes['mf2'], true);

                if (isset($microformats['items'][0]['properties']['content'][0]['html'])) {
                    return $this->filterHtml($microformats['items'][0]['properties']['content'][0]['html']);
                }

                return null;
            }
        );
    }
}
