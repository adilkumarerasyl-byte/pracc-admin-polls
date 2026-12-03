<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $fillable = [
        'title',
        'normalized_title',
    ];

    protected static function booted(): void
    {
        static::saving(function (Category $category): void {
            $category->title = trim($category->title);
            $category->normalized_title = self::normalizeTitle($category->title);
        });
    }

    public static function normalizeTitle(string $title): string
    {
        return mb_strtolower(trim($title), 'UTF-8');
    }

    public function polls(): HasMany
    {
        return $this->hasMany(Poll::class);
    }

    public function allPolls(): HasMany
    {
        return $this->hasMany(Poll::class)->withTrashed();
    }
}
