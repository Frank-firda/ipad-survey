<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

class SafeQueryExceptionLog
{
    /**
     * Log a query failure without SQL, bindings, exception messages, or pairing codes.
     */
    public static function error(string $message, QueryException $exception, string $action, ?int $instanceId = null): void
    {
        $context = [
            'action' => $action,
            'exception_class' => $exception::class,
            'sqlstate' => $exception->errorInfo[0] ?? (string) $exception->getCode(),
            'error_code' => $exception->errorInfo[1] ?? null,
        ];

        if ($instanceId !== null) {
            $context['ipad_instance_id'] = $instanceId;
        }

        Log::error($message, $context);
    }
}
