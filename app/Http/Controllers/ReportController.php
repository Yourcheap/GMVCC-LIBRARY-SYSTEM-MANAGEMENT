<?php

namespace App\Http\Controllers;

use App\Models\Borrowing;
use App\Models\Penalty;
use App\Models\VisitorLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function borrowingReport(Request $request): View
    {
        $query = Borrowing::with(['student.user', 'book']);

        if ($request->filled('from')) {
            $query->whereDate('borrowed_at', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate('borrowed_at', '<=', $request->to);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $borrowings = $query->latest('borrowed_at')->paginate(20);

        return view('reports.borrowing', compact('borrowings'));
    }

    public function penaltyReport(): View
    {
        $penalties = Penalty::with(['student.user', 'borrowing'])
            ->latest()
            ->paginate(20);

        return view('reports.penalty', compact('penalties'));
    }

    public function visitorReport(Request $request): View
    {
        $query = VisitorLog::with(['student.user']);

        if ($request->filled('from')) {
            $query->whereDate('check_in_at', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate('check_in_at', '<=', $request->to);
        }

        $logs = $query->latest('check_in_at')->paginate(20);

        return view('reports.visitor', compact('logs'));
    }
}