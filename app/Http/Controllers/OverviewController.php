<?php

namespace App\Http\Controllers;

use App\Support\Overview;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OverviewController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('Overview', Overview::payload($request->user()));
    }
}
