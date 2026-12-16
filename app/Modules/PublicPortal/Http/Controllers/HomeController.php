<?php

namespace App\Modules\PublicPortal\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        return view('public-portal::home.index');
    }
}
