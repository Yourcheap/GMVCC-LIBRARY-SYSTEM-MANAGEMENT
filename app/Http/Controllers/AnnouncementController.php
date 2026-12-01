<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AnnouncementController extends Controller
{
    /**
     * Public announcement list.
     *
     * Students and other users can see currently published
     * and non-expired announcements.
     */
    public function index()
    {
        $announcements = Announcement::query()
            ->where('status', 'published')
            ->where(function ($query) {
                $query
                    ->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            })
            ->where(function ($query) {
                $query
                    ->whereNull('expires_at')
                    ->orWhere('expires_at', '>=', now());
            })
            ->orderByDesc('published_at')
            ->paginate(10);

        return view(
            'announcements.public-index',
            compact('announcements')
        );
    }


    /**
     * Announcement management page.
     *
     * Admin, librarian, and assistant may manage announcements.
     */
    public function adminIndex()
    {
        $this->ensureCanManageAnnouncements();

        $announcements = Announcement::query()
            ->orderByDesc('announcement_id')
            ->paginate(15);

        return view(
            'announcements.admin-index',
            compact('announcements')
        );
    }


    /**
     * Show create announcement form.
     */
    public function create()
    {
        $this->ensureCanManageAnnouncements();

        return view('announcements.create');
    }


    /**
     * Store a new announcement.
     */
    public function store(Request $request)
    {
        $this->ensureCanManageAnnouncements();

        $validated = $request->validate([
            'title' => [
                'required',
                'string',
                'max:255',
            ],

            'content' => [
                'required',
                'string',
            ],

            'image' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],

            'priority' => [
                'required',
                'in:low,normal,high',
            ],

            'status' => [
                'required',
                'in:draft,published,archived',
            ],

            'published_at' => [
                'nullable',
                'date',
            ],

            'expires_at' => [
                'nullable',
                'date',
                'after_or_equal:published_at',
            ],
        ]);


        /*
        |--------------------------------------------------------------------------
        | Image upload
        |--------------------------------------------------------------------------
        */

        if ($request->hasFile('image')) {
            $validated['image'] = $request
                ->file('image')
                ->store('announcements', 'public');
        } else {
            $validated['image'] = null;
        }


        /*
        |--------------------------------------------------------------------------
        | Published date
        |--------------------------------------------------------------------------
        */

        if (
            $validated['status'] === 'published' &&
            empty($validated['published_at'])
        ) {
            $validated['published_at'] = now();
        }


        /*
        |--------------------------------------------------------------------------
        | Created by
        |--------------------------------------------------------------------------
        */

        $validated['created_by'] = auth()->id();


        /*
        |--------------------------------------------------------------------------
        | Create announcement
        |--------------------------------------------------------------------------
        */

        Announcement::create($validated);


        /*
        |--------------------------------------------------------------------------
        | IMPORTANT
        |--------------------------------------------------------------------------
        | The old route "announcements.manage" does not exist.
        | The correct management route is "announcements.admin-index".
        |--------------------------------------------------------------------------
        */

        return redirect()
            ->route('announcements.admin-index')
            ->with(
                'success',
                'Announcement created successfully.'
            );
    }


    /**
     * Show one announcement.
     */
    public function show(Announcement $announcement)
    {
        /*
        |--------------------------------------------------------------------------
        | Public users can view published announcements.
        | Managers can view any announcement.
        |--------------------------------------------------------------------------
        */

        if (
            $announcement->status !== 'published' &&
            ! $this->canManageAnnouncements()
        ) {
            abort(404);
        }

        return view(
            'announcements.show',
            compact('announcement')
        );
    }


    /**
     * Show edit form.
     */
    public function edit(Announcement $announcement)
    {
        $this->ensureCanManageAnnouncements();

        return view(
            'announcements.edit',
            compact('announcement')
        );
    }


    /**
     * Update announcement.
     */
    public function update(
        Request $request,
        Announcement $announcement
    ) {
        $this->ensureCanManageAnnouncements();

        $validated = $request->validate([
            'title' => [
                'required',
                'string',
                'max:255',
            ],

            'content' => [
                'required',
                'string',
            ],

            'image' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],

            'priority' => [
                'required',
                'in:low,normal,high',
            ],

            'status' => [
                'required',
                'in:draft,published,archived',
            ],

            'published_at' => [
                'nullable',
                'date',
            ],

            'expires_at' => [
                'nullable',
                'date',
                'after_or_equal:published_at',
            ],
        ]);


        /*
        |--------------------------------------------------------------------------
        | Replace image when a new one is uploaded.
        |--------------------------------------------------------------------------
        */

        if ($request->hasFile('image')) {

            if (
                ! empty($announcement->image) &&
                Storage::disk('public')->exists($announcement->image)
            ) {
                Storage::disk('public')->delete(
                    $announcement->image
                );
            }

            $validated['image'] = $request
                ->file('image')
                ->store('announcements', 'public');

        } else {
            /*
             * Keep the existing image.
             */
            $validated['image'] = $announcement->image;
        }


        /*
        |--------------------------------------------------------------------------
        | Published date
        |--------------------------------------------------------------------------
        */

        if (
            $validated['status'] === 'published' &&
            empty($validated['published_at'])
        ) {
            $validated['published_at'] =
                $announcement->published_at ?? now();
        }


        $announcement->update($validated);


        return redirect()
            ->route('announcements.admin-index')
            ->with(
                'success',
                'Announcement updated successfully.'
            );
    }


    /**
     * Delete announcement.
     */
    public function destroy(Announcement $announcement)
    {
        $this->ensureCanManageAnnouncements();


        /*
        |--------------------------------------------------------------------------
        | Delete announcement image.
        |--------------------------------------------------------------------------
        */

        if (
            ! empty($announcement->image) &&
            Storage::disk('public')->exists($announcement->image)
        ) {
            Storage::disk('public')->delete(
                $announcement->image
            );
        }


        $announcement->delete();


        return redirect()
            ->route('announcements.admin-index')
            ->with(
                'success',
                'Announcement deleted successfully.'
            );
    }


    /**
     * Check whether the current user may manage announcements.
     */
    private function canManageAnnouncements(): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return in_array(
            $user->role,
            [
                'admin',
                'librarian',
                'assistant',
            ],
            true
        );
    }


    /**
     * Require announcement management permission.
     */
    private function ensureCanManageAnnouncements(): void
    {
        if (! $this->canManageAnnouncements()) {
            abort(
                403,
                'Only authorized library staff can manage announcements.'
            );
        }
    }
}