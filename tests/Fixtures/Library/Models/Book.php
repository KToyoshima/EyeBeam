<?php

namespace EyeBeam\Tests\Fixtures\Library\Models;

use EyeBeam\Tests\Fixtures\Library\BookArrived;
use EyeBeam\Tests\Fixtures\Library\BookCondition;
use EyeBeam\Tests\Fixtures\Library\PrintLabel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Contacts the outside world in every way that a simulation has to hold back.
 */
class Book extends Model
{
    protected function casts(): array
    {
        return ['condition' => BookCondition::class, 'keywords' => 'array'];
    }

    protected static function booted(): void
    {
        static::created(function (Book $book): void {
            Mail::raw('A new book', fn (Message $message) => $message->to('reader@example.com')->subject('New book'));
            Notification::route('mail', 'reader@example.com')->notify(new BookArrived);
            Http::post('https://example.com/books', ['title' => $book->title]);
            PrintLabel::dispatch();
            Storage::put("covers/{$book->id}.txt", $book->title);
        });
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }
}
