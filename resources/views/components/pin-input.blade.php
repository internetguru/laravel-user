@props([
    'name' => 'pin',
    'length' => \InternetGuru\LaravelUser\Models\PinLogin::PIN_LENGTH,
    'prefix' => 'IG-',
])

<div class="pin-input" x-data="pinInput({{ $length }})" x-init="init()">
    <span class="pin-input-prefix">{{ $prefix }}</span>
    <div class="pin-input-boxes">
        @for ($i = 0; $i < $length; $i++)
            @if ($i > 0 && $i % 4 === 0)
                <span class="pin-input-prefix" aria-hidden="true">-</span>
            @endif
            <input
                type="text"
                inputmode="numeric"
                maxlength="1"
                x-ref="pin{{ $i }}"
                x-model="digits[{{ $i }}]"
                x-on:input="handleInput($event, {{ $i }})"
                x-on:keydown="handleKeydown($event, {{ $i }})"
                x-on:paste.prevent="handlePaste($event)"
                x-on:focus="$event.target.select()"
                class="pin-input-box"
                autocomplete="off"
                aria-label="@lang('ig-user::pin_login.pin_digit', ['pos' => $i + 1, 'total' => $length])"
            />
        @endfor
    </div>
    <input type="hidden" name="{{ $name }}" x-bind:value="fullPin" />
</div>

<script>
    function pinInput(length) {
        return {
            digits: Array(length).fill(''),
            length: length,
            submitted: false,
            get fullPin() {
                return this.digits.join('');
            },
            get isComplete() {
                return this.digits.every((d) => /^\d$/.test(d));
            },
            init() {
                setTimeout(() => this.$refs.pin0?.focus(), 50);
            },
            // Auto-submit once all digits are filled; the button remains for special cases.
            submitIfComplete() {
                if (this.submitted || !this.isComplete) {
                    return;
                }
                const form = this.$root.closest('form');
                if (!form) {
                    return;
                }
                this.submitted = true;
                // Wait for Alpine to flush the bound hidden input value before submitting.
                this.$nextTick(() => {
                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit();
                    } else {
                        form.submit();
                    }
                });
            },
            handleInput(event, index) {
                const value = event.target.value;
                // Only allow digits
                if (!/^\d$/.test(value)) {
                    this.digits[index] = '';
                    return;
                }
                this.digits[index] = value;
                // Move to next input
                if (index < this.length - 1) {
                    this.$refs['pin' + (index + 1)]?.focus();
                }
                this.submitIfComplete();
            },
            handleKeydown(event, index) {
                if (event.key === 'Backspace') {
                    if (this.digits[index] === '' && index > 0) {
                        // Move to previous input and clear it
                        this.$refs['pin' + (index - 1)]?.focus();
                        this.digits[index - 1] = '';
                        event.preventDefault();
                    } else {
                        this.digits[index] = '';
                    }
                } else if (event.key === 'ArrowLeft' && index > 0) {
                    this.$refs['pin' + (index - 1)]?.focus();
                    event.preventDefault();
                } else if (event.key === 'ArrowRight' && index < this.length - 1) {
                    this.$refs['pin' + (index + 1)]?.focus();
                    event.preventDefault();
                } else if (event.key === 'Delete') {
                    this.digits[index] = '';
                }
            },
            handlePaste(event) {
                const pasted = (event.clipboardData || window.clipboardData).getData('text');
                // Strip non-digits (handles "IG-1234-5678", "IG-12345678", "12345678", etc.)
                const digits = pasted.replace(/\D/g, '').slice(0, this.length);
                for (let i = 0; i < this.length; i++) {
                    this.digits[i] = digits[i] || '';
                }
                // Focus last filled or last box
                const focusIndex = Math.min(digits.length, this.length - 1);
                this.$refs['pin' + focusIndex]?.focus();
                this.submitIfComplete();
            },
        };
    }
</script>
