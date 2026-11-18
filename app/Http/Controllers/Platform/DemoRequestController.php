<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\DemoRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** The platform owner's list of demo requests from the product website. */
class DemoRequestController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('platform'), 403);

        return view('platform.demo-requests.index', [
            'requests' => DemoRequest::query()->latest('id')->paginate(25),
        ]);
    }
}
