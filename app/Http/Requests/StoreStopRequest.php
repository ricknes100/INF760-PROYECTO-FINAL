<?php

namespace App\Http\Requests;

use App\Support\StopRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreStopRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('stops.create');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => StopRules::normalizeName($this->input('name'))]);
    }

    public function rules(): array
    {
        return StopRules::rules();
    }

    public function messages(): array
    {
        return StopRules::messages();
    }
}
