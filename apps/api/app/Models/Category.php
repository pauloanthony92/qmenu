<?php

namespace App\Models;

use App\Models\Concerns\BumpsMenuVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use BumpsMenuVersion;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['name' => 'array', 'is_visible' => 'boolean'];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function dishes(): HasMany
    {
        return $this->hasMany(Dish::class)->orderBy('position');
    }

    public function menuRestaurant(): ?Restaurant
    {
        return $this->restaurant;
    }
}
