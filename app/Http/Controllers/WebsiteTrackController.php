<?php

namespace App\Http\Controllers;

use App\Models\WebsiteEvent;
use App\Services\VisitTracker;
use App\Support\TenantHost;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Receives the "someone tapped call / WhatsApp / directions" notes the public pages send. */
class WebsiteTrackController extends Controller
{
    public function __invoke(Request $request, VisitTracker $tracker): Response
    {
        $data = $request->validate(['type' => ['required', 'in:'.implode(',', array_keys(WebsiteEvent::TYPES))], 'label' => ['nullable', 'string', 'max:120'], 'path' => ['nullable', 'string']]);

        // not a path on this site (or absurdly long): ignore it quietly, like a note nobody asked for
        if (isset($data['path']) && (! str_starts_with($data['path'], '/') || mb_strlen($data['path']) > 300)) {
            return response()->noContent();
        }

        $org = app(TenantHost::class)->organization();
        if (! $request->user() && $org !== null) {
            $tracker->event($request, $org->id, $data['type'], $data['label'] ?? null, $data['path'] ?? null);
        }

        return response()->noContent();
    }
}
