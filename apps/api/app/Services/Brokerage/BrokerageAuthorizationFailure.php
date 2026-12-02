<?php

namespace App\Services\Brokerage;

use Illuminate\Http\Client\RequestException;
use Throwable;

class BrokerageAuthorizationFailure
{
    /**
     * SnapTrade returns 401 when a user's connection or secret is expired
     * or revoked. That will not succeed on retry.
     */
    public static function detected(Throwable $exception): bool
    {
        $current = $exception;

        while ($current !== null) {
            if (
                $current instanceof RequestException
                && $current->response->status() === 401
            ) {
                return true;
            }

            if ((int) $current->getCode() === 401) {
                return true;
            }

            if (preg_match(
                '/(?:\[401\]|`401`|\b401\s+Unauthorized\b)/',
                $current->getMessage(),
            ) === 1) {
                return true;
            }

            $current = $current->getPrevious();
        }

        return false;
    }
}
