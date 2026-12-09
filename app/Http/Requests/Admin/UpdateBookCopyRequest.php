<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBookCopyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    public function rules(): array
    {
        return [
            'status' => 'required|in:available,damaged,lost',
        ];
    }

    public function messages(): array
    {
        return [
            'status.in' => 'Status dipinjam atau dipesan hanya dapat diubah melalui transaksi peminjaman.',
        ];
    }
}
