@php
    $composerConfigured = $composerConfigured ?? false;
@endphp

<section
    class="composer-hero"
    id="composer-assistant"
    data-ask-url="{{ route('assistant.store') }}"
    data-open-url="{{ route('assistant.open') }}"
    data-segment-url="{{ route('assistant.segment') }}"
    data-members-url="{{ route('segments.members') }}"
    data-configured="{{ $composerConfigured ? '1' : '0' }}"
>
    <p class="composer-kicker">Composer</p>
    <h1>What should we send?</h1>
    <p class="lede composer-lede">Ask for a push, a Resend email, or an audience from the local database — or a OneSignal segment for push-only rules.</p>

    <form id="composer-form" class="composer-form" autocomplete="off">
        @csrf
        <div class="composer-bar">
            <label class="visually-hidden" for="composer-input">Ask the composer</label>
            <input
                id="composer-input"
                name="message"
                type="text"
                maxlength="4000"
                placeholder="e.g. Create a segment of UK subscribers"
                {{ $composerConfigured ? 'autofocus' : 'disabled' }}
            >
            <button class="btn primary" type="submit" id="composer-submit" @disabled(! $composerConfigured)>Ask</button>
        </div>
    </form>

    @if (! $composerConfigured)
        <p class="hint">Add <code>ANTHROPIC_API_KEY</code> to <code>.env</code> to turn the composer on.</p>
    @else
        <div class="composer-suggestions" id="composer-suggestions">
            <button type="button" data-prompt="Create a Twosignal audience of UK subscribers we can email with Resend">Create a UK subscribers audience</button>
            <button type="button" data-prompt="Write a push to subscribers that 50 credits just landed in their account">Push credits to subscribers</button>
            <button type="button" data-prompt="Write an email to subscribers with their credits statement and how to earn more">Email a credits statement</button>
            <button type="button" data-prompt="How do I send a push to iOS users only?">How do I target iOS?</button>
            <button type="button" data-prompt="Create a push for iOS users who joined in the last 36 hours">Push new iOS users</button>
            <button type="button" data-prompt="Write a deal-drop email to subscribers about a new LEGO discount">Deal-drop email</button>
        </div>
    @endif

    <div id="composer-thread" class="composer-thread" hidden></div>
</section>
