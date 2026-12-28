// A backend attempt must exist before touching the OS clipboard. Unknown outcomes
// remain reserved; only a definite failure of a safe attempt may release stock.
export function estimateClipboardTimestamp(serverTime, sentAt, receivedAt, succeededAt, serverProcessingMs = 0) {
    const roundTrip = Math.max(0, receivedAt - sentAt);
    const processing = Math.min(roundTrip, Math.max(0, serverProcessingMs));
    const network = roundTrip - processing;
    const elapsed = Math.max(0, succeededAt - receivedAt);
    const epoch = Date.parse(serverTime);
    if (!Number.isFinite(epoch)) throw new Error('Waktu server tidak valid; reservasi tetap tertahan.');
    return {
        copiedAt: new Date(epoch + network / 2 + elapsed).toISOString(),
        timing: { method: 'server_midpoint_monotonic', round_trip_ms: roundTrip,
            server_processing_ms: processing, elapsed_after_response_ms: elapsed, uncertainty_ms: network / 2 + 1 },
    };
}

export function createCopyFlow({ api, clipboard, save, now, monotonic = () => performance.now(), makeAttemptId = () => crypto.randomUUID() }) {
    const memory = new Map();
    const persist = record => {
        memory.set(record.id, { ...record });
        save(record);
    };
    const bestEffortPersist = record => {
        try { persist(record); return true; } catch { return false; }
    };
    const clear = record => {
        try { save(null, record.id); } catch { /* A stale durable outbox can reconcile the terminal backend state later. */ }
        memory.delete(record.id);
    };
    const reconcileState = async record => {
        let state;
        try { state = await api('state', record); }
        catch (error) {
            if (record.phase !== 'preparing' || error.code !== 'copy_batch_missing') throw error;
            clear(record);
            return null;
        }
        if (['completed', 'cancelled', 'consumed'].includes(state.status)) clear(record);
        return state;
    };
    const reconcileTerminal = async (record, error) => {
        if (![403, 404, 409].includes(error.status)) throw error;
        const state = await reconcileState(record);
        if (!['completed', 'cancelled', 'consumed'].includes(state?.status)) throw error;
        return state;
    };
    const confirm = async record => {
        let result;
        try { result = await api('complete', record); }
        catch (error) {
            result = await reconcileTerminal(record, error);
        }
        clear(record);
        return result;
    };
    const reportFailure = async record => {
        let result;
        try { result = await api('failed', record); }
        catch (error) { return reconcileTerminal(record, error); }
        if (result.status === 'cancelled') clear(record);
        else bestEffortPersist({ ...record, phase: 'unknown', previousUnknown: true });
        return result;
    };
    const flow = {
        reconcileState,
        async run(input) {
            const remembered = memory.get(input.id);
            if (remembered && JSON.stringify(remembered.ids) !== JSON.stringify(input.ids)) throw new Error('Payload batch tidak boleh berubah.');
            if (remembered?.phase === 'copied') return flow.recover(remembered);
            if ([...memory.values()].some(record => record.id !== input.id)) throw new Error('Selesaikan batch tertahan terlebih dahulu.');
            const record = { ...input };
            const recovery = record.previousUnknown || ['unknown', 'copying', 'attempting'].includes(record.phase);
            persist({ ...record, phase: recovery ? 'unknown' : 'preparing' });
            let prepared;
            try { prepared = await api('prepare', record); }
            catch (error) {
                if (recovery && [403, 404, 409].includes(error.status)) return reconcileTerminal(record, error);
                if (!recovery && [403, 404, 409, 422].includes(error.status)) clear(record);
                throw error;
            }
            if (['completed', 'cancelled', 'consumed'].includes(prepared.status)) { clear(record); return prepared; }
            if (prepared.status !== 'prepared') {
                bestEffortPersist({ ...record, phase: 'unknown', previousUnknown: true });
                throw new Error('Batch sedang ditinjau Superadmin. Nomor tetap tertahan.');
            }
            const attempting = { ...record, attemptId: makeAttemptId(), phase: 'attempting', previousUnknown: !!(recovery || prepared.clipboard_uncertain) };
            persist(attempting);
            const sentAt = monotonic();
            const started = await api('start', attempting);
            const receivedAt = monotonic();
            if (!started.can_write) {
                bestEffortPersist({ ...attempting, phase: 'unknown', previousUnknown: true });
                throw new Error('Hasil percobaan belum pasti. Lanjutkan batch yang sama; jangan buat payload baru.');
            }
            persist({ ...attempting, phase: 'copying' });
            try { await clipboard(started.text); }
            catch (error) {
                const failed = { ...attempting, phase: 'failed', failureReason: String(error.name || 'ClipboardError').slice(0, 100) };
                bestEffortPersist(failed);
                try {
                    const result = await reportFailure(failed);
                    if (result.status !== 'cancelled') throw new Error('held');
                } catch {
                    throw new Error('Clipboard gagal. Reservasi tetap tertahan sampai hasil sebelumnya dapat dipastikan; lanjutkan batch yang sama atau hubungi Superadmin.');
                }
                throw new Error('Clipboard gagal. Tidak ada aktivitas copy sukses yang dicatat.');
            }
            const succeededAt = monotonic();
            const estimate = estimateClipboardTimestamp(started.server_time, sentAt, receivedAt, succeededAt, started.server_processing_ms);
            const copied = { ...attempting, phase: 'copied', copiedAt: now ? now(started, succeededAt - receivedAt) : estimate.copiedAt, timing: estimate.timing };
            // A failed outbox write must NOT enter a cancellation branch after OS success.
            bestEffortPersist(copied);
            try { return await confirm(copied); }
            catch {
                throw new Error('Copy berhasil, pencatatan belum terkonfirmasi. Reservasi tetap terkunci. Coba pencatatan lagi dengan batch yang sama.');
            }
        },
        async recover(input) {
            const record = memory.get(input.id) || input;
            if (record.phase === 'copied') {
                if (!record.attemptId) {
                    const state = await api('prepare', record);
                    if (['completed', 'cancelled', 'consumed'].includes(state.status)) { clear(record); return state; }
                    bestEffortPersist({ ...record, phase: 'unknown', previousUnknown: true });
                    throw new Error('Bukti lokal berasal dari protokol lama. Reservasi ditahan untuk tinjauan Superadmin.');
                }
                return confirm(record);
            }
            if (record.phase === 'failed') return reportFailure(record);
            // Old "cancel" records may follow an unknown OS outcome: never replay cancel.
            return flow.run({ ...record, phase: record.phase === 'preparing' ? 'preparing' : 'unknown' });
        },
    };
    return flow;
}

