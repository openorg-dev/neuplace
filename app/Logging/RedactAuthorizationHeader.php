<?php

declare(strict_types=1);

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\LogRecord;

class RedactAuthorizationHeader
{
    private const REDACTED = '[REDACTED]';

    public function __invoke(Logger $logger): void
    {
        foreach ($logger->getHandlers() as $handler) {
            if (method_exists($handler, 'pushProcessor')) {
                $handler->pushProcessor(fn (LogRecord $record): LogRecord => $this->redactRecord($record));
            }
        }
    }

    private function redactRecord(LogRecord $record): LogRecord
    {
        return $record->with(
            message: $this->redactString($record->message),
            context: $this->redactArray($record->context),
            extra: $this->redactArray($record->extra),
        );
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function redactArray(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && strtolower($key) === 'authorization') {
                $result[$key] = self::REDACTED;

                continue;
            }

            if (is_array($value)) {
                $result[$key] = $this->redactArray($value);
            } elseif (is_string($value)) {
                $result[$key] = $this->redactString($value);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    private function redactString(string $value): string
    {
        $value = (string) preg_replace(
            '/(Authorization\s*:\s*Bearer\s+)[^\s"\'\r\n]+/i',
            '$1'.self::REDACTED,
            $value,
        );

        $value = (string) preg_replace(
            '/\bBearer\s+np_mcp_[A-Za-z0-9]+/i',
            'Bearer '.self::REDACTED,
            $value,
        );

        return (string) preg_replace(
            '/\bnp_mcp_[A-Za-z0-9]{10,}/',
            self::REDACTED,
            $value,
        );
    }
}
