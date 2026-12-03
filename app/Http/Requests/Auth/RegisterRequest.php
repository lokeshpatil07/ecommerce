<?php

namespace App\Http\Requests\Auth;

use App\Support\OrderAccessHelper;
use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];
        if ($this->has('email')) {
            $data['email'] = OrderAccessHelper::normalizeEmail($this->input('email'));
        }
        if ($this->has('phone') && $this->input('phone') !== null) {
            $cleanPhone = preg_replace('/[^\d+]/', '', (string) $this->input('phone'));
            $data['phone'] = $cleanPhone !== '' ? $cleanPhone : null;
        }
        if ($this->has('name')) {
            $data['name'] = trim((string) $this->input('name'));
        }
        $this->merge($data);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:128'],
            'phone' => ['nullable', 'string', 'min:10', 'max:20', 'regex:/^\+?[0-9]{10,15}$/'],
        ];
    }
}
