<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDocumentRequest;
use App\Models\Document;
use App\Models\Member;
use App\Support\MemberFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Documentos del afiliado (carnet, licencia, otros) en el disco privado.
 * Subir y eliminar: permiso members.edit (middleware de la ruta).
 * Abrir y descargar: members.view o ser el dueño del registro (Member::filesViewableBy).
 */
class DocumentController extends Controller
{
    private const MIME = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf'];

    public function store(StoreDocumentRequest $request, Member $member, MemberFiles $files): RedirectResponse
    {
        $files->storeDocument($member, $request->file('file'), $request->validated('type'));

        return back()->with('success', 'Documento subido correctamente.');
    }

    /** Abre el archivo en el navegador (imágenes y PDF). */
    public function show(Request $request, Document $document): StreamedResponse
    {
        return $this->serve($request, $document, 'inline');
    }

    public function download(Request $request, Document $document): StreamedResponse
    {
        return $this->serve($request, $document, 'attachment');
    }

    public function destroy(Document $document, MemberFiles $files): RedirectResponse
    {
        $path = $document->path;

        DB::transaction(fn () => $document->delete());

        // Ya confirmado en la base de datos: se borra el archivo del disco.
        $files->delete($path);

        return back()->with('success', 'Documento eliminado correctamente.');
    }

    private function serve(Request $request, Document $document, string $disposition): StreamedResponse
    {
        abort_unless($document->member->filesViewableBy($request->user()), 403);

        $disk = Storage::disk(MemberFiles::DISK);
        abort_unless($disk->exists($document->path), 404);

        // El nombre de descarga conserva el original, pero con la extensión del formato real.
        $downloadName = pathinfo($document->name, PATHINFO_FILENAME).'.'.$document->format;

        return $disk->response($document->path, $downloadName, [
            'Content-Type' => self::MIME[$document->format],   // el guardado, no el que declare el navegador
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $disposition);
    }
}
