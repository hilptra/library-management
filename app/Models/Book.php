<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Book extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'author',
        'isbn',
        'publisher',
        'published_year',
        'description',
        'cover_image',
    ];

    public function categories()
    {
        return $this->belongsToMany(Category::class, 'book_category', 'book_id', 'category_id')->withTimestamps();
    }

    // One-to-Many: 1 judul buku bisa punya banyak eksemplar fisik
    public function copies()
    {
        return $this->hasMany(BookCopy::class);
    }

    // One-to-Many: 1 judul buku bisa punya banyak reservasi
    public function reservations()
    {
        return $this->hasMany(Reservation::class);
    }

    public function wishlistedBy()
    {
        return $this->belongsToMany(User::class, 'wishlists')->withTimestamps();
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public function averageRating(): float
    {
        if (array_key_exists('reviews_avg_rating', $this->attributes)) {
            return round((float) ($this->attributes['reviews_avg_rating'] ?? 0), 1);
        }

        return round((float) ($this->reviews()->avg('rating') ?? 0), 1);
    }

    public function reviewsCount(): int
    {
        if (array_key_exists('reviews_count', $this->attributes)) {
            return (int) $this->attributes['reviews_count'];
        }

        return $this->reviews()->count();
    }

    public function scopeWithReviewStats(Builder $query): Builder
    {
        return $query->withAvg('reviews', 'rating')
            ->withCount('reviews');
    }

    public function scopeWithCatalogStats(Builder $query): Builder
    {
        return $query->with(['categories', 'copies'])
            ->withReviewStats();
    }

    public function scopeFilter(Builder $query, ?string $search = null, array $categoryIds = [], bool $includeIsbn = false): Builder
    {
        if (filled($search)) {
            $query->where(function (Builder $q) use ($search, $includeIsbn) {
                $q->where('title', 'like', '%'.$search.'%')
                    ->orWhere('author', 'like', '%'.$search.'%')
                    ->orWhere('publisher', 'like', '%'.$search.'%');

                if ($includeIsbn) {
                    $q->orWhere('isbn', 'like', '%'.$search.'%');
                }
            });
        }

        if (! empty($categoryIds)) {
            $query->whereHas('categories', function (Builder $q) use ($categoryIds) {
                $q->whereIn('categories.id', $categoryIds);
            });
        }

        return $query;
    }
}
