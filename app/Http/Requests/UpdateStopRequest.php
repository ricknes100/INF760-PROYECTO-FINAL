<?php

namespace App\Http\Requests;

use App\Support\StopRules;

class UpdateStopRequest extends StoreStopRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('stops.edit');
    }

    public function rules(): array
    {
        return StopRules::rules($this->route('stop'));
    }
}
