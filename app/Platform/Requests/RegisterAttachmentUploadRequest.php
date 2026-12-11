<?php

declare(strict_types=1);

namespace App\Platform\Requests;

use App\Platform\Enums\AttachmentKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class RegisterAttachmentUploadRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'uploadId' => ['required', 'integer'],
            'kind' => ['required', new Enum(AttachmentKind::class)],
        ];
    }
}
