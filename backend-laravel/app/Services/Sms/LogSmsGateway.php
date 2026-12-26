<?php

namespace App\Services\Sms;

use App\Contracts\SmsGateway;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** For development and staging: nothing leaves the server. */
class LogSmsGateway implements SmsGateway
{
    public function sendPattern(string $phone, string $pattern, array $tokens): string
    {
        Log::info('SMS pattern (not sent)', ['phone' => Str::mask($phone, '*', 4, 4), 'pattern' => $pattern, 'tokens' => array_keys($tokens)]);

        return 'log-'.Str::random(8);
    }
}
