<?php

namespace App\Http\Controllers\Rkap;

use App\Http\Controllers\Controller;
use App\Queries\Rkap\RkapDashboardQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RkapDashboardController extends Controller
{
    public function __invoke(Request $request, RkapDashboardQuery $query): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        return Inertia::render('Rkap/Dashboard', $query->execute($user));
    }
}
