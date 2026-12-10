<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

#[AsMonologProcessor]
final class SensitiveTokenLogProcessor implements ProcessorInterface
{
    private const REDACTED = '[REDACTED]';

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: $this->redactString($record->message),
            context: $this->redactArray($record->context),
            extra: $this->redactArray($record->extra),
        );
    }

    /** @param array<mixed> $values @return array<mixed> */
    private function redactArray(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match('/(?:^|_)(?:token|secret)(?:_|$)/i', $key) === 1) {
                $values[$key] = self::REDACTED;
            } elseif (is_array($value)) {
                $values[$key] = $this->redactArray($value);
            } elseif (is_string($value)) {
                $values[$key] = $this->redactString($value);
            }
        }

        return $values;
    }

    private function redactString(string $value): string
    {
        return preg_replace(
            '#(/(?:inscription/confirmation|mot-de-passe/reinitialiser|demande/cartes-donnees/remise)/)[a-f0-9]{64}#i',
            '$1'.self::REDACTED,
            $value,
        ) ?? $value;
    }
}
