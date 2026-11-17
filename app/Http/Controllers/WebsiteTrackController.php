<?php

namespace App\Http\Controllers;

use App\Models\WebsiteEvent;
use App\Services\VisitTracker;
use App\Services\WebsiteContent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Receives the "someone tapped call / WhatsApp / directions" notes the public pages send. */
class WebsiteTrackController extends Controller
{
    public function __invoke(Request $request, VisitTracker $tracker): Response
    {
        $data = $request->validate(['type' => ['required', 'in:'.implode(',', array_keys(WebsiteEvent::TYPES))], 'label' => ['nullable', 'string', 'max:120'], 'path' => ['nullable', 'string', 'max:300']]);

        if (! $request->user()) {
            $tracker->event($request, (new WebsiteContent)->organizationId(), $data['type'], $data['label'] ?? null, $data['path'] ?? null);
        }

        return response()->noContent();
    }
}
