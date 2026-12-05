<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name'                  => ['required', 'string', 'max:255'],
            'email'                 => ['required', 'email:rfc,dns', 'max:255', 'unique:users,email'],
            'phone'                 => ['nullable', 'string', 'max:30'],
            'country'               => ['nullable', 'string', 'max:100'],
            'password'              => ['required', 'string', 'min:8', 'confirmed'],
            'job_location_preference' => ['nullable', 'string', 'max:100'],
        ];
    }
}
