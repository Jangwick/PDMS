<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuditContext
{
    private static ?int $userId = null;
    private static ?string $ip = null;
    private static ?string $userAgent = null;
    private static ?string $method = null;

    public static function set(Request $request): void
    {
        self::$userId = $request->user()?->id;
        self::$ip = $request->ip();
        self::$userAgent = $request->userAgent();
        self::$method = $request->method();
    }

    public static function clear(): void
    {
        self::$userId = null;
        self::$ip = null;
        self::$userAgent = null;
        self::$method = null;
    }

    public static function getUserId(): ?int
    {
        if (self::$userId !== null) {
            return self::$userId;
        }

        if (app()->bound('auth') && Auth::check()) {
            return Auth::id();
        }

        return null;
    }

    public static function getIp(): ?string
    {
        return self::$ip;
    }

    public static function getUserAgent(): ?string
    {
        return self::$userAgent;
    }

    public static function getMethod(): ?string
    {
        return self::$method;
    }
}
