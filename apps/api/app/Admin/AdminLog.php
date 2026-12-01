<?php

namespace App\Admin;

use App\Models\AdminAction;
use App\Models\Restaurant;
use App\Models\User;

/** Regista as ações do super admin. */
class AdminLog
{
    public const LABELS = [
        'restaurant.suspend' => 'Suspendeu',
        'restaurant.reactivate' => 'Reativou',
        'restaurant.offline' => 'Tirou do ar',
        'restaurant.online' => 'Repôs no ar',
        'restaurant.extend_trial' => 'Deu dias grátis',
        'restaurant.exempt' => 'Isentou da mensalidade',
        'restaurant.unexempt' => 'Retirou a isenção',
        'invoice.manual' => 'Marcou fatura como emitida',
        'user.block' => 'Bloqueou',
        'user.unblock' => 'Desbloqueou',
        'admin.grant' => 'Deu acesso ao admin a',
        'admin.revoke' => 'Retirou o acesso ao admin a',
        'demo.status' => 'Mudou o estado do pedido de',
        'invite.send' => 'Convidou',
        'invite.resend' => 'Reenviou o convite a',
        'invite.cancel' => 'Cancelou o convite de',
    ];

    public static function record(User $admin, string $action, ?Restaurant $restaurant = null, ?User $user = null, ?string $reason = null, array $data = []): AdminAction
    {
        return AdminAction::create([
            'admin_id' => $admin->id,
            'restaurant_id' => $restaurant?->id,
            'user_id' => $user?->id,
            'action' => $action,
            'reason' => $reason,
            'data' => $data ?: null,
        ]);
    }
}
