<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAccountProfileRequest extends FormRequest
{
    public function rules(): array
    {
        $emailChanged = $this->has('email') && $this->input('email') !== $this->user()->email;

        return [
            'current_password' => $emailChanged ? ['required', 'string', 'current_password'] : ['exclude'],
            'name' => ['required', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:160', Rule::unique('users', 'email')->ignore($this->user()->id)],
            'birthday' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return ['current_password.*' => __('ui.current_password_for_email')];
    }
}
