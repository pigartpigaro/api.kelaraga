<?php

namespace App\Modules\Auth\Requests;

use App\Shared\Services\CaptchaService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:255'],
            'business_address' => ['required', 'string', 'max:500'],
            'business_phone' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:80', 'alpha_dash', 'unique:users,username'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
            'captcha_key' => ['required', 'string', 'max:100'],
            'captcha_answer' => ['required', 'string', 'max:20'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return [
            'business_name' => 'Nama usaha',
            'business_address' => 'Alamat usaha',
            'business_phone' => 'Nomor telepon',
            'name' => 'Nama pemilik',
            'username' => 'Username',
            'email' => 'Email',
            'password' => 'Password',
            'password_confirmation' => 'Konfirmasi password',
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
