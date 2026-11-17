<?php

namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * One error shape for the whole API: {"message": "...", "errors": {field: [..]}} (errors only for 422), with the right
 * status (401, 402, 403, 404, 405, 422, 429, 500). Messages never carry class names, model names, SQL or stack traces.
 */
class ApiExceptionRenderer
{
    public static function handles(Request $request): bool
    {
        return $request->is('api/*');
    }

    public static function render(Throwable $e, Request $request): ?JsonResponse
    {
        if ($e instanceof ValidationException) {
            return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
        }
        if ($e instanceof AuthenticationException) {
            return response()->json(['message' => 'Unauthenticated.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }
        if ($e instanceof AuthorizationException || $e instanceof UnauthorizedException) {
            return response()->json(['message' => 'You do not have permission to do that.'], 403);
        }
        if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
            return response()->json(['message' => 'Not found.'], 404);
        }
        if ($e instanceof MethodNotAllowedHttpException) {
            return response()->json(['message' => 'Method not allowed.'], 405, $e->getHeaders());
        }
        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $message = $e->getMessage() !== '' && $status < 500 ? $e->getMessage() : ($status === 429 ? 'Too many requests. Slow down and try again shortly.' : 'Server error.');
            if ($status === 429) {
                $message = 'Too many requests. Slow down and try again shortly.';
            }
            if ($status === 403 && $e->getMessage() === 'This action is unauthorized.') {
                $message = 'You do not have permission to do that.';
            }

            return response()->json(['message' => $message], $status, $e->getHeaders());
        }

        // Anything else is our bug: with APP_DEBUG on, let Laravel show it; otherwise say nothing about it.
        return config('app.debug') ? null : response()->json(['message' => 'Server error.'], 500);
    }
}
