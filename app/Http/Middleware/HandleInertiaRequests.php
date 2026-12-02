<?php

namespace App\Http\Middleware;

use App\Models\Member;
use App\Support\Avatars;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Avatar del usuario autenticado: la URL protegida de su foto si es afiliado y tiene foto.
     * Se consulta aparte (sin asignarlo a $user->member) para no dejar un afiliado parcial cargado.
     */
    private function avatarUrl(Request $request): ?string
    {
        $user = $request->user();
        $member = Member::query()->where('user_id', $user->id)->with('person:ci,photo')->first(['id', 'user_id', 'person_id']);

        return $member ? Avatars::urlForMember($member, $user) : null;
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user() ? [
                    'id'          => $request->user()->id,
                    'name'        => $request->user()->name,
                    'email'       => $request->user()->email,
                    'role'        => $request->user()->getRoleNames()->first(),
                    'permissions' => $request->user()->getAllPermissions()->pluck('name'),
                    // Foto protegida del afiliado (o null: silueta por defecto). Nunca la ruta interna.
                    'avatar_url'  => $this->avatarUrl($request),
                ] : null,
            ],
            // Mensajes de éxito (flash de sesión) para mostrarlos en las pantallas.
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
            ],
        ];
    }
}
