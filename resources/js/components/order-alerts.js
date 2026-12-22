/**
 * Notifikasi order untuk backoffice.
 *
 * Polling endpoint ringan (orders.alerts) untuk:
 *  - badge jumlah order yang perlu dikirim / dikonfirmasi / terlambat di menu Pesanan
 *  - toast + bunyi + judul tab berkedip saat ada order baru masuk daftar tindakan
 *
 * Aktif hanya bila layout menyertakan <meta name="order-alerts-url">.
 */
const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.content || '';

const url = meta('order-alerts-url');
if (url) {
    const pollMs = Math.max(10, parseInt(meta('order-alerts-poll') || '30', 10)) * 1000;
    const ordersUrl = meta('order-alerts-orders-url');
    const storeKey = `orderAlerts:lastSeen:${meta('order-alerts-user')}`;
    const muteKey = 'orderAlerts:mute';
    const baseTitle = document.title;

    let unseen = 0; // order baru yang belum dilihat selama tab tidak aktif
    let audioCtx = null;

    const lastSeen = () => localStorage.getItem(storeKey);
    const setLastSeen = (iso) => localStorage.setItem(storeKey, iso);

    function setBadge(id, value, extraClass) {
        const el = document.getElementById(id);
        if (!el) return;
        el.textContent = value;
        el.classList.toggle('d-none', !value);
        if (extraClass) el.classList.add(extraClass);
    }

    function renderCounts(c) {
        setBadge('orderBadgeShip', c.ship + c.confirm);
        setBadge('orderBadgeOverdue', c.overdue);
        document.querySelectorAll('[data-order-count]').forEach((el) => {
            el.textContent = c[el.dataset.orderCount] ?? 0;
        });
        document.dispatchEvent(new CustomEvent('order-alerts:counts', { detail: c }));
    }

    function renderTitle() {
        document.title = unseen > 0 ? `(${unseen}) Pesanan baru! | ${baseTitle}` : baseTitle;
    }

    function beep() {
        if (localStorage.getItem(muteKey) === '1') return;
        try {
            audioCtx ??= new (window.AudioContext || window.webkitAudioContext)();
            if (audioCtx.state === 'suspended') audioCtx.resume();
            [0, 0.18].forEach((delay, i) => {
                const osc = audioCtx.createOscillator();
                const gain = audioCtx.createGain();
                osc.frequency.value = i === 0 ? 880 : 1175;
                gain.gain.setValueAtTime(0.0001, audioCtx.currentTime + delay);
                gain.gain.exponentialRampToValueAtTime(0.2, audioCtx.currentTime + delay + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.0001, audioCtx.currentTime + delay + 0.16);
                osc.connect(gain).connect(audioCtx.destination);
                osc.start(audioCtx.currentTime + delay);
                osc.stop(audioCtx.currentTime + delay + 0.18);
            });
        } catch (e) {
            // Browser memblokir audio sebelum ada interaksi pengguna; badge dan toast tetap tampil.
        }
    }

    function notify(newOrders) {
        const first = newOrders[0];
        const rp = (n) => 'Rp ' + Number(n).toLocaleString('id-ID');
        const msg = newOrders.length === 1
            ? `${first.order_no} • ${rp(first.total)}${first.branch ? ' • ' + first.branch : ''}`
            : `${newOrders.length} pesanan baru menunggu tindakan`;

        window.toast?.show(msg, 'warning', 'Pesanan baru masuk');

        // Toast bisa diklik untuk langsung membuka order / daftar order
        const toastEl = document.getElementById('appToast');
        if (toastEl) {
            toastEl.style.cursor = 'pointer';
            toastEl.onclick = (e) => {
                if (e.target.closest('.btn-close')) return;
                window.location.href = newOrders.length === 1
                    ? ordersUrl.replace('__ID__', first.id)
                    : ordersUrl.replace('/__ID__', '') + '?actionable=1';
            };
        }

        beep();
        if (document.hidden) {
            unseen += newOrders.length;
            renderTitle();
        }
    }

    async function poll() {
        try {
            const since = lastSeen();
            const res = await fetch(since ? `${url}?since=${encodeURIComponent(since)}` : url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            if (!res.ok) return; // sesi habis / error sementara: coba lagi di putaran berikutnya
            const data = await res.json();

            renderCounts(data.counts);
            if (data.new?.length) notify(data.new);
            setLastSeen(data.server_time);
        } catch (e) {
            // jaringan putus: abaikan, polling berikutnya akan mencoba lagi
        }
    }

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            unseen = 0;
            renderTitle();
            poll();
        }
    });

    // Autoplay audio baru diizinkan setelah klik pertama; siapkan konteks saat itu.
    document.addEventListener('click', () => {
        audioCtx ??= new (window.AudioContext || window.webkitAudioContext)();
    }, { once: true });

    window.orderAlertsToggleMute = () => {
        const mute = localStorage.getItem(muteKey) !== '1';
        localStorage.setItem(muteKey, mute ? '1' : '0');
        document.querySelectorAll('[data-order-alert-mute]').forEach((el) => {
            el.textContent = mute ? 'Bunyi: mati' : 'Bunyi: nyala';
        });
        return mute;
    };

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-order-alert-mute]').forEach((el) => {
            el.textContent = localStorage.getItem(muteKey) === '1' ? 'Bunyi: mati' : 'Bunyi: nyala';
            el.addEventListener('click', (e) => { e.preventDefault(); window.orderAlertsToggleMute(); });
        });
        poll();
        setInterval(poll, pollMs);
    });
}
