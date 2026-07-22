<?php

namespace App\Http\Livewire\Profile;

use App\Http\Livewire\Concerns\BlocksDuringMaintenance;
use App\Services\Telegram\TelegramLinkService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Phase 2 Slice 11A — lets an already-authenticated user generate a
 * one-time Telegram deep link. This is the cryptographically-verified
 * counterpart to the pre-existing, self-reported telegram_username/
 * telegram_user_id fields on App\Http\Livewire\Profile\EditProfile: this
 * page never accepts a Telegram id typed by the user, it only ever
 * displays a token minted by TelegramLinkService::generateLinkToken() for
 * the current session's own actor.
 */
class LinkTelegram extends Component
{
    use BlocksDuringMaintenance;

    public ?string $linkUrl = null;

    public bool $botConfigured = true;

    public function mount(): void
    {
        $this->botConfigured = filled(config('koolbar.telegram.bot_username'));
    }

    public function generate(): void
    {
        if (! $this->botConfigured) {
            return;
        }

        $token = app(TelegramLinkService::class)->generateLinkToken(Auth::user());
        $botUsername = config('koolbar.telegram.bot_username');

        $this->linkUrl = "https://t.me/{$botUsername}?start={$token}";
    }

    public function render()
    {
        return view('livewire.profile.link-telegram')->layout('layouts.app');
    }
}
