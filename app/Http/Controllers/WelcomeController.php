<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class WelcomeController extends Controller
{
    /**
     * Display the library welcome page.
     */
    public function index(): View
    {
        return view('public.landing');
    }
}