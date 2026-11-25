<?php

namespace App\Support;

/**
 * Reglas de validación de afiliado, licencia, usuario y vehículo, COMPARTIDAS por el formulario
 * (MemberController::store / addVehicle) y la importación del padrón, para que no diverjan.
 *
 * Los máximos coinciden con el tamaño de las columnas (migración widen_member_columns).
 * Con $unique = false se omiten las reglas unique:* (la importación las comprueba en memoria,
 * con precarga de los valores existentes, y así no consulta la base fila por fila).
 */
class MemberRules
{
    public const CI_MAX = 20;
    public const NAME_MAX = 30;
    public const PHONE_MAX = 20;
    public const LICENSE_MAX = 20;
    public const PLATE_MAX = 20;
    public const BRAND_MAX = 50;
    public const MODEL_MAX = 50;
    public const RUAT_MAX = 50;
    public const EMAIL_MAX = 255;

    public const STATUSES = ['activo', 'inactivo', 'suspendido'];

    /** @return array<string, array<int, mixed>> */
    public static function person(bool $unique = true): array
    {
        return [
            'ci' => array_merge(['required', 'string', 'max:'.self::CI_MAX], $unique ? ['unique:people,ci'] : []),
            'name' => ['required', 'string', 'max:'.self::NAME_MAX],
            'first_surname' => ['required', 'string', 'max:'.self::NAME_MAX],
            'second_surname' => ['required', 'string', 'max:'.self::NAME_MAX],
            'phone' => ['required', 'string', 'max:'.self::PHONE_MAX],
        ];
    }

    /** Usuario para iniciar sesión. */
    public static function user(bool $unique = true, bool $required = true): array
    {
        return [
            'email' => array_merge(
                [$required ? 'required' : 'nullable', 'email', 'max:'.self::EMAIL_MAX],
                $unique ? ['unique:users,email'] : []
            ),
        ];
    }

    public static function member(): array
    {
        return [
            'birth_date' => ['required', 'date'],
            'affiliation_date' => ['required', 'date'],
            'status' => ['required', 'in:'.implode(',', self::STATUSES)],
        ];
    }

    /** Licencia opcional; el vencimiento es obligatorio si hay número. */
    public static function license(bool $unique = true): array
    {
        return [
            'license_number' => array_merge(['nullable', 'string', 'max:'.self::LICENSE_MAX], $unique ? ['unique:licenses,license_number'] : []),
            'expiration_date' => ['nullable', 'date', 'required_with:license_number'],
        ];
    }

    /** Un vehículo (los cuatro datos son obligatorios). */
    public static function vehicle(bool $unique = true): array
    {
        return [
            'plate' => array_merge(['required', 'string', 'max:'.self::PLATE_MAX], $unique ? ['unique:vehicles,plate'] : []),
            'brand' => ['required', 'string', 'max:'.self::BRAND_MAX],
            'model' => ['required', 'string', 'max:'.self::MODEL_MAX],
            'ruat' => array_merge(['required', 'string', 'max:'.self::RUAT_MAX], $unique ? ['unique:vehicles,ruat'] : []),
        ];
    }

    /** Alta de afiliado desde el formulario: persona + usuario + afiliado + licencia. */
    public static function form(): array
    {
        return self::person() + self::user() + self::member() + self::license();
    }

    /** Mensajes en español (el idioma de la aplicación sigue en 'en' y no hay carpeta lang). */
    public static function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'required_with' => 'El campo :attribute es obligatorio cuando se indica el número de licencia.',
            'string' => 'El campo :attribute debe ser texto.',
            'max' => ['string' => 'El campo :attribute no debe superar los :max caracteres.'],
            'unique' => 'El valor de :attribute ya está registrado.',
            'email' => 'El correo electrónico no es válido.',
            'date' => 'El campo :attribute no es una fecha válida.',
            'in' => 'El campo :attribute no es válido (use: activo, inactivo o suspendido).',
            'boolean' => 'El campo :attribute no es válido.',
        ];
    }

    public static function attributes(): array
    {
        return [
            'ci' => 'CI',
            'name' => 'nombres',
            'first_surname' => 'apellido paterno',
            'second_surname' => 'apellido materno',
            'phone' => 'teléfono',
            'email' => 'correo',
            'birth_date' => 'fecha de nacimiento',
            'affiliation_date' => 'fecha de afiliación',
            'status' => 'estado',
            'license_number' => 'número de licencia',
            'expiration_date' => 'vencimiento de licencia',
            'plate' => 'placa',
            'brand' => 'marca',
            'model' => 'modelo',
            'ruat' => 'RUAT',
        ];
    }
}
