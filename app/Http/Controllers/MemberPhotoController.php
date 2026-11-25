<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Support\MemberFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sirve la foto del afiliado desde el disco privado (nunca con un enlace público). */
class MemberPhotoController extends Controller
{
    public function show(Request $request, Member $member): StreamedResponse
    {
        abort_unless($member->filesViewableBy($request->user()), 403);

        $path = $member->person?->photo;
        $disk = Storage::disk(MemberFiles::DISK);

        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
            // La URL lleva ?v=<hash de la ruta>, así que un reemplazo no queda cacheado.
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
