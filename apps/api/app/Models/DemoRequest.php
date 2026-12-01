<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pedido de apresentação feito na página pública (qmenu.pt). */
class DemoRequest extends Model
{
    public const STATUSES = ['novo', 'contactado', 'convidado', 'recusado'];

    public const STATUS_LABELS = ['novo' => 'Novo', 'contactado' => 'Contactado', 'convidado' => 'Convidado', 'recusado' => 'Recusado'];

    public const TABLES = ['ate_10' => 'Até 10', '11_25' => '11 a 25', '26_50' => '26 a 50', 'mais_50' => 'Mais de 50'];

    protected $fillable = ['name', 'restaurant', 'email', 'phone', 'city', 'tables', 'message', 'status', 'ip'];

    protected $attributes = ['status' => 'novo'];

    public function tablesLabel(): string
    {
        return self::TABLES[$this->tables] ?? $this->tables;
    }
}
