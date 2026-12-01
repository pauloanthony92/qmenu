<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cliente que aceitou receber promoções do restaurante por WhatsApp. */
class WhatsappContact extends Model
{
    protected $fillable = ['restaurant_id', 'phone', 'consent_text', 'consented_at', 'unsubscribed_at', 'table_label', 'locale'];

    protected function casts(): array
    {
        return ['consented_at' => 'datetime', 'unsubscribed_at' => 'datetime'];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
