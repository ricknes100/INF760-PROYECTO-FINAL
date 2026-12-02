<?php

namespace App\Support;

use App\Models\Member;
use App\Models\User;

/**
 * Avatar de un usuario: SOLO la URL protegida de la foto del afiliado (members.photo, con ?v=).
 * Nunca se envía la ruta interna del archivo (people.photo). Quien consulta debe poder ver la foto:
 * members.view o ser el dueño (Member::filesViewableBy). Si no hay foto o no puede verla, es null
 * y la interfaz muestra la silueta por defecto.
 */
class Avatars
{
    /** El usuario debe traer cargado `member.person` (columnas ci y photo) para no provocar consultas. */
    public static function urlFor(User $user, ?User $viewer): ?string
    {
        return $user->member ? self::urlForMember($user->member, $viewer) : null;
    }

    public static function urlForMember(Member $member, ?User $viewer): ?string
    {
        if ($viewer === null || ! $member->person?->photo) {
            return null;
        }

        return $member->filesViewableBy($viewer) ? $member->photo_url : null;
    }
}
