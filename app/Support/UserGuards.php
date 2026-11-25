<?php

namespace App\Support;

use App\Models\AssignmentGeneration;
use App\Models\Minute;
use App\Models\PaymentTransaction;
use App\Models\User;

/**
 * Protecciones del sistema sobre usuarios (las usa la gestión de usuarios y el borrado desde el perfil).
 * Las claves foráneas a users (payment_transactions.registered_by, assignment_generations.user_id,
 * minutes.user_id) son nullOnDelete: eliminar al usuario borraría en silencio la autoría.
 */
class UserGuards
{
    public const ACTIVITY = 'Tiene actividad registrada: desactívalo en lugar de eliminarlo';
    public const IS_MEMBER = 'Está asociado a un afiliado: desactívalo en lugar de eliminarlo';
    public const LAST_ADMIN = 'No se puede dejar el sistema sin un administrador activo.';
    public const SELF_DELETE = 'No puedes eliminar tu propia cuenta desde aquí.';
    public const SELF_DEACTIVATE = 'No puedes desactivar tu propia cuenta.';
    public const SELF_ROLE = 'No puedes quitarte tu propio rol de administrador.';

    public static function isActiveAdmin(User $user): bool
    {
        return $user->active && $user->hasRole('admin');
    }

    /** ¿Es el único administrador activo? (desactivarlo, eliminarlo o degradarlo dejaría el sistema sin admin) */
    public static function isLastActiveAdmin(User $user): bool
    {
        return self::isActiveAdmin($user)
            && User::role('admin')->where('active', true)->count() <= 1;
    }

    public static function hasActivity(User $user): bool
    {
        return PaymentTransaction::where('registered_by', $user->id)->exists()
            || AssignmentGeneration::where('user_id', $user->id)->exists()
            || Minute::where('user_id', $user->id)->exists();
    }

    /** Motivo por el que NO se puede eliminar al usuario, o null si se puede. */
    public static function deletionBlocker(User $user): ?string
    {
        return match (true) {
            self::isLastActiveAdmin($user) => self::LAST_ADMIN,
            $user->member()->exists() => self::IS_MEMBER,
            self::hasActivity($user) => self::ACTIVITY,
            default => null,
        };
    }
}
