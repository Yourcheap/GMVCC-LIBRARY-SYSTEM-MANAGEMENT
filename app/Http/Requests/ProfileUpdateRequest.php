<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Determine whether the user is authorized
     * to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Validation rules.
     */
    public function rules(): array
    {
        $user = $this->user();

        return [
            /*
            |--------------------------------------------------------------------------
            | Personal Information
            |--------------------------------------------------------------------------
            */

            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'email' => [
                'required',
                'string',
                'email',
                'max:255',

                Rule::unique('users', 'email')
                    ->ignore(
                        $user?->user_id,
                        'user_id'
                    ),
            ],

            /*
            |--------------------------------------------------------------------------
            | Profile Photo
            |--------------------------------------------------------------------------
            */

            'avatar' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
            ],

            'remove_avatar' => [
                'nullable',
                'boolean',
            ],

            /*
            |--------------------------------------------------------------------------
            | Password
            |--------------------------------------------------------------------------
            |
            | Password fields are optional.
            |
            | If the user wants to change the password:
            |
            | current_password = required
            | password         = required
            | password_confirmation = required
            |
            */

            'current_password' => [
                'nullable',
                'current_password',
            ],

            'password' => [
                'nullable',
                'string',
                'min:8',
                'confirmed',
            ],

            'password_confirmation' => [
                'nullable',
                'string',
            ],
        ];
    }

    /**
     * Prepare the request before validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'remove_avatar' => $this->boolean(
                'remove_avatar'
            ),
        ]);
    }

    /**
     * Custom validation messages.
     */
    public function messages(): array
    {
        return [

            'name.required' =>
                'Please enter your full name.',

            'name.max' =>
                'Your name cannot exceed 255 characters.',

            'email.required' =>
                'Please enter your email address.',

            'email.email' =>
                'Please enter a valid email address.',

            'email.unique' =>
                'That email address is already being used.',

            'avatar.image' =>
                'The profile photo must be a valid image.',

            'avatar.mimes' =>
                'The profile photo must be JPG, JPEG, PNG, or WebP.',

            'avatar.max' =>
                'The profile photo must not be larger than 2 MB.',

            'current_password.current_password' =>
                'The current password is incorrect.',

            'password.min' =>
                'The new password must contain at least 8 characters.',

            'password.confirmed' =>
                'The new password confirmation does not match.',
        ];
    }
}