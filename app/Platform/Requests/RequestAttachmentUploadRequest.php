<?php

declare(strict_types=1);

namespace App\Platform\Requests;

use App\Support\Attachments\AttachmentFileName;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class RequestAttachmentUploadRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'fileName' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (!AttachmentFileName::isAllowed((string) $value)) {
                        $fail('This file type cannot be attached.');
                    }
                },
            ],
            // This is the client-reported size ... actual object size is verified when the upload is registered.
            'sizeBytes' => ['required', 'integer', 'min:1', 'max:' . (int) config('attachments.max_file_size_bytes')],
        ];
    }
}
