export const CONFIRMATION_MS = 1000;

export const IDLE_RESET_MS = 20000;

export const QUEUE_STORAGE_KEY = 'kiosk-survey.pending-responses';

export const PARKED_STORAGE_KEY = 'kiosk-survey.parked-responses';

export const UNREADABLE_QUEUE_KEY = 'kiosk-survey.pending-responses.unreadable';

export const UNREADABLE_PARKED_KEY = 'kiosk-survey.parked-responses.unreadable';

export const MAX_ATTEMPTS = 10;

export const CSRF_RELOAD_KEY = 'kiosk-survey.csrf-reload';

export const RETRY_BASE_MS = 1000;

export const RETRY_MAX_MS = 30000;

export const OFFLINE_NOTICE = 'Je antwoord is nog niet verzonden. Het is bewaard op dit apparaat en wordt automatisch verstuurd zodra de verbinding terug is.';

export const PARKED_NOTICE = 'Je antwoord is nog niet verzonden. Het is bewaard op dit apparaat.';

export const STORAGE_FAILED_NOTICE = 'Je antwoord kon niet op dit apparaat worden bewaard. Vraag een medewerker om hulp.';

export const UNREADABLE_NOTICE = 'Bewaarde antwoorden op dit apparaat konden niet worden gelezen. Vraag een medewerker om hulp.';

export const SENDING_NOTICE = 'Bezig met versturen…';

export const UNPAIRED_NOTICE = 'Deze iPad is niet gekoppeld of niet actief.';

export const UNPAIRED_HOME = '/?ontkoppeld=1';

export const INVALID_NOTICE = 'Dit antwoord is niet geldig en is niet bewaard.';

export const CSRF_NOTICE = 'De sessie is verlopen. Vernieuw de pagina om verder te gaan.';

export function waitingQueueLabel(count) {
    const total = Math.max(0, Number(count) || 0);

    if (total === 1) {
        return '1 antwoord wacht op verzending';
    }

    return `${total} antwoorden wachten op verzending`;
}

const STORAGE_PROBE_KEY = '__kiosk_survey_probe__';

export function ratingKey(text) {
    return String(text ?? '').trim().toLocaleLowerCase('nl-NL');
}

export function findAnswer(answers, ratingText) {
    const options = Array.isArray(answers) ? answers : [];
    const key = ratingKey(ratingText);

    if (key === '') {
        return null;
    }

    return options.find((option) => ratingKey(option.text) === key) ?? null;
}

/**
 * A visitor can choose a workshop and a rating in either order.
 * The response is ready to save only when both are present and the rating
 * is ready to save when both are present.
 */
export function applyChoice(current, choice, answers) {
    const workshopId = choice.type === 'workshop'
        ? String(choice.workshopId ?? '')
        : String(current.workshopId ?? '');
    const ratingText = choice.type === 'rating'
        ? String(choice.ratingText ?? '')
        : String(current.ratingText ?? '');

    if (!workshopId || ratingKey(ratingText) === '') {
        return {
            workshopId,
            ratingText,
            answerId: '',
            submit: false,
            message: '',
        };
    }

    const match = findAnswer(answers, ratingText);

    return {
        workshopId,
        ratingText: match?.text ?? ratingText,
        answerId: match ? String(match.id) : '',
        submit: Boolean(match),
        message: '',
    };
}

export function retryDelayMs(attempts, retryAfter) {
    const fromHeader = retryAfterToMs(retryAfter);

    if (fromHeader !== null) {
        return fromHeader;
    }

    const step = Math.max(1, Number(attempts) || 1);
    const delay = RETRY_BASE_MS * (2 ** (step - 1));

    return Math.min(RETRY_MAX_MS, delay);
}

function retryAfterToMs(retryAfter) {
    if (retryAfter === undefined || retryAfter === null || String(retryAfter).trim() === '') {
        return null;
    }

    const text = String(retryAfter).trim();
    const seconds = Number(text);

    if (Number.isFinite(seconds) && /^[0-9]+(?:\.[0-9]+)?$/.test(text)) {
        return Math.max(0, seconds * 1000);
    }

    const when = Date.parse(text);

    if (Number.isFinite(when)) {
        return Math.max(0, when - Date.now());
    }

    return null;
}

async function readJsonBody(response) {
    if (!response || typeof response.json !== 'function') {
        return null;
    }

    try {
        const body = await response.json();

        return body && typeof body === 'object' ? body : null;
    } catch {
        return null;
    }
}

