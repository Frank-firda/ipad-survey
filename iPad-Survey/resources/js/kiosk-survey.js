export const CONFIRMATION_MS = 1000;

export const QUEUE_STORAGE_KEY = 'kiosk-survey.pending-responses';

export const OFFLINE_NOTICE = 'Je antwoord is nog niet verzonden. Het is bewaard op dit apparaat en wordt automatisch verstuurd zodra de verbinding terug is.';

const STORAGE_PROBE_KEY = '__kiosk_survey_probe__';

export function ratingKey(text) {
    return String(text ?? '').trim().toLocaleLowerCase('nl-NL');
}

export function findAnswer(answers, workshopId, ratingText) {
    const options = answers?.[String(workshopId)] ?? [];
    const key = ratingKey(ratingText);

    if (key === '') {
        return null;
    }

    return options.find((option) => ratingKey(option.text) === key) ?? null;
}

/**
 * A visitor can choose a workshop and a rating in either order.
 * The response is ready to save only when both are present and the rating
 * belongs to the chosen workshop.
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

    const match = findAnswer(answers, workshopId, ratingText);

    if (!match) {
        return {
            workshopId,
            ratingText: '',
            answerId: '',
            submit: false,
            message: 'mismatch',
        };
    }

    return {
        workshopId,
        ratingText: match.text,
        answerId: String(match.id),
        submit: true,
        message: '',
    };
}

export function isSuccessfulResponse(response) {
    if (!response || typeof response !== 'object') {
        return false;
    }

    const status = Number(response.status);

    if (response.ok === true) {
        return true;
    }

    if (Number.isFinite(status) && status >= 200 && status < 400) {
        return true;
    }

    return response.redirected === true
        && Number.isFinite(status)
        && status >= 200
        && status < 300;
}

function createId() {
    if (globalThis.crypto?.randomUUID) {
        return globalThis.crypto.randomUUID();
    }

    return `pending-${Date.now()}-${Math.random().toString(16).slice(2)}`;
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
    let resolvedStorage;
    let storageResolved = false;
    let flushPromise = null;
    let onOnline = null;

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

    function readQueue() {
        const store = storage();

        if (!store) {
            return [];
        }

        try {
            const raw = store.getItem(QUEUE_STORAGE_KEY);

            if (!raw) {
                return [];
            }

            const parsed = JSON.parse(raw);

            if (!Array.isArray(parsed)) {
                return [];
            }

            return parsed.filter((item) => item
                && typeof item.id === 'string'
                && item.id !== ''
                && String(item.answer_option_id ?? '') !== '');
        } catch {
            return [];
        }
    }

    function writeQueue(items) {
        const store = storage();

        if (!store) {
            return;
        }

        if (items.length === 0) {
            store.removeItem(QUEUE_STORAGE_KEY);

            return;
        }

        store.setItem(QUEUE_STORAGE_KEY, JSON.stringify(items));
    }

    function enqueue(payload) {
        const item = {
            id: createId(),
            workshop_option_id: String(payload.workshop_option_id ?? ''),
            answer_option_id: String(payload.answer_option_id ?? ''),
        };

        try {
            const queue = readQueue();
            queue.push(item);
            writeQueue(queue);
        } catch {
            // Storage can be missing or full. The notice still tells staff the tap was not dropped.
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

    return {
        sent: Boolean(config.sent),
        workshopId: config.workshopId ? String(config.workshopId) : '',
        ratingText: config.ratingText ? String(config.ratingText) : '',
        answerId: '',
        message: '',
        notice: '',
        sending: false,
        pending: null,
        answers: config.answers ?? {},
        action: config.action ? String(config.action) : '',
        init() {
            if (this.sent) {
                this.scheduleConfirmationClear();
            }

            this.bindOnline();
            this.revealQueuedNotice();
            this.flushQueue();
        },
        destroy() {
            if (onOnline && typeof window !== 'undefined') {
                window.removeEventListener('online', onOnline);
            }

            onOnline = null;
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
                this.flushQueue();
            };
            window.addEventListener('online', onOnline);
        },
        revealQueuedNotice() {
            const queued = readQueue().length > 0;
            const browserOffline = typeof navigator !== 'undefined' && navigator.onLine === false;

            if (queued && browserOffline) {
                this.notice = OFFLINE_NOTICE;
            }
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
            enqueue(payload);
            this.notice = OFFLINE_NOTICE;
            this.sending = false;
            this.workshopId = '';
            this.ratingText = '';
            this.answerId = '';
            this.message = '';
        },
        finishSuccess() {
            this.sent = true;
            this.notice = readQueue().length > 0 ? OFFLINE_NOTICE : '';
            this.workshopId = '';
            this.ratingText = '';
            this.answerId = '';
            this.message = '';
            this.sending = false;
            this.scheduleConfirmationClear();
        },
        async submitCurrent() {
            const payload = {
                workshop_option_id: this.workshopId,
                answer_option_id: this.answerId,
            };
            this.syncForm();

            try {
                const response = await this.sendPayload(payload);

                if (!isSuccessfulResponse(response)) {
                    this.rememberFailure(payload);

                    return;
                }

                this.finishSuccess();
                await this.flushQueue();
            } catch {
                this.rememberFailure(payload);
            }
        },
        async drainQueue() {
            const seen = new Set();

            for (;;) {
                let next;

                try {
                    next = readQueue().find((item) => item?.id && !seen.has(item.id));
                } catch {
                    this.notice = OFFLINE_NOTICE;

                    return;
                }

                if (!next) {
                    this.notice = readQueue().length > 0 ? OFFLINE_NOTICE : '';

                    return;
                }

                seen.add(next.id);

                try {
                    const response = await this.sendPayload(next);

                    if (!isSuccessfulResponse(response)) {
                        this.notice = OFFLINE_NOTICE;

                        return;
                    }
                } catch {
                    this.notice = OFFLINE_NOTICE;

                    return;
                }

                removeQueued(next.id);
            }
        },
        flushQueue() {
            if (flushPromise) {
                return flushPromise;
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
                return;
            }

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
