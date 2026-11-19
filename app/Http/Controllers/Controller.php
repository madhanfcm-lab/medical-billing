<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    use AuthorizesRequests;

    /**
     * Back to the page a form was on. Without a Referer header Laravel falls back to the session's previous URL, which for a clinic
     * named in the path (yourapp.com/harya) was recorded without the name: go to $fallbackRoute instead (generated under the name).
     */
    protected function backOr(\Illuminate\Http\Request $request, string $fallbackRoute): \Illuminate\Http\RedirectResponse
    {
        $referer = (string) $request->headers->get('referer');
        if ($referer !== '' && parse_url($referer, PHP_URL_HOST) === $request->getHost()) {
            return redirect()->to($referer);
        }

        return redirect()->route($fallbackRoute);
    }
}
