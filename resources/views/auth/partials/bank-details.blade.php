{{-- Council bank account for paying fees (config/payment.php), with its QR. Shown on the login page. --}}
@php $qr = asset(config('payment.qr_image')); @endphp
<section class="npc__bank" aria-labelledby="npc-bank-title">
    <a href="{{ $qr }}" target="_blank" rel="noopener" class="npc__bank-qr" title="{{ __('Open the QR full size') }}">
        <img src="{{ $qr }}" alt="{{ __('Payment QR') }}" loading="lazy">
    </a>

    <div class="npc__bank-body">
        <h3 id="npc-bank-title"><i class="fa-solid fa-building-columns"></i> {{ __('Pay fees to') }}</h3>
        <p>{{ __('Pay the exam or service fee to this account (or scan the QR), then upload the voucher when you apply.') }}</p>

        <dl class="npc__bank-details">
            <dt>{{ __('Bank') }}</dt>
            <dd>{{ config('payment.bank') }}</dd>
            <dt>{{ __('Account name') }}</dt>
            <dd>{{ config('payment.account_name') }}</dd>
            <dt>{{ __('Account number') }}</dt>
            <dd>
                <span class="npc__bank-number" id="npc-bank-number">{{ config('payment.account_number') }}</span>
                <button type="button" class="npc__bank-copy" data-copy="npc-bank-number" data-copied="{{ __('Copied') }}">
                    <i class="fa-regular fa-copy"></i> <span>{{ __('Copy') }}</span>
                </button>
            </dd>
        </dl>

        <a href="{{ $qr }}" download class="npc__auth-link"><i class="fa-solid fa-download"></i> {{ __('Download QR') }}</a>
    </div>
</section>

@push('scripts')
    <script>
        // Copy the account number; the button says "Copied" for a moment
        document.querySelectorAll('[data-copy]').forEach((button) => {
            button.addEventListener('click', async () => {
                const text = document.getElementById(button.dataset.copy).textContent.trim();
                try {
                    await navigator.clipboard.writeText(text);
                } catch {
                    return;
                }
                const label = button.querySelector('span');
                const original = label.textContent;
                label.textContent = button.dataset.copied;
                setTimeout(() => { label.textContent = original; }, 1500);
            });
        });
    </script>
@endpush
