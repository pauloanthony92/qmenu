<?php

namespace App\Models;

use App\Support\TableToken;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Table extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(TableSession::class);
    }

    /** Conta aberta desta mesa, criada no primeiro pedido. */
    public function openSession(): TableSession
    {
        // Bloqueia a conta aberta (o pedido corre numa transação): o fecho automático não a fecha a meio.
        return $this->sessions()->whereNull('closed_at')->latest('id')->lockForUpdate()->first()
            ?? $this->sessions()->create(['restaurant_id' => $this->restaurant_id, 'opened_at' => now()]);
    }

    /** Endereço impresso no QR da mesa. */
    public function qrUrl(): string
    {
        return rtrim($this->restaurant->siteUrl(), '/').'/m/'.rawurlencode($this->label).'?t='.TableToken::for($this);
    }

    /** Invalida os QR impressos (por exemplo, depois de alguém os fotografar e usar fora do restaurante). */
    public function rotateToken(): void
    {
        $this->increment('token_version');
    }
}
