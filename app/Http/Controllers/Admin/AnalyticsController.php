<?php

namespace App\Http\Controllers\Admin;

use App\Analytics\Dashboard;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    /** Numbers are rebuilt at most once a minute; each visit shows the latest. */
    public function __invoke(): Response
    {
        return Inertia::render('admin/Analytics', ['stats' => Dashboard::cached()]);
    }
}
