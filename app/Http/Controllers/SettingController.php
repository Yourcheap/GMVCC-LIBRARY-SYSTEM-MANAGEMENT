<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingController extends Controller
{
    /**
     * Default settings for GMVCC–Tinambac Library.
     */
    private function defaultSettings(): array
    {
        return [
            'theme' => 'light',
            'accent_color' => '#0B4F8A',
            'accent_preset' => 'gmvcc',
            'layout_density' => 'comfortable',

            'library_name' => 'GMVCC–Tinambac Library',
            'library_subtitle' => 'Learning and Discovery',
            'institution_name' =>
                'Governor Mariano E. Villafuerte Community College–Tinambac',
            'library_email' => '',
            'library_contact' => '',
            'library_address' => '',

            'max_active_books' => '5',
            'borrowing_days' => '7',
            'max_renewals' => '2',
            'renewal_days' => '7',
            'fine_per_day' => '5',
            'community_service_hours_per_day' => '1',

            'visitor_logging_enabled' => '1',
            'activity_logging_enabled' => '1',
            'announcements_enabled' => '1',
            'email_notifications_enabled' => '0',
            'automatic_overdue_enabled' => '1',

            'landing_wallpaper' => '',
        ];
    }

    /**
     * Display settings.
     */
    public function index(): View
    {
        foreach ($this->defaultSettings() as $key => $value) {
            Setting::query()->firstOrCreate(
                ['key' => $key],
                ['value' => $value]
            );
        }

        $settings = Setting::query()
            ->pluck('value', 'key')
            ->all();

        return view('settings.index', compact('settings'));
    }

    /**
     * Save settings submitted by the existing Blade form.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            // Appearance
            'theme' => [
                'required',
                Rule::in(['light', 'dark', 'system']),
            ],

            'accent_preset' => [
                'required',
                Rule::in([
                    'gmvcc',
                    'blue',
                    'green',
                    'purple',
                    'orange',
                    'red',
                ]),
            ],

            'accent_color' => [
                'required',
                'regex:/^#[0-9A-Fa-f]{6}$/',
            ],

            'layout_density' => [
                'required',
                Rule::in(['comfortable', 'compact']),
            ],

            // Library information
            'library_name' => ['required', 'string', 'max:255'],
            'library_subtitle' => ['nullable', 'string', 'max:255'],
            'institution_name' => ['nullable', 'string', 'max:255'],
            'library_email' => ['nullable', 'email', 'max:255'],
            'library_contact' => ['nullable', 'string', 'max:50'],
            'library_address' => ['nullable', 'string', 'max:1000'],

            // Borrowing rules
            'max_active_books' => ['required', 'integer', 'min:1', 'max:100'],
            'borrowing_days' => ['required', 'integer', 'min:1', 'max:365'],
            'max_renewals' => ['required', 'integer', 'min:0', 'max:100'],
            'renewal_days' => ['required', 'integer', 'min:1', 'max:365'],
            'fine_per_day' => ['required', 'numeric', 'min:0', 'max:100000'],
            'community_service_hours_per_day' => [
                'required',
                'numeric',
                'min:0',
                'max:24',
            ],

            // Optional wallpaper upload
            'landing_wallpaper' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ], [
            'accent_color.regex' =>
                'Please choose a valid six-digit hexadecimal color.',
            'landing_wallpaper.mimes' =>
                'The wallpaper must be a JPG, JPEG, PNG, or WEBP image.',
            'landing_wallpaper.max' =>
                'The wallpaper must not exceed 5 MB.',
        ]);

        /*
         * Save the checkbox values explicitly.
         *
         * Browsers do not submit unchecked checkboxes, so missing
         * checkbox fields must be saved as 0.
         */
        $featureKeys = [
            'visitor_logging_enabled',
            'activity_logging_enabled',
            'announcements_enabled',
            'email_notifications_enabled',
            'automatic_overdue_enabled',
        ];

        $values = [];

        foreach ($this->defaultSettings() as $key => $defaultValue) {
            if (in_array($key, $featureKeys, true)) {
                $values[$key] = $request->boolean($key) ? '1' : '0';
                continue;
            }

            if ($key === 'landing_wallpaper') {
                continue;
            }

            if (array_key_exists($key, $validated)) {
                $value = $validated[$key];

                $values[$key] = $value === null
                    ? ''
                    : trim((string) $value);
            }
        }

        /*
         * Store an uploaded wallpaper on Laravel's public disk.
         * The database stores a path that the Blade page can display.
         */
        $newWallpaperPath = null;

        if ($request->hasFile('landing_wallpaper')) {
            $newWallpaperPath = $request->file('landing_wallpaper')
                ->store('landing-wallpapers', 'public');

            if (!$newWallpaperPath) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'landing_wallpaper' =>
                            'The wallpaper could not be uploaded. Please try again.',
                    ]);
            }

            $values['landing_wallpaper'] =
                'storage/' . $newWallpaperPath;
        }

        try {
            DB::transaction(function () use ($values) {
                foreach ($values as $key => $value) {
                    Setting::query()->updateOrCreate(
                        ['key' => $key],
                        ['value' => $value]
                    );
                }
            });
        } catch (\Throwable $exception) {
            // Remove the newly uploaded file if saving the database fails.
            if ($newWallpaperPath) {
                Storage::disk('public')->delete($newWallpaperPath);
            }

            report($exception);

            return back()
                ->withInput()
                ->withErrors([
                    'settings' =>
                        'Settings could not be saved. Please check the application logs and try again.',
                ]);
        }

        return redirect()
            ->route('settings.index')
            ->with('success', 'Settings saved successfully.');
    }
}
