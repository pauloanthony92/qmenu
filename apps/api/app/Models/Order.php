<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

class Order extends Model
{
    use HasUlids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'service_date' => 'date',
            'placed_at' => 'datetime',
            'status_changed_at' => 'datetime',
            'pickup_at' => 'datetime',
            'pay_online' => 'boolean',
        ];
    }

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(Table::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(TableSession::class, 'table_session_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function isTakeaway(): bool
    {
        return $this->kind === 'takeaway';
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** Avança o estado (cozinha e sala) e avisa o telemóvel do cliente em tempo real. */
    public function moveTo(OrderStatus $to): void
    {
        if (! $this->status->canMoveTo($to)) {
            throw new InvalidArgumentException("Não é possível passar de {$this->status->value} para {$to->value}.");
        }

        $this->update(['status' => $to, 'status_changed_at' => now()]);
        OrderStatusChanged::dispatch($this);
    }
}
