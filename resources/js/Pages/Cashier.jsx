import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';

const rupiah = new Intl.NumberFormat('id-ID', {
    style: 'currency', currency: 'IDR', minimumFractionDigits: 0, maximumFractionDigits: 2,
});
const longDate = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'full', timeZone: 'Asia/Jakarta',
});
const localDate = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Jakarta' });
const methods = { cash: 'Tunai', transfer: 'Transfer', qris: 'QRIS' };
const methodIcons = { cash: 'cash', transfer: 'transfer', qris: 'qr' };

function initials(name) {
    return name?.trim().split(/\s+/).slice(0, 2).map(word => word[0]).join('').toUpperCase() || '–';
}

function notify(icon, title, text) {
    if (!window.Swal) {
        window.alert(title + '\n' + text);
        return;
    }

    return window.Swal.fire({ icon, title, text, confirmButtonText: 'Tutup', confirmButtonColor: '#14584c' });
}

export default function Cashier({ keyword, tab, today, date, summary, recap, cashier, server, customers, urls }) {
    const [search, setSearch] = useState(keyword);
    const [activeId, setActiveId] = useState(null);
    const [selected, setSelected] = useState([]);
    const [method, setMethod] = useState('cash');
    const [confirming, setConfirming] = useState(false);
    const [busy, setBusy] = useState(false);

    const customer = customers.find(({ id }) => id === activeId);
    const invoices = customer?.invoices.filter(({ id }) => selected.includes(id)) ?? [];
    const total = invoices.reduce((sum, invoice) => sum + invoice.balance, 0);
    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    function find(event) {
        event.preventDefault();
        router.get(urls.search, { q: search.trim() });
    }

    function toggle(id) {
        setSelected(current => current.includes(id)
            ? current.filter(item => item !== id)
            : [...current, id]);
    }

    async function pay(event) {
        event.preventDefault();
        if (busy || !invoices.length) return;

        setBusy(true);
        try {
            const response = await fetch(urls.pay, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({ tagihan_ids: invoices.map(({ id }) => id), method, paid_at: localDate.format(new Date()) }),
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                await notify('error', 'Pembayaran gagal', result.message || 'Silakan periksa tagihan atau masuk kembali.');
                return;
            }
            if (!result.data) {
                await notify('warning', 'Status belum diketahui', 'Periksa rekap pembayaran sebelum mencoba kembali.');
                return;
            }
            await notify('success', 'Pembayaran tercatat', rupiah.format(result.data.total) + ' · ' + customer.name);
        } catch {
            await notify('warning', 'Status belum diketahui', 'Periksa rekap pembayaran sebelum mencoba kembali.');
        } finally {
            setSelected([]);
            setConfirming(false);
            router.reload({ only: ['customers', 'summary'], onFinish: () => setBusy(false) });
        }
    }

    return (
        <>
            <Head title="Kasir · OZNET" />
            <div className="cashier-shell">
                <header className="cashier-header">
                    <div className="brand-row">
                        <div>
                            <div className="brand">OZ<span>NET</span> <small>Kasir</small></div>
                            <div className="hero-date">{longDate.format(new Date(today + 'T00:00:00+07:00'))}</div>
                        </div>
                        <div className="avatar hero-avatar" title={cashier}>{initials(cashier)}</div>
                    </div>
                    <div className="hero-summary">
                        <span>Penerimaan hari ini</span>
                        <strong>{rupiah.format(summary.total)}</strong>
                    </div>
                    <div className="hero-meta">
                        <span>{summary.count} transaksi</span>
                        {server && <span>{server}</span>}
                    </div>
                </header>

                <main className="cashier-main">
                    {tab === 'recap' ? (
                        <PaymentRecap recap={recap} date={date} url={urls.search} />
                    ) : (
                        <>
                            <h1>Pembayaran WiFi</h1>
                            <form className="search-panel" onSubmit={find} role="search">
                                <label className="visually-hidden" htmlFor="cashier-search">Cari pelanggan</label>
                                <input id="cashier-search" type="search" value={search} maxLength={100}
                                    placeholder="Nama atau ID pelanggan" onChange={event => setSearch(event.target.value)} />
                                <button disabled={busy}>Cari</button>
                            </form>
                            <div className="section-title">
                                <h2>{keyword ? 'Hasil pencarian' : 'Daftar pelanggan'}</h2>
                                <span>{customers.length} ditampilkan</span>
                            </div>

                            {!customers.length && <p className="empty-state">Pelanggan tidak ditemukan.</p>}
                            {customers.map(item => {
                                const opened = item.id === activeId;
                                const outstanding = item.invoices.reduce((sum, invoice) => sum + invoice.balance, 0);
                                const status = outstanding > 0 ? 'Belum lunas' : item.hasInvoices ? 'Lunas' : 'Tanpa tagihan';
                                return (
                                    <section className="customer-card" key={item.id}>
                                        <button type="button" className="customer-toggle" aria-expanded={opened}
                                            disabled={busy || !item.invoices.length} onClick={() => {
                                                setActiveId(opened ? null : item.id);
                                                setSelected([]);
                                                setConfirming(false);
                                            }}>
                                            <span className="avatar">{initials(item.name)}</span>
                                            <span className="customer-info">
                                                <strong>{item.name}</strong><small>{item.id}</small>
                                                {outstanding > 0 && <b>{rupiah.format(outstanding)}</b>}
                                            </span>
                                            <span className="customer-status">
                                                <span className={outstanding > 0 ? 'pill due' : 'pill'}>{status}</span>
                                                {outstanding > 0 && <span>{opened ? 'Tutup' : 'Bayar ›'}</span>}
                                            </span>
                                        </button>

                                        {opened && item.invoices.length > 0 && (
                                            <div className="invoice-list">
                                                {item.invoices.map(invoice => (
                                                    <label className="invoice-row" key={invoice.id}>
                                                        <input type="checkbox" checked={selected.includes(invoice.id)}
                                                            disabled={busy || confirming} onChange={() => toggle(invoice.id)} />
                                                        <span><strong>{invoice.period}</strong><small>{invoice.number}</small></span>
                                                        <strong className="balance">{rupiah.format(invoice.balance)}</strong>
                                                    </label>
                                                ))}
                                                {invoices.length > 0 && (
                                                    <form className="checkout" onSubmit={pay}>
                                                        <div className="checkout-total">
                                                            <span>Total · {invoices.length} tagihan</span><strong>{rupiah.format(total)}</strong>
                                                        </div>
                                                        {confirming ? (
                                                            <>
                                                                <fieldset className="payment-methods" disabled={busy}>
                                                                    <legend>Metode pembayaran</legend>
                                                                    <div className="method-grid">
                                                                        {Object.entries(methods).map(([id, label]) => (
                                                                            <label className="method-option" key={id}>
                                                                                <input type="radio" className="visually-hidden" name="method"
                                                                                    value={id} checked={method === id}
                                                                                    onChange={() => setMethod(id)} />
                                                                                <span className="method-card">
                                                                                    <span className={'cashier-icon icon-' + methodIcons[id]} aria-hidden="true" />
                                                                                    <span>{label}</span>
                                                                                </span>
                                                                            </label>
                                                                        ))}
                                                                    </div>
                                                                </fieldset>
                                                                <div className="checkout-actions">
                                                                    <button type="button" className="secondary" disabled={busy} onClick={() => setConfirming(false)}>Batal</button>
                                                                    <button type="submit" disabled={busy}>{busy ? 'Menyimpan…' : 'Catat pembayaran'}</button>
                                                                </div>
                                                            </>
                                                        ) : <button type="button" onClick={() => setConfirming(true)}>Lanjut bayar</button>}
                                                    </form>
                                                )}
                                            </div>
                                        )}
                                    </section>
                                );
                            })}
                        </>
                    )}
                </main>
                <nav className="cashier-nav" aria-label="Menu kasir">
                    <Link href={urls.search} aria-current={tab === 'payments' ? 'page' : undefined}>
                        <span className="nav-icon"><span className="cashier-icon icon-cash" aria-hidden="true" /></span>
                        Pembayaran
                    </Link>
                    <Link href={urls.search} data={{ tab: 'recap' }} aria-current={tab === 'recap' ? 'page' : undefined}>
                        <span className="nav-icon"><span className="cashier-icon icon-recap" aria-hidden="true" /></span>
                        Rekap
                    </Link>
                    <form method="post" action={urls.logout}>
                        <input type="hidden" name="_token" value={csrf} />
                        <button type="submit">
                            <span className="nav-icon"><span className="cashier-icon icon-exit" aria-hidden="true" /></span>
                            Keluar
                        </button>
                    </form>
                </nav>
            </div>
        </>
    );
}

