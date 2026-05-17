<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreRecordingRequest extends FormRequest
{
    /**
     * Auth is handled by the Sanctum middleware on the route; we just
     * need to be present here. Per-user limits (e.g. plan tier) would
     * go in this method once billing is in.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'recording' => [
                'required',
                'file',
                'max:512000', // 500 MB
                Rule::in([   // mime types we know ffmpeg can handle reliably
                    'video/mp4',
                    'video/webm',
                    'video/quicktime',
                ]),
            ],
            'name'        => ['nullable', 'string', 'max:160'],
            'auto_parse'  => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'recording.max' => 'Recordings must be under 500 MB. Trim it or split it before uploading.',
            'recording.in'  => 'Only MP4, WebM, and MOV are supported right now.',
        ];
    }
}
