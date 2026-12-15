<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreResumeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;    // Sanctum handles auth
    }

    public function rules(): array
    {
        return [
            'file' => 'required|file|mimes:pdf,doc,docx,jpeg,png,jpg,webp|max:5120', // 5MB limit
            'title' => 'nullable|string|max:120',
        ];
    }

    public function messages(): array
    {
        return [
            'file.mimes' => 'Supported formats: PDF, Word (.doc, .docx), and Images (JPG, PNG, WEBP).',
        ];
    }
}