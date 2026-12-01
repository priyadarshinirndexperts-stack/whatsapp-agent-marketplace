@if ($embeddedSignupEnabled)
    <div
        x-data="{
            busy: false,
            error: null,
            wabaId: null,
            phoneNumberId: null,
            launchSignup() {
                this.error = null;
                this.wabaId = null;
                this.phoneNumberId = null;
                this.busy = true;

                const onMessage = (event) => {
                    if (event.origin !== 'https://www.facebook.com' && event.origin !== 'https://web.facebook.com') {
                        return;
                    }
                    try {
                        const data = typeof event.data === 'string' ? JSON.parse(event.data) : event.data;
                        if (data && data.type === 'WA_EMBEDDED_SIGNUP' && data.event === 'FINISH') {
                            this.wabaId = data.data?.waba_id || null;
                            this.phoneNumberId = data.data?.phone_number_id || null;
                        }
                    } catch (e) {}
                };
                window.addEventListener('message', onMessage);

                const startLogin = () => {
                    window.FB.init({
                        appId: @js($metaAppId),
                        autoLogAppEvents: true,
                        xfbml: false,
                        version: @js($graphApiVersion)
                    });

                    window.FB.login((response) => {
                        window.removeEventListener('message', onMessage);
                        const code = response?.authResponse?.code;
                        if (code && this.wabaId && this.phoneNumberId) {
                            $wire.{{ $embeddedAction }}(code, this.wabaId, this.phoneNumberId).finally(() => { this.busy = false; });
                        } else {
                            this.busy = false;
                            this.error = 'Meta signup cancelled or missing WhatsApp number selection.';
                        }
                    }, {
                        config_id: @js($embeddedSignupConfigId),
                        response_type: 'code',
                        override_default_response_type: true,
                        extras: { setup: {}, featureType: '', sessionInfoVersion: '3' }
                    });
                };

                if (window.FB) {
                    startLogin();
                } else {
                    window.fbAsyncInit = startLogin;
                    const script = document.createElement('script');
                    script.src = 'https://connect.facebook.net/en_US/sdk.js';
                    script.async = true;
                    script.defer = true;
                    document.body.appendChild(script);
                }
            }
        }"
    >
        <button
            type="button"
            @click="launchSignup()"
            :disabled="busy"
            class="{{ $buttonClass }}"
        >
            <span x-show="!busy">Connect with Meta</span>
            <span x-show="busy" style="display: none;">Connecting...</span>
        </button>
        <p x-show="error" x-text="error" style="display: none;" class="mt-2 text-xs text-rose-700"></p>
    </div>
@else
    <button
        type="button"
        wire:click="{{ $fallbackAction }}"
        wire:loading.attr="disabled"
        class="{{ $buttonClass }}"
    >
        <span wire:loading.remove wire:target="{{ $fallbackAction }}">Connect with Meta</span>
        <span wire:loading wire:target="{{ $fallbackAction }}">Connecting...</span>
    </button>
@endif