export async function writeClipboardWithGestureFallback(text, write, requestGesture) {
    try {
        await write(text);
    } catch (error) {
        if (error.name !== 'NotAllowedError') throw error;
        // Some browsers consume click activation during the reservation request.
        // A second explicit click restores activation without bypassing the reservation.
        await requestGesture(() => write(text));
    }
}

if (typeof document !== 'undefined' && document.getElementById('contact-copy-config')) {
    const config = JSON.parse(document.getElementById('contact-copy-config').textContent);
    const feedback = document.getElementById('copy-feedback');
    const successToast = document.getElementById('copy-success-toast');
    const recovery = document.getElementById('copy-recovery');
    const panel = document.querySelector('[data-contact-copy-panel]');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    let busy = false;
    let successToastTimeout;
    let records;
    try {
        records = JSON.parse(localStorage.getItem(config.storageKey) || '{}');
        if (!records || Array.isArray(records) || typeof records !== 'object') throw new Error();
    } catch {
        records = {};
    }
    // Recover server reservations even if this browser's outbox was lost.
    for (const batch of config.pending) {
        records[batch.id] ||= { id: batch.id, ids: batch.ids, phase: 'unknown' };
    }
    const save = (record, id) => {
        const next = { ...records };
        if (record) next[record.id] = record;
        else delete next[id];
        // Abort before clipboard access if durable browser storage is unavailable.
        records = next;
        renderRecovery();
        localStorage.setItem(config.storageKey, JSON.stringify(next));
    };
    const api = async (action, record) => {
        const segment = {start: 'attempts/start', failed: 'attempts/failed'}[action] || action;
        const url = action === 'prepare' ? config.prepareUrl : `${config.baseUrl}/${record.id}/${segment}`;
        const response = await fetch(url, {
            method: action === 'state' ? 'GET' : 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: action === 'state' ? undefined : JSON.stringify(action === 'prepare'
                ? { request_id: record.id, contact_ids: record.ids }
                : action === 'start' ? {attempt_id: record.attemptId, recovery: !!record.previousUnknown}
                : action === 'failed' ? {attempt_id: record.attemptId, reason: record.failureReason}
                : {copied_at: record.copiedAt, attempt_id: record.attemptId, timing: record.timing}),
        });
        const data = await response.json();
        if (!response.ok || !data.ok) {
            const error = new Error(data.message || 'Pencatatan gagal; coba lagi dengan permintaan yang sama.');
            error.status = response.status;
            error.code = data.code;
            throw error;
        }
        return data;
    };
    const flow = createCopyFlow({
        api, save,
        clipboard: text => {
            if (!navigator.clipboard?.writeText) throw new Error('Clipboard tidak tersedia.');
            return writeClipboardWithGestureFallback(text, value => navigator.clipboard.writeText(value), write => new Promise((resolve, reject) => {
                feedback.textContent = 'Browser memerlukan klik langsung untuk clipboard. Nomor masih direservasi.';
                const copy = document.createElement('button');
                copy.type = 'button';
                copy.className = 'btn-main';
                copy.textContent = 'Salin sekarang';
                const cancel = document.createElement('button');
                cancel.type = 'button';
                cancel.className = 'btn-subtle';
                cancel.textContent = 'Batalkan copy';
                const cleanup = () => { copy.remove(); cancel.remove(); };
                copy.addEventListener('click', async () => {
                    copy.disabled = true;
                    cancel.disabled = true;
                    try { await write(); cleanup(); resolve(); }
                    catch (error) { cleanup(); reject(error); }
                }, { once: true });
                cancel.addEventListener('click', () => { cleanup(); reject(new Error('Copy dibatalkan.')); }, { once: true });
                feedback.append(copy, cancel);
            }));
        },
    });
    const serverPendingIds = new Set(config.pending.map(batch => batch.id));
    const checkingPreparations = Promise.allSettled(Object.values(records)
        .filter(record => record.phase === 'preparing' && !serverPendingIds.has(record.id))
        .map(flow.reconcileState));
    const execute = async (action) => {
        if (busy) return;
        busy = true;
        if (panel) {
            panel.setAttribute('aria-busy', 'true');
            feedback.textContent = 'Sedang memproses copy…';
            successToast.textContent = '';
            renderRecovery();
        }
        try {
            const result = await action();
            if (result?.status === 'completed') {
                for (const id of panel ? [] : result.contact_ids) {
                    const row = document.querySelector(`tr[data-contact-id="${id}"]`);
                    if (!row) continue;
                    const status = row.querySelector('.shared-status');
                    status.textContent = 'Sudah Dihubungi';
                    status.classList.add('contacted-badge');
                    row.querySelectorAll('input,button').forEach(el => { el.disabled = true; });
                }
                feedback.textContent = '';
                clearTimeout(successToastTimeout);
                successToast.textContent = `${result.contact_ids.length} nomor berhasil dicopy dan tercatat.`;
                successToastTimeout = setTimeout(() => { successToast.textContent = ''; }, 5000);
            } else feedback.textContent = result?.status === 'cancelled' ? 'Batch dibatalkan oleh backend. Muat ulang daftar.' : result?.status === 'consumed' ? 'Batch diselesaikan administratif; nomor tetap terkunci tanpa kredit target copy. Muat ulang daftar.' : 'Reservasi tetap tertahan. Lanjutkan batch yang sama atau hubungi Superadmin.';
        } catch (error) {
            feedback.textContent = error.message;
        } finally {
            busy = false;
            renderRecovery();
            if (panel) {
                panel.removeAttribute('aria-busy');
                panel.dispatchEvent(new CustomEvent('contact-copy-settled'));
            }
        }
    };
    function renderRecovery() {
        recovery.replaceChildren();
        for (const record of Object.values(records)) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn-subtle';
            button.disabled = busy;
            button.textContent = ({ preparing: 'Coba siapkan copy lagi', copied: 'Coba pencatatan lagi', failed: 'Coba laporan kegagalan lagi' })[record.phase] ?? 'Lanjutkan copy yang belum pasti';
            button.addEventListener('click', async () => {
                await checkingPreparations;
                if (records[record.id]) execute(() => flow.recover(records[record.id]));
            });
            recovery.append(button);
        }
    }
    const start = async ids => {
        if (!ids.length) { feedback.textContent = 'Pilih nomor yang akan dicopy.'; return; }
        await checkingPreparations;
        if (Object.keys(records).length) { feedback.textContent = 'Gunakan tombol pemulihan di atas untuk menyelesaikan copy sebelumnya.'; return; }
        execute(() => flow.run({ id: crypto.randomUUID(), ids, phase: 'preparing' }));
    };
    if (panel) {
        panel.addEventListener('contact-copy-request', event => {
            if (busy) return;
            const ids = event.detail.ids.map(Number);
            if (ids.some(id => !Number.isSafeInteger(id) || id < 1)) return;
            start(ids);
        });
        if (config.pending.some(batch => batch.status === 'review')) {
            feedback.textContent = 'Reservasi menunggu tinjauan Superadmin. Periksa kembali status batch melalui pemulihan.';
        }
    } else {
        document.querySelectorAll('.copy-one').forEach(button => button.addEventListener('click', () => start([Number(button.dataset.id)])));
        document.getElementById('bulk-copy-btn').addEventListener('click', () => start(
            [...document.querySelectorAll('.copy-selection:checked:not(:disabled)')].map(el => Number(el.value)),
        ));
        document.getElementById('select-copy-page').addEventListener('change', event => {
            document.querySelectorAll('.copy-selection:not(:disabled)').forEach(el => { el.checked = event.target.checked; });
        });
    }
    renderRecovery();
}
