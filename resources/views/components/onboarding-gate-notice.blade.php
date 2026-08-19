{{-- Kolehchi registration redesign Slice 5 — shared flash notice shown on
     every onboarding destination page (complete-profile, link-telegram,
     activate-telegram) when App\Http\Livewire\Concerns\RedirectsToOnboarding
     sent the user here from a blocked sensitive action. Purely informational
     — never the authorization mechanism itself (see that trait's docblock). --}}
@if (session('onboarding_gate_message'))
    <div class="rounded-lg bg-navy-surface-2 border border-gold/30 text-cream px-4 py-3 text-small mb-4">
        {{ session('onboarding_gate_message') }}
    </div>
@endif
