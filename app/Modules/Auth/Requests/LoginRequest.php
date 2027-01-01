<?php

namespace App\Modules\Auth\Requests;

use App\Shared\Services\CaptchaService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
            'captcha_key' => ['required', 'string', 'max:100'],
            'captcha_answer' => ['required', 'string', 'max:20'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return [
            'captcha_key' => 'Token CAPTCHA',
            'captcha_answer' => 'Kode CAPTCHA',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('captcha_key') || $validator->errors()->has('captcha_answer')) {
                    return;
                }

                $valid = app(CaptchaService::class)->verify(
                    (string) $this->input('captcha_key', ''),
                    (string) $this->input('captcha_answer', ''),
                );

                if (! $valid) {
                    $validator->errors()->add('captcha_answer', 'Kode CAPTCHA tidak sesuai atau sudah kedaluwarsa. Silakan muat ulang.');
                }
            },
        ];
    }
}
