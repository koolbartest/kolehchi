<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 2 Slice 11A — the only authentication the Telegram webhook route
 * has: Telegram's own `secret_token` mechanism (set via
 * TelegramClient::setWebhook(), verified here with the header Telegram
 * sends on every delivery: X-Telegram-Bot-Api-Secret-Token). Sanctum does
 * not apply — Telegram's servers cannot send a user Bearer token.
 *
 * Fails closed: an unconfigured (empty) secret rejects every request
 * rather than silently accepting them, so a misconfigured deployment
 * cannot end up with an unauthenticated webhook.
 */
class VerifyTelegramWebhookSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('koolbar.telegram.webhook_secret');
        $provided = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        if ($expected === '' || ! hash_equals($expected, $provided)) {
            abort(403);
        }

        return $next($request);
    }
}
