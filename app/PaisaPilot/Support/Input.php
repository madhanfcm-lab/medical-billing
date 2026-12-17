<?php

namespace App\PaisaPilot\Support;

use Illuminate\Http\Request;

/**
 * Request bodies are read from the raw bytes on purpose: the application's global middleware trims strings and turns ""
 * into null, which would silently change stored records and passwords.
 */
class Input
{
    public static function raw(Request $request, ?int $limit = null): string
    {
        $limit ??= (int) config('paisapilot.limits.body_bytes');
        $body = (string) $request->getContent();
        if (strlen($body) > $limit) {
            throw new PpException(413, 'too_large', 'The request is too large.');
        }

        return $body;
    }

    /** The body as an object ({} and [] stay different), holding only the allowed fields. */
    public static function body(Request $request, array $allowed): object
    {
        $body = self::raw($request);
        $data = $body === '' ? (object) [] : json_decode($body);
        if (! is_object($data)) {
            throw new PpException(400, 'bad_request', 'The body must be a JSON object.');
        }
        $unknown = array_diff(array_keys(get_object_vars($data)), $allowed);
        if ($unknown) {
            throw PpException::invalid(array_fill_keys($unknown, ['This field is not accepted.']));
        }

        return $data;
    }
}
