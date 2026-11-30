<?php

namespace App\Services;

use RuntimeException;

/** A failed question to the IMIN bot, with the kind of failure kept for the activity log. */
class IminBotException extends RuntimeException
{
    public const TIMEOUT        = 'timeout';
    public const UNREACHABLE    = 'unreachable';
    public const REFUSED        = 'refused';
    public const BOT_ERROR      = 'bot_error';
    public const UNUSABLE       = 'unusable';
    public const NOT_CONFIGURED = 'not_configured';

    public function __construct(string $message, public readonly string $outcome = self::BOT_ERROR)
    {
        parent::__construct($message);
    }

    public static function outcomeOf(\Throwable $e): string
    {
        return $e instanceof self ? $e->outcome : self::BOT_ERROR;
    }
}
