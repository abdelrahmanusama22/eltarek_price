<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OfferTemplate extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'offer_type',
        'price_basis',
        'value',
        'is_active',
        'is_published_to_sales',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active'             => 'boolean',
            'is_published_to_sales' => 'boolean',
            'published_at'          => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $template): void {
            if ($template->is_published_to_sales === null) {
                $template->is_published_to_sales = true;
            }

            if ($template->is_published_to_sales && $template->published_at === null) {
                $template->published_at = now();
            } elseif (! $template->is_published_to_sales) {
                $template->published_at = null;
            }
        });
    }

    public function scopePublishedToSales(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->where('is_published_to_sales', true);
    }
}
