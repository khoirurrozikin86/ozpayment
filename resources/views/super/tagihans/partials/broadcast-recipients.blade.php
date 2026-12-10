@forelse ($recipients as $recipient)
    <div class="border rounded p-3 mb-2" data-broadcast-recipient
        @if ($automatic && $recipient['phone']) data-broadcast-ids="{{ json_encode($recipient['ids']) }}" @endif>
        <div class="fw-semibold">{{ $recipient['name'] }}</div>
        <div class="small text-muted">{{ $recipient['phone'] ? '+'.$recipient['phone'] : 'Nomor WhatsApp belum valid' }}</div>
        <p class="my-2 text-break" data-broadcast-message>{{ $recipient['message'] }}</p>
        @if (! $automatic && $recipient['phone'])
            <a href="https://wa.me/{{ $recipient['phone'] }}?text={{ rawurlencode($recipient['message']) }}"
                target="_blank" rel="noopener noreferrer" class="btn btn-outline-success btn-sm">Buka WhatsApp</a>
        @endif
        <button type="button" class="btn btn-outline-secondary btn-sm" data-copy-broadcast>Salin Pesan</button>
        <div data-broadcast-result class="small" aria-live="polite"></div>
    </div>
@empty
    <p class="mb-0">Tidak ada tagihan terpilih yang masih memiliki sisa pembayaran.</p>
@endforelse
