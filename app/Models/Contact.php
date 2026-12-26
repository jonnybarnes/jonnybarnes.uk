<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\ContactAvatar;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Table('contacts')]
#[Fillable(['nick', 'name', 'homepage', 'twitter', 'facebook'])]
class Contact extends Model
{
    use HasFactory;

    protected function photo(): Attribute
    {
        return Attribute::make(
            get: fn () => (new ContactAvatar($this->attributes['homepage'] ?? null))->link(),
        );
    }
}
