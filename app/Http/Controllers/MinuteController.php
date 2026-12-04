<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMinuteRequest;
use App\Http\Requests\UpdateMinuteRequest;
use App\Models\Minute;
use App\Support\MinuteFiles;
use App\Support\PrivateFileResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Actas de la Directiva: solo gerente (manager) y admin (minutes.*). Cada ruta lleva su middleware
 * permission:minutes.*, y aquí se repite con $request->user()->can() como segunda barrera
 * (sin policies: el Gate::before de Spatie trata toda habilidad como un permiso).
 */
class MinuteController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeAction($request, 'minutes.view');

        $filters = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'type' => ['nullable', Rule::in(Minute::TYPES)],
            'q' => ['nullable', 'string', 'max:100'],
        ], [
            'date_from.date_format' => 'La fecha "desde" no es válida.',
            'date_to.date_format' => 'La fecha "hasta" no es válida.',
            'date_to.after_or_equal' => 'La fecha "hasta" no puede ser anterior a la fecha "desde".',
            'type.in' => 'El tipo de acta no es válido.',
        ]);

        $q = trim($filters['q'] ?? '');

        $minutes = Minute::query()
            ->with('user:id,name')   // un solo eager load: sin N+1
            ->when($filters['date_from'] ?? null, fn ($query, $d) => $query->where('date', '>=', $d))
            ->when($filters['date_to'] ?? null, fn ($query, $d) => $query->where('date', '<=', $d))
            ->when($filters['type'] ?? null, fn ($query, $t) => $query->where('type', $t))
            ->when($q !== '', fn ($query) => $query->whereRaw(
                "LOWER(title) LIKE ? ESCAPE '!'",
                ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($q)).'%']
            ))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Minute $m) => $this->row($m));

        return Inertia::render('Minutes/Index', [
            'minutes' => $minutes,
            'filters' => [
                'date_from' => $filters['date_from'] ?? '',
                'date_to' => $filters['date_to'] ?? '',
                'type' => $filters['type'] ?? '',
                'q' => $q,
            ],
            'types' => collect(Minute::TYPE_LABELS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
        ]);
    }

    public function store(StoreMinuteRequest $request, MinuteFiles $files): RedirectResponse
    {
        $this->authorizeAction($request, 'minutes.create');

        $stored = null;

        try {
            DB::transaction(function () use ($request, $files, &$stored) {
                $stored = $files->store($request->file('file'));

                Minute::create($request->safe()->only(['date', 'type', 'title', 'description']) + $stored + [
                    'user_id' => $request->user()->id,   // quién la registró
                ]);
            });
        } catch (\Throwable $e) {
            $files->delete($stored['file_path'] ?? null);   // no dejar el archivo suelto si falló el registro

            throw $e;
        }

        return redirect()->route('minutes.index')->with('success', 'Acta registrada correctamente.');
    }

    public function update(UpdateMinuteRequest $request, Minute $minute, MinuteFiles $files): RedirectResponse
    {
        $this->authorizeAction($request, 'minutes.edit');

        $oldPath = $minute->file_path;
        $stored = null;

        try {
            DB::transaction(function () use ($request, $minute, $files, &$stored) {
                $data = $request->safe()->only(['date', 'type', 'title', 'description']);

                if ($request->hasFile('file')) {
                    $stored = $files->store($request->file('file'));
                    $data += $stored;
                }

                $minute->update($data);
            });
        } catch (\Throwable $e) {
            $files->delete($stored['file_path'] ?? null);   // se descarta solo el archivo nuevo

            throw $e;
        }

        // Ya confirmado en la base de datos: se borra el archivo anterior del disco.
        if ($stored !== null) {
            $files->delete($oldPath);
        }

        return redirect()->route('minutes.index')->with('success', 'Acta actualizada correctamente.');
    }

    public function destroy(Request $request, Minute $minute, MinuteFiles $files): RedirectResponse
    {
        $this->authorizeAction($request, 'minutes.delete');

        $path = $minute->file_path;

        DB::transaction(fn () => $minute->delete());

        $files->delete($path);   // primero el registro, luego el archivo

        return redirect()->route('minutes.index')->with('success', 'Acta eliminada correctamente.');
    }

    /** Abre el archivo en el navegador (PDF o imagen). */
    public function show(Request $request, Minute $minute): StreamedResponse
    {
        $this->authorizeAction($request, 'minutes.view');

        return PrivateFileResponse::make($minute->file_path, $minute->file_name, $minute->file_format, 'inline');
    }

    public function download(Request $request, Minute $minute): StreamedResponse
    {
        $this->authorizeAction($request, 'minutes.view');

        return PrivateFileResponse::make($minute->file_path, $minute->file_name, $minute->file_format, 'attachment');
    }

    private function authorizeAction(Request $request, string $permission): void
    {
        abort_unless($request->user()?->can($permission), 403);
    }

    /** Datos que viajan al navegador: nunca file_path. */
    private function row(Minute $m): array
    {
        return [
            'id' => $m->id,
            'date' => $m->date->toDateString(),
            'type' => $m->type,
            'type_label' => $m->type_label,
            'title' => $m->title,
            'description' => $m->description,
            'file_name' => $m->file_name,
            'file_format' => $m->file_format,
            'file_size' => $m->file_size,
            'user' => $m->user?->name,
            'created_at' => $m->created_at?->format('Y-m-d H:i'),
        ];
    }
}
