<?php

namespace App\Core;

/**
 * ValidationException
 * Thrown when incoming request data fails Schema or Validator validation.
 * Conforms to RFC 7807 (Problem Details for HTTP APIs) with HTTP 422 Unprocessable Entity.
 */
class ValidationException extends \RuntimeException
{
    protected array $errors = [];

    public function __construct(string $message = "Validation failed: The provided payload is invalid.", array $errors = [])
    {
        parent::__construct($message, 422);
        $this->errors = $errors;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getFirstError(): string
    {
        foreach ($this->errors as $field => $messages) {
            if (is_array($messages) && !empty($messages)) {
                return (string)$messages[0];
            } elseif (is_string($messages)) {
                return $messages;
            }
        }
        return $this->getMessage();
    }
}