function PaymentRecap({ recap, date, url }) {
    return (
        <>
            <h1>Rekap pembayaran</h1>
            <div className="recap-filter">
                <label htmlFor="recap-date">Tanggal pembayaran</label>
                <input type="date" id="recap-date" value={date} onChange={event => {
                    if (event.target.value) router.get(url, { tab: 'recap', date: event.target.value });
                }} />
            </div>
            <div className="section-title"><h2>Transaksi tercatat</h2><span>{recap.total} transaksi</span></div>
            {recap.data.length ? (
                <ul className="recap-list">
                    {recap.data.map(payment => (
                        <li key={payment.id} className="recap-row">
                            <span className="avatar">{initials(payment.name)}</span>
                            <span className="customer-info">
                                <strong>{payment.name || payment.customerId}</strong>
                                <small>{payment.customerId} · {payment.invoice}</small>
                                {payment.cashier && <small>Kasir {payment.cashier}</small>}
                            </span>
                            <span className="recap-amount">
                                <strong>{rupiah.format(payment.amount)}</strong>
                                <small>{methods[payment.method] || payment.method}</small>
                            </span>
                        </li>
                    ))}
                </ul>
            ) : <p className="empty-state">Belum ada pembayaran pada tanggal ini.</p>}
            {recap.last_page > 1 && (
                <nav className="recap-pages" aria-label="Halaman rekap">
                    {recap.prev_page_url && <Link href={recap.prev_page_url}>‹ Sebelumnya</Link>}
                    <span>{recap.current_page} / {recap.last_page}</span>
                    {recap.next_page_url && <Link href={recap.next_page_url}>Berikutnya ›</Link>}
                </nav>
            )}
        </>
    );
}
