<?php

namespace App\Http\Controllers;

// The public landing page: the app's name and the way in. It reads nothing from the database of its
// own (the name comes from Setting::appName() in the view), so it stays up when everything else is slow.
// A module with something public to show passes it to the view from here.
class WelcomeController extends Controller
{
    public function __invoke()
    {
        return view('welcome');
    }
}
