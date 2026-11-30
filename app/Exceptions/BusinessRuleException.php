<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

class BusinessRuleException extends Exception
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'VALIDATION_ERROR',
        public readonly int $statusCode = 422,
        public readonly array $errors = [],
    ) {
        parent::__construct($message, $statusCode);
    }

    public function render(): JsonResponse
    {
        $payload = [
            'success' => false,
            'message' => $this->getMessage(),
            'error_code' => $this->errorCode,
        ];

        if (! empty($this->errors)) {
            $payload['errors'] = $this->errors;
        }

        return response()->json($payload, $this->statusCode);
    }
}
