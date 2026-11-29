<?php

namespace App\Models;

use App\Models\Concerns\BumpsMenuVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OptionGroup extends Model
{
    use BumpsMenuVersion;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['name' => 'array', 'required' => 'boolean'];
    }

    public function dish(): BelongsTo
    {
        return $this->belongsTo(Dish::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(Option::class)->orderBy('position');
    }

    public function menuRestaurant(): ?Restaurant
    {
        return $this->dish?->restaurant;
    }
}