export async function responseWasSaved(response) {
    if (!response || response.redirected === true) {
        return false;
    }

    const status = Number(response.status);

    if (status !== 200 && status !== 201) {
        return false;
    }

    const body = await readJsonBody(response);

    return body?.saved === true;
}

export async function classifyResponse(response) {
    if (!response) {
        return { kind: 'retry' };
    }

    const status = Number(response.status);
    const body = await readJsonBody(response);

    if (response.redirected !== true && (status === 200 || status === 201) && body?.saved === true) {
        return { kind: 'saved', body };
    }

    if (status === 422) {
        return { kind: 'drop', body };
    }

    if (status === 419) {
        return { kind: 'reload', body };
    }

    if (status === 409) {
        return { kind: 'unpaired', body };
    }

    return {
        kind: 'retry',
        body,
        retryAfter: headerValue(response, 'retry-after'),
    };
}

function headerValue(response, name) {
    const headers = response?.headers;

    if (!headers) {
        return null;
    }

    if (typeof headers.get === 'function') {
        return headers.get(name) ?? headers.get(name.toLowerCase()) ?? null;
    }

    const folded = name.toLowerCase();

    return headers[name] ?? headers[folded] ?? headers['Retry-After'] ?? null;
}

function createId() {
    if (globalThis.crypto?.randomUUID) {
        return globalThis.crypto.randomUUID();
    }

    const bytes = new Uint8Array(16);

    if (globalThis.crypto?.getRandomValues) {
        globalThis.crypto.getRandomValues(bytes);
    } else {
        for (let index = 0; index < bytes.length; index += 1) {
            bytes[index] = Math.floor(Math.random() * 256);
        }
    }

    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;

    const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');

    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

function globalStorage() {
    try {
        if (typeof localStorage === 'undefined') {
            return null;
        }

        return localStorage;
    } catch {
        return null;
    }
}

export function kioskSurvey(config = {}) {
    const fetchImpl = typeof config.fetch === 'function'
        ? config.fetch
        : (...args) => globalThis.fetch(...args);
    const configuredStorage = config.storage;
    const configuredSession = config.sessionStorage;
    const reloadImpl = typeof config.reload === 'function'
        ? config.reload
        : () => {
            if (typeof window !== 'undefined' && window.location?.reload) {
                window.location.reload();
            }
        };
    const assignImpl = typeof config.assign === 'function'
        ? config.assign
        : (url) => {
            if (typeof window !== 'undefined' && window.location?.assign) {
                window.location.assign(url);
            }
        };
    const scheduleImpl = typeof config.schedule === 'function'
        ? config.schedule
        : (fn, delay) => {
            const timer = setTimeout(fn, delay);
            timer.unref?.();

            return timer;
        };
    const clearTimerImpl = typeof config.clearTimer === 'function'
        ? config.clearTimer
        : (timer) => {
            clearTimeout(timer);
        };
    const idleScheduleImpl = typeof config.idleSchedule === 'function'
        ? config.idleSchedule
        : (fn, delay) => {
            const timer = setTimeout(fn, delay);
            timer.unref?.();

            return timer;
        };
    const clearIdleTimerImpl = typeof config.clearIdleTimer === 'function'
        ? config.clearIdleTimer
        : (timer) => {
            clearTimeout(timer);
        };
    let resolvedStorage;
    let storageResolved = false;
    let resolvedSession;
    let sessionResolved = false;
    let flushPromise = null;
    let retryTimer = null;
    let idleTimer = null;
    let onOnline = null;
    let onActivity = null;
    let reloadArmed = false;
    let lastStoreOk = true;
    const corruptKeys = new Set();

    function storage() {
        if (storageResolved) {
            return resolvedStorage;
        }

        storageResolved = true;
        const candidate = configuredStorage ?? globalStorage();

        if (!candidate) {
            resolvedStorage = null;

            return null;
        }

        try {
            candidate.setItem(STORAGE_PROBE_KEY, '1');

            try {
                candidate.removeItem(STORAGE_PROBE_KEY);
            } catch {
                // A later write still reports failure without taking the kiosk down.
            }

            resolvedStorage = candidate;
        } catch {
            resolvedStorage = null;
        }

        return resolvedStorage;
    }

    function sessionStore() {
        if (sessionResolved) {
            return resolvedSession;
        }

        sessionResolved = true;

        if (configuredSession !== undefined) {
            resolvedSession = configuredSession;

            return resolvedSession;
        }

        try {
            if (typeof sessionStorage === 'undefined') {
                resolvedSession = null;

                return null;
            }

            const probe = '__kiosk_session_probe__';
            sessionStorage.setItem(probe, '1');
            sessionStorage.removeItem(probe);
            resolvedSession = sessionStorage;
        } catch {
            resolvedSession = null;
        }

        return resolvedSession;
    }

    function readQueue() {
        return readList(QUEUE_STORAGE_KEY);
    }

    function recoveryKey(key) {
        return key === PARKED_STORAGE_KEY ? UNREADABLE_PARKED_KEY : UNREADABLE_QUEUE_KEY;
    }

    function preserveUnreadable(key, raw) {
        const store = storage();

        if (!store || typeof raw !== 'string' || raw === '') {
            return;
        }

        try {
            store.setItem(recoveryKey(key), raw);
        } catch {
            // Keep the original unreadable value in place even if the copy fails.
        }
    }

    function writeList(key, items) {
        const store = storage();

        if (!store) {
            throw new Error('storage unavailable');
        }

        if (corruptKeys.has(key)) {
            throw new Error('unreadable queue');
        }

        if (items.length === 0) {
            store.removeItem(key);

            return;
        }

        store.setItem(key, JSON.stringify(items));
    }

    function readList(key) {
        const store = storage();

        if (!store) {
            return [];
        }

        let raw;

        try {
            raw = store.getItem(key);
        } catch {
            return [];
        }

        if (!raw) {
            return [];
        }

        try {
            const parsed = JSON.parse(raw);

            if (!Array.isArray(parsed)) {
                preserveUnreadable(key, raw);
                corruptKeys.add(key);

                return [];
            }

            return parsed.filter((item) => item
                && typeof item.id === 'string'
                && item.id !== ''
                && String(item.answer_option_id ?? '') !== '');
        } catch {
            preserveUnreadable(key, raw);
            corruptKeys.add(key);

            return [];
        }
    }

    function writeQueue(items) {
        writeList(QUEUE_STORAGE_KEY, items);
    }

    function readParked() {
        return readList(PARKED_STORAGE_KEY);
    }

    function writeParked(items) {
        writeList(PARKED_STORAGE_KEY, items);
    }

    function enqueue(payload) {
        const item = {
            id: String(payload.id || createId()),
            workshop_option_id: String(payload.workshop_option_id ?? ''),
            answer_option_id: String(payload.answer_option_id ?? ''),
            attempts: Number(payload.attempts) || 0,
            answered_at: typeof payload.answered_at === 'string' && payload.answered_at !== ''
                ? payload.answered_at
                : new Date().toISOString(),
        };

        lastStoreOk = false;

        try {
            const queue = readQueue().filter((existing) => existing.id !== item.id);
            queue.push(item);
            writeQueue(queue);
            lastStoreOk = !corruptKeys.has(QUEUE_STORAGE_KEY);
        } catch {
            lastStoreOk = false;
        }

        return item;
    }

    function removeQueued(id) {
        try {
            writeQueue(readQueue().filter((item) => item.id !== id));
        } catch {
            // Leave the item queued. The next flush can try again.
        }
    }

    function bumpAttempts(id) {
        try {
            let attempts = 1;
            const next = readQueue().map((item) => {
                if (item.id !== id) {
                    return item;
                }

                attempts = (Number(item.attempts) || 0) + 1;

                return { ...item, attempts };
            });
            writeQueue(next);

            return attempts;
        } catch {
            return 1;
        }
    }

    function clearReloadGuard() {
        reloadArmed = false;

        try {
            sessionStore()?.removeItem(CSRF_RELOAD_KEY);
        } catch {
            // A later 419 still has the in-memory guard on this page.
        }
    }

    function parkById(id) {
        const queue = readQueue();
        const item = queue.find((entry) => entry.id === id);

        if (!item) {
            return null;
        }

        const parked = readParked().filter((entry) => entry.id !== id);
        parked.push(item);
        writeParked(parked);
        writeQueue(queue.filter((entry) => entry.id !== id));

        return item;
    }

    function recoverParked() {
        const parked = readParked();

        if (parked.length === 0) {
            return 0;
        }

        const queue = readQueue();
        const seen = new Set(queue.map((item) => item.id));

        for (const item of parked) {
            if (seen.has(item.id)) {
                continue;
            }

            queue.push({
                ...item,
                attempts: 0,
            });
            seen.add(item.id);
        }

        writeQueue(queue);
        writeParked([]);

        return parked.length;
    }

    function clearOfflineNotice() {
        if (readQueue().length > 0) {
            return;
        }

        if (readParked().length > 0) {
            if (this.notice === OFFLINE_NOTICE || this.notice === '' || this.notice === PARKED_NOTICE) {
                this.notice = PARKED_NOTICE;
            }

            return;
        }

        if (corruptKeys.size > 0) {
            this.notice = UNREADABLE_NOTICE;

            return;
        }

        if (this.notice === OFFLINE_NOTICE || this.notice === PARKED_NOTICE || this.notice === UNREADABLE_NOTICE) {
            this.notice = '';
        }
    }

    return {
        sent: Boolean(config.sent),
        workshopId: config.workshopId ? String(config.workshopId) : '',
        ratingText: config.ratingText ? String(config.ratingText) : '',
        answerId: '',
        message: '',
        notice: '',
        sending: false,
        sendingLabel: SENDING_NOTICE,
        pending: null,
        waitingCount: 0,
        waitingLabel: waitingQueueLabel(0),
        answers: Array.isArray(config.answers) ? config.answers : [],
        action: config.action ? String(config.action) : '',
        init() {
            if (this.sent) {
                this.scheduleConfirmationClear();
            }

            this.bindOnline();
            this.bindIdleReset();
            this.recoverParkedResponses();
            this.refreshWaiting();
            this.revealQueuedNotice();
            this.flushQueue();
        },
        destroy() {
            if (onOnline && typeof window !== 'undefined') {
                window.removeEventListener('online', onOnline);
            }

            if (onActivity && typeof window !== 'undefined') {
                window.removeEventListener('pointerdown', onActivity);
                window.removeEventListener('keydown', onActivity);
            }

            onOnline = null;
            onActivity = null;
            this.cancelRetry();
            this.cancelIdleReset();
        },
        scheduleConfirmationClear() {
            setTimeout(() => {
                this.sent = false;
            }, CONFIRMATION_MS);
        },
        bindOnline() {
            if (onOnline || typeof window === 'undefined') {
                return;
            }

            onOnline = () => {
                this.recoverParkedResponses();
                this.cancelRetry();
                this.flushQueue();
            };
            window.addEventListener('online', onOnline);
        },
        revealQueuedNotice() {
            const queued = readQueue().length > 0;
            const parked = readParked().length > 0;
            const browserOffline = typeof navigator !== 'undefined' && navigator.onLine === false;

            if (queued && browserOffline) {
                this.notice = OFFLINE_NOTICE;

                return;
            }

            if (!queued && parked) {
                this.notice = PARKED_NOTICE;
            }

            if (corruptKeys.size > 0 && (this.notice === '' || this.notice === OFFLINE_NOTICE || this.notice === PARKED_NOTICE)) {
                this.notice = UNREADABLE_NOTICE;
            }
        },
        cancelIdleReset() {
            if (idleTimer === null) {
                return;
            }

            const pending = idleTimer;
            idleTimer = null;

            try {
                clearIdleTimerImpl(pending);
            } catch {
                // The next tap can arm a new timer.
            }
        },
        armIdleReset() {
            this.cancelIdleReset();

            if (this.sending) {
                return;
            }

            const hasWorkshop = String(this.workshopId ?? '') !== '';
            const hasRating = ratingKey(this.ratingText) !== '';

            if (!hasWorkshop && !hasRating) {
                return;
            }

            if (hasWorkshop && this.answerId) {
                return;
            }

            idleTimer = idleScheduleImpl(() => {
                idleTimer = null;

                if (!this.sending) {
                    this.resetChoice();
                }
            }, IDLE_RESET_MS);
        },
        bindIdleReset() {
            if (onActivity || typeof window === 'undefined') {
                return;
            }

            onActivity = () => {
                this.armIdleReset();
            };
            window.addEventListener('pointerdown', onActivity);
            window.addEventListener('keydown', onActivity);
        },
        cancelRetry() {
            if (retryTimer === null) {
                return;
            }

            const pending = retryTimer;
            retryTimer = null;

            try {
                clearTimerImpl(pending);
            } catch {
                // The flag is already clear, so the next flush can run.
            }
        },
        scheduleRetry(delay) {
            if (retryTimer !== null) {
                return;
            }

            const wait = Math.max(0, Number(delay) || 0);
            const timer = scheduleImpl(() => {
                if (retryTimer === timer) {
                    retryTimer = null;
                }

                this.flushQueue();
            }, wait);
            retryTimer = timer ?? true;
        },
        requestReload() {
            const store = sessionStore();
            let already = false;

            try {
                already = store?.getItem(CSRF_RELOAD_KEY) === '1';
            } catch {
                already = reloadArmed;
            }

            if (already) {
                this.notice = CSRF_NOTICE;

                return false;
            }

            try {
                store?.setItem(CSRF_RELOAD_KEY, '1');
            } catch {
                // The in-memory flag still stops a second reload on this page.
            }

            if (reloadArmed) {
                this.notice = CSRF_NOTICE;

                return false;
            }

            reloadArmed = true;
            reloadImpl();

            return true;
        },
        goHome(url = '/') {
            assignImpl(url);
        },
        csrfToken() {
            const fromForm = this.$refs?.form?.elements?._token?.value;

            if (fromForm) {
                return String(fromForm);
            }

            if (typeof document === 'undefined') {
                return '';
            }

            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        },
        endpoint() {
            return String(this.$refs?.form?.action || this.action || '');
        },
        syncForm() {
            const form = this.$refs?.form;

            if (!form?.elements) {
                return;
            }

            const workshops = form.elements.workshop_option_id;

            if (workshops && typeof workshops.length === 'number') {
                workshops.value = this.workshopId;
            } else if (workshops) {
                workshops.checked = true;
            }

            if (form.elements.answer_option_id) {
                form.elements.answer_option_id.value = this.answerId;
            }
        },
        sendPayload(payload) {
            const url = this.endpoint();

            if (!url) {
                return Promise.reject(new Error('Missing kiosk endpoint'));
            }

            const token = this.csrfToken();
            const body = new URLSearchParams();
            body.set('workshop_option_id', String(payload.workshop_option_id ?? ''));
            body.set('answer_option_id', String(payload.answer_option_id ?? ''));
            body.set('client_uuid', String(payload.id ?? ''));

            if (typeof payload.answered_at === 'string' && payload.answered_at !== '') {
                body.set('answered_at', payload.answered_at);
            }

            if (token !== '') {
                body.set('_token', token);
            }

            return fetchImpl(url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body,
                credentials: 'same-origin',
            });
        },
        rememberFailure(payload) {
            const item = enqueue(payload);
            this.notice = lastStoreOk ? OFFLINE_NOTICE : (corruptKeys.size > 0 ? UNREADABLE_NOTICE : STORAGE_FAILED_NOTICE);
            this.resetChoice();
            this.refreshWaiting();

            return item;
        },
        refreshWaiting() {
            try {
                this.waitingCount = readQueue().length + readParked().length;
            } catch {
                this.waitingCount = 0;
            }

            this.waitingLabel = waitingQueueLabel(this.waitingCount);
        },
        recoverParkedResponses() {
            try {
                recoverParked();
            } catch {
                // Keep parked items in place when recovery cannot write storage.
            }

            this.refreshWaiting();
        },
        retryWaiting() {
            this.recoverParkedResponses();
            this.cancelRetry();

            return this.flushQueue();
        },
        resetChoice() {
            this.sending = false;
            this.workshopId = '';
            this.ratingText = '';
            this.answerId = '';
            this.message = '';
            this.cancelIdleReset();
        },
        finishSuccess() {
            this.sent = true;
            this.resetChoice();

            if (corruptKeys.size > 0) {
                this.notice = UNREADABLE_NOTICE;
            } else if (readQueue().length > 0) {
                this.notice = OFFLINE_NOTICE;
            } else if (readParked().length > 0) {
                this.notice = PARKED_NOTICE;
            } else {
                this.notice = '';
            }

            this.scheduleConfirmationClear();
        },
        async settle(item, outcome, fromQueue) {
            if (outcome.kind === 'saved') {
                if (fromQueue) {
                    removeQueued(item.id);
                }

                clearReloadGuard();

                if (!fromQueue) {
                    this.finishSuccess();
                    await this.flushQueue();
                } else {
                    clearOfflineNotice.call(this);
                }

                this.refreshWaiting();

                return 'continue';
            }

            if (outcome.kind === 'drop') {
                if (fromQueue) {
                    removeQueued(item.id);
                    clearOfflineNotice.call(this);
                } else {
                    this.notice = INVALID_NOTICE;
                    this.resetChoice();
                }

                this.refreshWaiting();

                return 'continue';
            }

            if (outcome.kind === 'unpaired') {
                if (!fromQueue) {
                    enqueue(item);
                    this.resetChoice();
                }

                this.notice = UNPAIRED_NOTICE;
                this.sending = false;
                this.refreshWaiting();
                this.goHome(UNPAIRED_HOME);

                return 'stop';
            }

            if (outcome.kind === 'reload') {
                if (!fromQueue) {
                    enqueue(item);
                    this.resetChoice();
                }

                this.notice = OFFLINE_NOTICE;
                this.sending = false;
                this.refreshWaiting();
                this.requestReload();

                return 'stop';
            }

            if (!fromQueue) {
                enqueue({ ...item, attempts: 1 });

                if (!lastStoreOk) {
                    this.notice = corruptKeys.size > 0 ? UNREADABLE_NOTICE : STORAGE_FAILED_NOTICE;
                    this.resetChoice();
                    this.refreshWaiting();

                    return 'stop';
                }
            }

            const attempts = fromQueue
                ? bumpAttempts(item.id)
                : 1;

            if (attempts >= MAX_ATTEMPTS) {
                try {
                    parkById(item.id);
                } catch {
                    // Leave the item queued when parking itself fails.
                }

                this.notice = readQueue().length > 0 ? OFFLINE_NOTICE : PARKED_NOTICE;
                this.refreshWaiting();

                if (!fromQueue) {
                    this.resetChoice();
                }

                return 'continue';
            }

            this.notice = OFFLINE_NOTICE;
            this.refreshWaiting();

            if (!fromQueue) {
                this.resetChoice();
            }

            this.scheduleRetry(retryDelayMs(attempts, outcome.retryAfter));

            return 'stop';
        },
        async submitCurrent() {
            const item = {
                id: createId(),
                workshop_option_id: this.workshopId,
                answer_option_id: this.answerId,
                attempts: 0,
                answered_at: new Date().toISOString(),
            };
            this.syncForm();

            let outcome;

            try {
                outcome = await classifyResponse(await this.sendPayload(item));
            } catch {
                outcome = { kind: 'retry' };
            }

            await this.settle(item, outcome, false);
        },
        async drainQueue() {
            for (;;) {
                let next;

                try {
                    next = readQueue()[0];
                } catch {
                    this.notice = OFFLINE_NOTICE;

                    return;
                }

                if (!next) {
                    clearOfflineNotice.call(this);
                    this.refreshWaiting();

                    return;
                }

                let outcome;

                try {
                    outcome = await classifyResponse(await this.sendPayload(next));
                } catch {
                    outcome = { kind: 'retry' };
                }

                const action = await this.settle(next, outcome, true);

                if (action === 'stop') {
                    return;
                }
            }
        },
        flushQueue() {
            if (flushPromise) {
                return flushPromise;
            }

            if (retryTimer !== null) {
                return Promise.resolve();
            }

            let markDone;
            const run = new Promise((resolve) => {
                markDone = resolve;
            });
            flushPromise = run;
            this.drainQueue()
                .catch(() => {
                    this.notice = OFFLINE_NOTICE;
                })
                .finally(() => {
                    if (flushPromise === run) {
                        flushPromise = null;
                    }

                    this.refreshWaiting();
                    markDone();
                });

            return run;
        },
        isRatingSelected(text) {
            return ratingKey(this.ratingText) !== '' && ratingKey(this.ratingText) === ratingKey(text);
        },
        chooseWorkshop(workshopId) {
            this.commit({ type: 'workshop', workshopId });
        },
        chooseRating(ratingText) {
            this.commit({ type: 'rating', ratingText });
        },
        commit(choice) {
            if (this.sending) {
                return;
            }

            const next = applyChoice(
                { workshopId: this.workshopId, ratingText: this.ratingText },
                choice,
                this.answers,
            );

            this.workshopId = next.workshopId;
            this.ratingText = next.ratingText;
            this.answerId = next.answerId;
            this.message = next.message;

            if (!next.submit) {
                this.armIdleReset();

                return;
            }

            this.cancelIdleReset();
            this.sending = true;
            this.$nextTick(() => {
                this.pending = this.submitCurrent();
            });
        },
        onSubmit(event) {
            event.preventDefault();

            if (this.sending) {
                return;
            }

            if (this.workshopId && this.answerId) {
                this.sending = true;
                this.pending = this.submitCurrent();

                return;
            }

            this.sending = false;
            this.message = this.workshopId ? 'need-rating' : 'need-workshop';
        },
    };
}
