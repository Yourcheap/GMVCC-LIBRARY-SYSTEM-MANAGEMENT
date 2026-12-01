<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    /**
     * Display the activity logs for authorized library staff.
     */
    public function index(Request $request): View
    {
        // Only authorized library staff can view activity logs.
        $user = Auth::user();

        abort_unless($user, 403, 'Please log in first.');

        abort_unless(
            in_array(
                strtolower((string) $user->role),
                ['admin', 'librarian', 'assistant'],
                true
            ),
            403,
            'Only library staff can view activity logs.'
        );

        $query = ActivityLog::query();

        /*
        |--------------------------------------------------------------------------
        | Search
        |--------------------------------------------------------------------------
        */

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('action', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%");
            });
        }

        /*
        |--------------------------------------------------------------------------
        | Action filter
        |--------------------------------------------------------------------------
        */

        if ($request->filled('action')) {
            $query->where('action', $request->input('action'));
        }

        /*
        |--------------------------------------------------------------------------
        | Date filter
        |--------------------------------------------------------------------------
        */

        if ($request->filled('date')) {
            $date = $request->input('date');

            // Accept only a valid YYYY-MM-DD date.
            $validatedDate = \DateTime::createFromFormat('!Y-m-d', $date);

            if (
                $validatedDate &&
                $validatedDate->format('Y-m-d') === $date
            ) {
                $query->whereDate('created_at', $date);
            } else {
                abort(422, 'Please provide a valid date.');
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Retrieve activity logs
        |--------------------------------------------------------------------------
        */

        $logs = $query
            ->latest('created_at')
            ->paginate(30)
            ->withQueryString();

        /*
        |--------------------------------------------------------------------------
        | Available actions for the filter
        |--------------------------------------------------------------------------
        |
        | The existing activity_logs table uses an "action" column.
        | It does not need a separate "module" column.
        |
        */

        $modules = ActivityLog::query()
            ->whereNotNull('action')
            ->where('action', '!=', '')
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        /*
        |--------------------------------------------------------------------------
        | Return the activity log page
        |--------------------------------------------------------------------------
        */

        return view('activity-logs.index', compact('logs', 'modules'));
    }
}