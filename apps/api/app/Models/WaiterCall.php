<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** O cliente chamou o empregado à mesa. */
class WaiterCall extends Model
{
    /** Uma mesa não volta a chamar durante este tempo (a chamada anterior ainda está por atender). */
    public const COOLDOWN_MINUTES = 2;

    /** Chamadas por atender mais antigas do que isto deixam de aparecer na Sala. */
    public const VISIBLE_HOURS = 2;

    protected $fillable = ['restaurant_id', 'table_id', 'answered_at', 'answered_by'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime'];
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(Table::class);
    }

    /** Por atender e recentes: o que a Sala mostra. */
    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereNull('answered_at')->where('created_at', '>=', now()->subHours(self::VISIBLE_HOURS));
    }
}
