<?php

namespace App\Http\Requests;

use App\Models\Setting;
use Illuminate\Foundation\Http\FormRequest;

class UploadChunkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('upload cvs');
    }

    public function rules(): array
    {
        $chunk = config('cv.chunk_bytes');
        $max = max(Setting::limit('max_zip_mb'), Setting::limit('max_cv_mb')) * 1048576;

        return [
            'upload_id' => 'required|uuid',
            'name' => 'required|string|max:500',
            'size' => "required|integer|min:1|max:$max",
            'index' => 'required|integer|min:0|lt:total',
            'total' => 'required|integer|min:1|max:'.(int) ceil($max / $chunk),
            'chunk' => 'required|file|max:'.($chunk / 1024),
        ];
    }

    public function messages(): array
    {
        return ['size.min' => 'This file is empty.', 'size.max' => 'This file is larger than the upload limit.'];
    }
}
