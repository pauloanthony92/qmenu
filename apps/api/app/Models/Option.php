<?php

namespace App\Models;

use App\Models\Concerns\BumpsMenuVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Option extends Model
{
    use BumpsMenuVersion;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['name' => 'array'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(OptionGroup::class, 'option_group_id');
    }

    public function menuRestaurant(): ?Restaurant
    {
        return $this->group?->dish?->restaurant;
    }
}
