<?php

declare(strict_types=1);

namespace App\Application\Notification;

final class MailErrorSanitizer
{
    public function sanitize(\Throwable|string $error): string
    {
        $message = $error instanceof \Throwable ? $error->getMessage() : $error;
        $message = preg_replace('#([a-z][a-z0-9+.-]*://)([^/@\s:]+)(?::[^@/\s]*)?@#i', '$1***:***@', $message) ?? $message;
        $message = preg_replace('/(password|secret|token|apikey|api_key)\s*[=:]\s*[^\s,;]+/i', '$1=***', $message) ?? $message;
        $message = preg_replace('/[\r\n\t]+/', ' ', $message) ?? $message;

        return mb_substr(trim($message), 0, 800);
    }
}
