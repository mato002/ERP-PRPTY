<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            // Keep the final uploaded image below common PHP upload_max_filesize defaults.
            'profile_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1800'],
            'remove_profile_photo' => ['nullable', 'boolean'],
            'ui_font_family' => ['required', 'string', Rule::in(['roboto_condensed', 'inter', 'open_sans', 'plus_jakarta_sans', 'ibm_plex_sans', 'dm_sans', 'lato', 'jetbrains_mono', 'system'])],
        ];
    }

    public function messages(): array
    {
        return [
            'profile_photo.uploaded' => 'The profile image upload did not complete. Try again with an image up to 5 MB.',
            'profile_photo.max' => 'The optimized profile image must be smaller than 1.8 MB. Choose a smaller image and try again.',
            'profile_photo.image' => 'Choose a valid JPG, PNG, or WEBP image.',
            'profile_photo.mimes' => 'Choose a JPG, PNG, or WEBP image.',
        ];
    }
}
