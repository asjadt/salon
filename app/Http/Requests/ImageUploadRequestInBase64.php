<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ImageUploadRequestInBase64 extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'image' => [
                'required',
                'string',
                'max:3000000',
                function ($attribute, $value, $fail) {
                    if (!preg_match('/^data:image\/(jpeg|jpg|png|gif|webp);base64,/i', $value)) {
                        $fail('The ' . $attribute . ' must be a valid base64 encoded JPEG, PNG, GIF, or WEBP image.');
                        return;
                    }

                    $encoded = substr($value, strpos($value, ',') + 1);
                    $binary = base64_decode($encoded, true);
                    if ($binary === false || strlen($binary) > 2 * 1024 * 1024) {
                        $fail('The ' . $attribute . ' contains invalid base64 data or exceeds the 2MB limit.');
                        return;
                    }

                    $imageInfo = @getimagesizefromstring($binary);
                    $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
                    if ($imageInfo === false || empty($imageInfo['mime']) || !in_array($imageInfo['mime'], $allowedMimes, true)) {
                        $fail('The ' . $attribute . ' is not a valid image payload.');
                    }
                },
            ],
        ];
    }
}
