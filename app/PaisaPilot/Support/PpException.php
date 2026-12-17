<?php

namespace App\PaisaPilot\Support;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Every expected failure of the module. It renders itself, so the clinic's API error renderer is never involved. */
class PpException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $error,
        string $message = '',
        public readonly array $details = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message !== '' ? $message : str_replace('_', ' ', ucfirst($error)).'.');
    }

    public static function invalid(array $fields): self
    {
        return new self(422, 'validation_failed', 'Some fields are not valid.', $fields);
    }

    public function report(): void {}   // expected outcomes are not log entries

    public function render(): JsonResponse
    {
        return response()->json(['error' => [
            'code' => $this->error, 'message' => $this->getMessage(), 'details' => (object) $this->details,
        ]], $this->status, $this->headers + ['Cache-Control' => 'no-store, private']);
    }
}
