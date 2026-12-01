<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile page.
     */
    public function edit(Request $request): View
    {
        $user = $request->user();

        $user->loadMissing('student');

        return view('profile.edit', [
            'user' => $user,
        ]);
    }

    /**
     * Update the user's profile.
     */
    public function update(
        ProfileUpdateRequest $request
    ): RedirectResponse {
        $user = $request->user();

        $validated = $request->validated();

        /*
        |--------------------------------------------------------------------------
        | NAME
        |--------------------------------------------------------------------------
        |
        | The database does not have a "name" column.
        | The profile form uses one full-name field, so split it into
        | first_name and last_name.
        |
        */

        $fullName = trim(
            (string) ($validated['name'] ?? '')
        );

        if ($fullName !== '') {
            $nameParts = preg_split(
                '/\s+/',
                $fullName,
                -1,
                PREG_SPLIT_NO_EMPTY
            );

            $user->first_name = $nameParts[0] ?? '';

            if (count($nameParts) > 1) {
                $user->last_name = implode(
                    ' ',
                    array_slice($nameParts, 1)
                );
            } else {
                $user->last_name = '';
            }
        }

        /*
        |--------------------------------------------------------------------------
        | EMAIL
        |--------------------------------------------------------------------------
        */

        if (array_key_exists('email', $validated)) {
            $newEmail = trim(
                (string) $validated['email']
            );

            if ($user->email !== $newEmail) {
                $user->email = $newEmail;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | PROFILE PHOTO
        |--------------------------------------------------------------------------
        */

        if ($request->hasFile('avatar')) {

            /*
             * Delete the previous uploaded avatar.
             */
            $this->deleteAvatar($user->avatar);

            /*
             * Store the new avatar.
             */
            $avatarPath = $request
                ->file('avatar')
                ->store(
                    'avatars',
                    'public'
                );

            $user->avatar = $avatarPath;
        }

        /*
        |--------------------------------------------------------------------------
        | REMOVE PROFILE PHOTO
        |--------------------------------------------------------------------------
        */

        if (
            $request->boolean('remove_avatar')
            && !$request->hasFile('avatar')
        ) {
            $this->deleteAvatar($user->avatar);

            $user->avatar = null;
        }

        /*
        |--------------------------------------------------------------------------
        | PASSWORD
        |--------------------------------------------------------------------------
        */

        if (
            !empty($validated['password'])
        ) {
            /*
             * ProfileUpdateRequest already verifies
             * the current password.
             */

            $user->password_hash = Hash::make(
                $validated['password']
            );
        }

        /*
        |--------------------------------------------------------------------------
        | SAVE
        |--------------------------------------------------------------------------
        */

        $user->save();

        /*
        |--------------------------------------------------------------------------
        | REFRESH AUTHENTICATED USER
        |--------------------------------------------------------------------------
        |
        | This makes sure the updated name/photo is immediately
        | available to the layout and other pages.
        |
        */

        $user->refresh();

        Auth::setUser($user);

        return Redirect::route(
            'profile.edit'
        )->with(
            'success',
            'Your profile has been updated successfully.'
        );
    }

    /**
     * Delete the user's account.
     */
    public function destroy(
        Request $request
    ): RedirectResponse {
        /*
        |--------------------------------------------------------------------------
        | CURRENT PASSWORD
        |--------------------------------------------------------------------------
        */

        $request->validateWithBag(
            'userDeletion',
            [
                'password' => [
                    'required',
                    'current_password',
                ],
            ]
        );

        $user = $request->user();

        /*
        |--------------------------------------------------------------------------
        | DELETE AVATAR
        |--------------------------------------------------------------------------
        */

        $this->deleteAvatar(
            $user->avatar
        );

        /*
        |--------------------------------------------------------------------------
        | LOG OUT
        |--------------------------------------------------------------------------
        */

        Auth::logout();

        /*
        |--------------------------------------------------------------------------
        | DELETE USER
        |--------------------------------------------------------------------------
        */

        $user->delete();

        /*
        |--------------------------------------------------------------------------
        | INVALIDATE SESSION
        |--------------------------------------------------------------------------
        */

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    /**
     * Delete a locally stored avatar safely.
     */
    private function deleteAvatar(
        ?string $avatar
    ): void {
        if (empty($avatar)) {
            return;
        }

        $avatarPath = ltrim(
            $avatar,
            '/'
        );

        /*
        * Do not attempt to delete external URLs.
        */
        if (
            str_starts_with(
                $avatarPath,
                'http://'
            )
            ||
            str_starts_with(
                $avatarPath,
                'https://'
            )
        ) {
            return;
        }

        Storage::disk('public')->delete(
            $avatarPath
        );
    }
}