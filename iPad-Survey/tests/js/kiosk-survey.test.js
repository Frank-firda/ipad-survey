import assert from 'node:assert/strict';
import { mock, test } from 'node:test';
import {
    CONFIRMATION_MS,
    CSRF_RELOAD_KEY,
    IDLE_RESET_MS,
    INVALID_NOTICE,
    MAX_ATTEMPTS,
    OFFLINE_NOTICE,
    PARKED_NOTICE,
    PARKED_STORAGE_KEY,
    QUEUE_STORAGE_KEY,
    STORAGE_FAILED_NOTICE,
    UNREADABLE_NOTICE,
    UNREADABLE_QUEUE_KEY,
    RETRY_MAX_MS,
    UNPAIRED_NOTICE,
    applyChoice,
    kioskSurvey,
    responseWasSaved,
    retryDelayMs,
    waitingQueueLabel,
} from '../../resources/js/kiosk-survey.js';

const DUTCH_NOTICE = 'Je antwoord is nog niet verzonden. Het is bewaard op dit apparaat en wordt automatisch verstuurd zodra de verbinding terug is.';

const answers = [
    { id: 10, text: 'Tevreden' },
    { id: 11, text: 'Ontevreden' },
    { id: 21, text: 'Slecht' },
];

function memoryStorage(initial = {}) {
    const map = new Map(Object.entries(initial));

    return {
        getItem(key) {
            return map.has(key) ? map.get(key) : null;
        },
        setItem(key, value) {
            map.set(String(key), String(value));
        },
        removeItem(key) {
            map.delete(key);
        },
    };
}

function savedResponse(extra = {}) {
    return {
        ok: true,
        status: 201,
        redirected: false,
        async json() {
            return { saved: true, message: 'Je antwoord is opgeslagen.' };
        },
        ...extra,
    };
}

function okResponse() {
    return savedResponse();
}

function formFor(extra = {}) {
    return {
        action: '/kiosk/responses',
        elements: {
            workshop_option_id: { value: '', length: 2 },
            answer_option_id: { value: '' },
            _token: { value: 'csrf-test' },
        },
        ...extra,
    };
}

function mount(extra = {}) {
    const submitted = [];
    const storage = extra.storage ?? memoryStorage();
    const fetchImpl = extra.fetch ?? (async (url, init) => {
        submitted.push({
            url,
            workshopId: init.body.get('workshop_option_id'),
            answerId: init.body.get('answer_option_id'),
        });

        return okResponse();
    });
    const { fetch: _fetch, storage: _storage, form: formOverride, ...config } = extra;
    const component = kioskSurvey({
        sent: false,
        workshopId: '',
        ratingText: '',
        answers,
        ...config,
        fetch: fetchImpl,
        storage,
    });
    const form = formOverride ?? formFor();
    component.$refs = { form };
    component.$nextTick = (callback) => callback();

    return { component, submitted, storage, form };
}

function queued(storage) {
    const raw = storage.getItem(QUEUE_STORAGE_KEY);

    return raw ? JSON.parse(raw) : [];
}

function parked(storage) {
    const raw = storage.getItem(PARKED_STORAGE_KEY);

    return raw ? JSON.parse(raw) : [];
}

async function settle() {
    for (let step = 0; step < 20; step += 1) {
        await Promise.resolve();
    }
}

test('a rating chosen before the workshop submits that workshop’s matching answer', async () => {
    const { component, submitted } = mount();

    component.chooseRating('Tevreden');

    assert.equal(component.workshopId, '');
    assert.equal(component.ratingText, 'Tevreden');
    assert.equal(component.message, '');
    assert.equal(component.isRatingSelected('tevreden'), true);
    assert.equal(component.isRatingSelected('Slecht'), false);
    assert.deepEqual(submitted, []);

    component.chooseWorkshop('2');
    await component.pending;

    assert.deepEqual(submitted, [{ url: '/kiosk/responses', workshopId: '2', answerId: '10' }]);
    assert.equal(component.sent, true);
    assert.equal(component.workshopId, '');
    assert.equal(component.ratingText, '');
    assert.equal(component.message, '');
    assert.equal(component.notice, '');
});

test('a workshop chosen before the rating submits that workshop’s answer', async () => {
    const { component, submitted } = mount();

    component.chooseWorkshop('1');
    component.chooseWorkshop('2');

    assert.equal(component.workshopId, '2');
    assert.equal(component.message, '');
    assert.deepEqual(submitted, []);

    component.chooseRating('  slecht ');
    await component.pending;

    assert.deepEqual(submitted, [{ url: '/kiosk/responses', workshopId: '2', answerId: '21' }]);
    assert.equal(component.sent, true);
    assert.equal(component.ratingText, '');
});

test('changing the rating before a workshop keeps the latest rating', () => {
    let state = { workshopId: '', ratingText: '' };

    state = applyChoice(state, { type: 'rating', ratingText: 'Ontevreden' }, answers);
    state = applyChoice(state, { type: 'rating', ratingText: 'Tevreden' }, answers);
    state = applyChoice(state, { type: 'workshop', workshopId: '1' }, answers);

    assert.equal(state.submit, true);
    assert.equal(state.answerId, '10');
    assert.equal(state.workshopId, '1');
});

test('an unknown rating does not submit until a known option is chosen', async () => {
    const { component, submitted } = mount();

    component.chooseRating('Onbekend');
    component.chooseWorkshop('1');

    assert.deepEqual(submitted, []);
    assert.equal(component.workshopId, '1');
    assert.equal(component.message, '');

    component.chooseRating('Ontevreden');
    await component.pending;

    assert.deepEqual(submitted, [{ url: '/kiosk/responses', workshopId: '1', answerId: '11' }]);
});

test('slecht is valid for every workshop on the instance', async () => {
    const { component, submitted } = mount();

    component.chooseRating('Slecht');
    component.chooseWorkshop('1');
    await component.pending;

    assert.deepEqual(submitted, [{ url: '/kiosk/responses', workshopId: '1', answerId: '21' }]);
    assert.equal(component.message, '');
});

test('a second tap does not submit another response while the first is saving', async () => {
    let release;
    const gate = new Promise((resolve) => {
        release = resolve;
    });
    const { component, submitted } = mount({
        fetch: async (url, init) => {
            await gate;
            submitted.push({
                url,
                workshopId: init.body.get('workshop_option_id'),
                answerId: init.body.get('answer_option_id'),
            });

            return okResponse();
        },
    });

    component.chooseWorkshop('1');
    component.chooseRating('Tevreden');
    component.chooseRating('Ontevreden');
    component.chooseWorkshop('2');

    assert.equal(component.sending, true);
    assert.deepEqual(submitted, []);

    release();
    await component.pending;

    assert.deepEqual(submitted, [{ url: '/kiosk/responses', workshopId: '1', answerId: '10' }]);
});

test('one workshop is checked without rewriting its value', async () => {
    const submitted = [];
    const component = kioskSurvey({
        sent: false,
        workshopId: '',
        ratingText: 'Tevreden',
        answers: [{ id: 70, text: 'Tevreden' }],
        storage: memoryStorage(),
        fetch: async (url, init) => {
            submitted.push({
                checked: workshop.checked,
                workshopValue: workshop.value,
                answerId: form.elements.answer_option_id.value,
                bodyAnswer: init.body.get('answer_option_id'),
            });

            return okResponse();
        },
    });
    const workshop = { value: '7', checked: false };
    const form = {
        action: '/kiosk/responses',
        elements: {
            workshop_option_id: workshop,
            answer_option_id: { value: '' },
            _token: { value: 'csrf-test' },
        },
    };
    component.$refs = { form };
    component.$nextTick = (callback) => callback();

    component.chooseWorkshop('7');
    await component.pending;

    assert.deepEqual(submitted, [{ checked: true, workshopValue: '7', answerId: '70', bodyAnswer: '70' }]);
});

test('submitting with only one choice is blocked', () => {
    const { component } = mount();
    const event = {
        prevented: false,
        preventDefault() {
            this.prevented = true;
        },
    };

    component.onSubmit(event);

    assert.equal(event.prevented, true);
    assert.equal(component.message, 'need-workshop');

    component.chooseWorkshop('1');
    event.prevented = false;
    component.onSubmit(event);

    assert.equal(event.prevented, true);
    assert.equal(component.message, 'need-rating');
    assert.equal(component.sending, false);
});

test('a completed native submit stays on the kiosk and is sent with fetch', async () => {
    const { component, submitted } = mount();
    const event = {
        prevented: false,
        preventDefault() {
            this.prevented = true;
        },
    };

    component.chooseWorkshop('1');
    component.answerId = '10';
    component.onSubmit(event);
    await component.pending;

    assert.equal(event.prevented, true);
    assert.deepEqual(submitted, [{ url: '/kiosk/responses', workshopId: '1', answerId: '10' }]);
    assert.equal(component.sent, true);
});

test('the confirmation overlay stays up for one second', () => {
    assert.equal(CONFIRMATION_MS, 1000);
    mock.timers.enable({ apis: ['setTimeout'] });

    try {
        const component = kioskSurvey({
            sent: true,
            workshopId: '',
            ratingText: '',
            answers: [],
            storage: memoryStorage(),
        });
        component.$refs = { form: formFor() };
        component.init();

        assert.equal(component.sent, true);
        mock.timers.tick(999);
        assert.equal(component.sent, true);
        mock.timers.tick(1);
        assert.equal(component.sent, false);
        assert.equal(component.workshopId, '');
        assert.equal(component.ratingText, '');
    } finally {
        mock.timers.reset();
    }
});

test('a saved answer keeps the checkmark up for one second', async () => {
    mock.timers.enable({ apis: ['setTimeout'] });

    try {
        const { component } = mount();

        component.chooseWorkshop('1');
        component.chooseRating('Tevreden');
        await component.pending;

        assert.equal(component.sent, true);
        mock.timers.tick(999);
        assert.equal(component.sent, true);
        mock.timers.tick(1);
        assert.equal(component.sent, false);
    } finally {
        mock.timers.reset();
    }
});

test('HTTP 200 or 201 counts as stored only when saved is true and the response is not a redirect', async () => {
    assert.equal(await responseWasSaved({
        status: 201,
        async json() {
            return { saved: true };
        },
    }), true);
    assert.equal(await responseWasSaved({
        status: 200,
        redirected: false,
        async json() {
            return { saved: true };
        },
    }), true);
    assert.equal(await responseWasSaved({
        status: 201,
        async json() {
            return { saved: false };
        },
    }), false);
    assert.equal(await responseWasSaved({
        status: 201,
        async json() {
            return {};
        },
    }), false);
    assert.equal(await responseWasSaved({
        status: 200,
        ok: true,
        redirected: true,
        async json() {
            return { saved: true };
        },
    }), false);
    assert.equal(await responseWasSaved({
        status: 200,
        ok: true,
        async json() {
            throw new Error('html');
        },
    }), false);
    assert.equal(await responseWasSaved({
        status: 302,
        redirected: false,
        async json() {
            return { saved: true };
        },
    }), false);
    assert.equal(await responseWasSaved(null), false);
});

test('a 201 response with saved true stores the answer', async () => {
    let captured;
    const { component, storage } = mount({
        fetch: async (url, init) => {
            captured = { url, init };

            return savedResponse();
        },
    });

    component.chooseWorkshop('1');
    component.chooseRating('Tevreden');
    await component.pending;

    assert.equal(captured.url, '/kiosk/responses');
    assert.equal(captured.init.method, 'POST');
    assert.equal(captured.init.credentials, 'same-origin');
    assert.equal(captured.init.headers.Accept, 'application/json');
    assert.equal(captured.init.headers['X-CSRF-TOKEN'], 'csrf-test');
    assert.equal(captured.init.headers['X-Requested-With'], 'XMLHttpRequest');
    assert.equal(captured.init.body.get('_token'), 'csrf-test');
    assert.equal(captured.init.body.get('workshop_option_id'), '1');
    assert.equal(captured.init.body.get('answer_option_id'), '10');
    assert.match(
        captured.init.body.get('client_uuid'),
        /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i,
    );
    assert.equal(component.sent, true);
    assert.equal(component.sending, false);
    assert.equal(component.notice, '');
    assert.equal(storage.getItem(QUEUE_STORAGE_KEY), null);
});

test('a 200 response with saved true stores the answer', async () => {
    const { component, storage } = mount({
        fetch: async () => ({
            status: 200,
            ok: true,
            redirected: false,
            async json() {
                return { saved: true };
            },
        }),
    });

    component.chooseWorkshop('1');
    component.chooseRating('Tevreden');
    await component.pending;

    assert.equal(component.sent, true);
    assert.equal(component.notice, '');
    assert.equal(storage.getItem(QUEUE_STORAGE_KEY), null);
    assert.equal(storage.getItem(PARKED_STORAGE_KEY), null);
});

for (const response of [
    { status: 200, ok: true, redirected: false, async json() { return { saved: false }; } },
    { status: 200, ok: true, redirected: true, async json() { return { saved: true }; } },
    { status: 200, ok: true, redirected: true, async json() { throw new Error('html'); } },
    { status: 302, ok: false, redirected: false, async json() { return { saved: true }; } },
    { status: 201, ok: true, redirected: false, async json() { return { saved: false }; } },
]) {
    test(`status ${response.status}${response.redirected ? ' after a redirect' : ''} is not treated as saved`, async () => {
        const scheduled = [];
        const { component, storage } = mount({
            schedule(fn, delay) {
                scheduled.push({ fn, delay });

                return { id: scheduled.length };
            },
            fetch: async () => response,
        });

        component.chooseWorkshop('1');
        component.chooseRating('Tevreden');
        await component.pending;

        assert.equal(component.sent, false);
        assert.equal(component.notice, DUTCH_NOTICE);
        assert.equal(queued(storage).length, 1);
        assert.equal(scheduled.length, 1);
    });
}

test('a network failure shows the Dutch notice and queues the response', async () => {
    const { component, storage } = mount({
        schedule(fn, delay) {
            return { fn, delay };
        },
        fetch: async () => {
            throw new TypeError('Failed to fetch');
        },
    });

    component.chooseWorkshop('1');
    component.chooseRating('Tevreden');
    await component.pending;

    assert.equal(OFFLINE_NOTICE, DUTCH_NOTICE);
    assert.equal(component.notice, DUTCH_NOTICE);
    assert.equal(component.sent, false);
    assert.equal(component.sending, false);
    assert.equal(component.workshopId, '');
    assert.equal(component.ratingText, '');

    const queue = queued(storage);
    assert.equal(queue.length, 1);
    assert.equal(queue[0].workshop_option_id, '1');
    assert.equal(queue[0].answer_option_id, '10');
    assert.equal(typeof queue[0].id, 'string');
});

test('HTTP 422 drops that answer and does not queue it', async () => {
    const { component, storage } = mount({
        fetch: async () => ({
            status: 422,
            async json() {
                return { message: 'De gekozen optie is niet geldig. Probeer het opnieuw.' };
            },
        }),
    });

    component.chooseWorkshop('2');
    component.chooseRating('Slecht');
    await component.pending;

    assert.equal(component.sent, false);
    assert.equal(component.notice, INVALID_NOTICE);
    assert.equal(storage.getItem(QUEUE_STORAGE_KEY), null);
});

test('a failed send still shows the notice when storage is unavailable', async () => {
    const storage = {
        getItem() {
            throw new Error('denied');
        },
        setItem() {
            throw new Error('denied');
        },
        removeItem() {
            throw new Error('denied');
        },
    };
    const { component } = mount({
        storage,
        schedule(fn, delay) {
            return { fn, delay };
        },
        fetch: async () => {
            throw new TypeError('Failed to fetch');
        },
    });

    component.chooseWorkshop('1');
    component.chooseRating('Tevreden');
    await component.pending;

    assert.equal(component.notice, STORAGE_FAILED_NOTICE);
    assert.equal(component.sent, false);
    assert.equal(component.sending, false);
});

test('queued responses are sent on startup and the notice is cleared', async () => {
    const storage = memoryStorage({
        [QUEUE_STORAGE_KEY]: JSON.stringify([
            { id: 'queued-1', workshop_option_id: '2', answer_option_id: '21' },
        ]),
    });
    let captured;
    const { component } = mount({
        storage,
        fetch: async (url, init) => {
            captured = init;

            return okResponse(200);
        },
    });

    const innerFlush = component.flushQueue.bind(component);
    let flushing;
    component.flushQueue = () => {
        flushing = innerFlush();

        return flushing;
    };
    component.init();
    await flushing;

    assert.equal(captured.headers.Accept, 'application/json');
    assert.equal(captured.headers['X-CSRF-TOKEN'], 'csrf-test');
    assert.equal(captured.body.get('workshop_option_id'), '2');
    assert.equal(captured.body.get('answer_option_id'), '21');
    assert.equal(captured.body.get('_token'), 'csrf-test');
    assert.equal(storage.getItem(QUEUE_STORAGE_KEY), null);
    assert.equal(component.notice, '');
});

test('the online event flushes the queue once and clears the notice', async () => {
    let online = false;
    let calls = 0;
    const events = new EventTarget();
    const previousWindow = globalThis.window;
    globalThis.window = events;

    try {
        const { component, storage } = mount({
            fetch: async () => {
                calls += 1;

                if (!online) {
                    throw new TypeError('Failed to fetch');
                }

                return okResponse(200);
            },
        });
        component.init();
        component.chooseWorkshop('1');
        component.chooseRating('Tevreden');
        await component.pending;

        assert.equal(calls, 1);
        assert.equal(component.notice, DUTCH_NOTICE);
        assert.equal(queued(storage).length, 1);
        assert.equal(component.sent, false);

        let retry;
        events.addEventListener('online', () => {
            retry = component.flushQueue();
        });
        online = true;
        events.dispatchEvent(new Event('online'));
        await retry;

        assert.equal(calls, 2);
        assert.equal(storage.getItem(QUEUE_STORAGE_KEY), null);
        assert.equal(component.notice, '');
    } finally {
        if (previousWindow === undefined) {
            delete globalThis.window;
        } else {
            globalThis.window = previousWindow;
        }
    }
});

test('a queue flush does not run twice at the same time', async () => {
    let release;
    const gate = new Promise((resolve) => {
        release = resolve;
    });
    let calls = 0;
    const storage = memoryStorage({
        [QUEUE_STORAGE_KEY]: JSON.stringify([
            { id: 'queued-1', workshop_option_id: '1', answer_option_id: '10' },
        ]),
    });
    const { component } = mount({
        storage,
        fetch: async () => {
            calls += 1;
            await gate;

            return okResponse(200);
        },
    });

    const first = component.flushQueue();
    const second = component.flushQueue();

    assert.equal(first, second);
    release();
    await first;

    assert.equal(calls, 1);
    assert.equal(storage.getItem(QUEUE_STORAGE_KEY), null);
    assert.equal(component.notice, '');
});

test('responses queued during a flush are still delivered', async () => {
    let release;
    const gate = new Promise((resolve) => {
        release = resolve;
    });
    const sent = [];
    const storage = memoryStorage({
        [QUEUE_STORAGE_KEY]: JSON.stringify([
            { id: 'queued-1', workshop_option_id: '1', answer_option_id: '10' },
        ]),
    });
    const { component } = mount({
        storage,
        fetch: async (url, init) => {
            const answerId = init.body.get('answer_option_id');
            sent.push(answerId);

            if (sent.length === 1) {
                await gate;
            }

            return okResponse(200);
        },
    });

    const flushing = component.flushQueue();
    component.rememberFailure({ workshop_option_id: '2', answer_option_id: '21' });
    release();
    await flushing;

    assert.deepEqual(sent, ['10', '21']);
    assert.equal(storage.getItem(QUEUE_STORAGE_KEY), null);
    assert.equal(component.notice, '');
});

test('retry delays grow exponentially, stay capped, and honor Retry-After', () => {
    assert.equal(retryDelayMs(1), 1000);
    assert.equal(retryDelayMs(2), 2000);
    assert.equal(retryDelayMs(3), 4000);
    assert.equal(retryDelayMs(6), RETRY_MAX_MS);
    assert.equal(retryDelayMs(1, '5'), 5000);
    assert.equal(retryDelayMs(4, '2'), 2000);
});

test('a server error keeps the answer and retries with backoff', async () => {
    const scheduled = [];
    const ids = [];
    let calls = 0;
    const { component, storage } = mount({
        schedule(fn, delay) {
            const handle = { fn, delay };
            scheduled.push(handle);

            return handle;
        },
        fetch: async (url, init) => {
            calls += 1;
            ids.push(init.body.get('client_uuid'));

            if (calls < 3) {
                return {
                    status: 503,
                    async json() {
                        return { saved: false };
                    },
                };
            }

            return savedResponse();
        },
    });

    component.chooseWorkshop('1');
    component.chooseRating('Tevreden');
    await component.pending;

    assert.equal(calls, 1);
    assert.equal(component.sent, false);
    assert.equal(component.notice, DUTCH_NOTICE);
    assert.equal(queued(storage).length, 1);
    assert.equal(queued(storage)[0].id, ids[0]);
    assert.equal(scheduled.length, 1);
    assert.equal(scheduled[0].delay, 1000);

    scheduled[0].fn();
    await settle();

    assert.equal(calls, 2);
    assert.equal(scheduled[1].delay, 2000);
    assert.equal(ids[1], ids[0]);

    scheduled[1].fn();
    await settle();

    assert.equal(calls, 3);
    assert.equal(ids[2], ids[0]);
    assert.notEqual(ids[0], '');
    assert.equal(storage.getItem(QUEUE_STORAGE_KEY), null);
    assert.equal(component.notice, '');
});

test('HTTP 429 waits for Retry-After before the same answer is sent again', async () => {
    const scheduled = [];
    const ids = [];
    const { component } = mount({
        schedule(fn, delay) {
            const handle = { fn, delay };
            scheduled.push(handle);

            return handle;
        },
        fetch: async (url, init) => {
            ids.push(init.body.get('client_uuid'));

            if (ids.length === 1) {
                return {
                    status: 429,
                    headers: {
                        get(name) {
                            return String(name).toLowerCase() === 'retry-after' ? '3' : null;
                        },
                    },
                    async json() {
                        return { saved: false };
                    },
                };
            }

            return savedResponse();
        },
    });

    component.chooseWorkshop('1');
    component.chooseRating('Tevreden');
    await component.pending;

    assert.equal(ids.length, 1);
    assert.equal(scheduled.length, 1);
    assert.equal(scheduled[0].delay, 3000);
    assert.equal(component.sent, false);

    scheduled[0].fn();
    await settle();

    assert.deepEqual(ids, [ids[0], ids[0]]);
    assert.equal(component.notice, '');
});

test('a network error retries the same client_uuid after backoff', async () => {
    const scheduled = [];
    const ids = [];
    let online = false;
    const { component, storage } = mount({
        schedule(fn, delay) {
            const handle = { fn, delay };
            scheduled.push(handle);

            return handle;
        },
        fetch: async (url, init) => {
            ids.push(init.body.get('client_uuid'));

            if (!online) {
                throw new TypeError('Failed to fetch');
            }

            return savedResponse();
        },
    });

    component.chooseWorkshop('1');
    component.chooseRating('Tevreden');
    await component.pending;

    assert.equal(component.notice, DUTCH_NOTICE);
    assert.equal(queued(storage)[0].id, ids[0]);
    assert.equal(scheduled[0].delay, 1000);

    online = true;
    scheduled[0].fn();
    await settle();

    assert.equal(ids[1], ids[0]);
    assert.equal(storage.getItem(QUEUE_STORAGE_KEY), null);
    assert.equal(component.notice, '');
});

test('HTTP 419 reloads once and keeps the queued answer', async () => {
    const session = memoryStorage();
    const reloads = [];
    const storage = memoryStorage();
    const fetch = async () => ({
        status: 419,
        async json() {
            return { message: 'CSRF token mismatch.' };
        },
    });
    const first = mount({
        storage,
        sessionStorage: session,
        reload() {
            reloads.push('first');
        },
        fetch,
    });

    first.component.chooseWorkshop('1');
    first.component.chooseRating('Tevreden');
    await first.component.pending;

    assert.deepEqual(reloads, ['first']);
    assert.equal(session.getItem(CSRF_RELOAD_KEY), '1');
    assert.equal(queued(storage).length, 1);
    assert.equal(first.component.sent, false);

    const second = mount({
        storage,
        sessionStorage: session,
        reload() {
            reloads.push('second');
        },
        fetch,
    });
    const flushing = second.component.flushQueue();
    await flushing;

    assert.deepEqual(reloads, ['first']);
    assert.equal(queued(storage).length, 1);
    assert.equal(second.component.notice, 'De sessie is verlopen. Vernieuw de pagina om verder te gaan.');
});

test('HTTP 409 shows that the iPad is niet gekoppeld and opens /', async () => {
    const visits = [];
    const { component, storage } = mount({
        assign(url) {
            visits.push(url);
        },
        fetch: async () => ({
            status: 409,
            async json() {
                return { saved: false, message: 'Deze iPad is niet gekoppeld of niet actief.' };
            },
        }),
    });

    component.chooseWorkshop('1');
    component.chooseRating('Tevreden');
    await component.pending;

    assert.equal(component.sent, false);
    assert.equal(component.notice, UNPAIRED_NOTICE);
    assert.match(component.notice, /niet gekoppeld/);
    assert.deepEqual(visits, ['/?ontkoppeld=1']);
    assert.equal(queued(storage).length, 1);
});

test('HTTP 422 drops the invalid queued answer and continues with the next', async () => {
    const storage = memoryStorage({
        [QUEUE_STORAGE_KEY]: JSON.stringify([
            { id: 'bad-answer', workshop_option_id: '1', answer_option_id: '10', attempts: 0 },
            { id: 'good-answer', workshop_option_id: '2', answer_option_id: '21', attempts: 0 },
        ]),
    });
    const sent = [];
    const { component } = mount({
        storage,
        fetch: async (url, init) => {
            const id = init.body.get('client_uuid');
            sent.push(id);

            if (id === 'bad-answer') {
                return {
                    status: 422,
                    async json() {
                        return { message: 'Dit antwoord is niet geldig. Probeer het opnieuw.' };
                    },
                };
            }

            return savedResponse();
        },
    });

    await component.flushQueue();

    assert.deepEqual(sent, ['bad-answer', 'good-answer']);
    assert.equal(storage.getItem(QUEUE_STORAGE_KEY), null);
    assert.equal(component.notice, '');
    assert.equal(component.sent, false);
});

test('answered_at is sent with the original tap time on every attempt', async () => {
    const bodies = [];
    const scheduled = [];
    const { component, storage } = mount({
        schedule(fn, delay) {
            scheduled.push({ fn, delay });

            return { fn, delay };
        },
        fetch: async (url, init) => {
            bodies.push(init);

            if (bodies.length === 1) {
                return {
                    status: 503,
                    async json() {
                        return { saved: false };
                    },
                };
            }

            return savedResponse();
        },
    });

    component.chooseWorkshop('1');
    component.chooseRating('Tevreden');
    await component.pending;

    const stored = queued(storage)[0];
    assert.match(stored.answered_at, /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/);
    assert.equal(bodies[0].credentials, 'same-origin');
    assert.equal(bodies[0].body.get('answered_at'), stored.answered_at);

    scheduled[0].fn();
    await settle();

    assert.equal(bodies[1].credentials, 'same-origin');
    assert.equal(bodies[1].body.get('answered_at'), stored.answered_at);
    assert.equal(bodies[1].body.get('client_uuid'), bodies[0].body.get('client_uuid'));
    assert.equal(storage.getItem(QUEUE_STORAGE_KEY), null);
});

for (const failure of ['503', '429', 'network']) {
    test(`the 10th ${failure} failure parks the answer and still sends the next one`, async () => {
        const storage = memoryStorage({
            [QUEUE_STORAGE_KEY]: JSON.stringify([
                {
                    id: 'stuck-answer',
                    workshop_option_id: '1',
                    answer_option_id: '10',
                    attempts: MAX_ATTEMPTS - 1,
                    answered_at: '2026-12-14T12:00:00.000Z',
                },
                {
                    id: 'next-answer',
                    workshop_option_id: '2',
                    answer_option_id: '21',
                    attempts: 0,
                    answered_at: '2026-12-14T12:01:00.000Z',
                },
            ]),
        });
        const sent = [];
        const { component } = mount({
            storage,
            fetch: async (url, init) => {
                const id = init.body.get('client_uuid');
                sent.push({
                    id,
                    answeredAt: init.body.get('answered_at'),
                    credentials: init.credentials,
                });

                if (id !== 'stuck-answer') {
                    return savedResponse();
                }

                if (failure === 'network') {
                    throw new TypeError('Failed to fetch');
                }

                return {
                    status: Number(failure),
                    headers: failure === '429'
                        ? { get: () => '1' }
                        : undefined,
                    async json() {
                        return { saved: false };
                    },
                };
            },
        });

        await component.flushQueue();

        assert.deepEqual(sent.map((call) => call.id), ['stuck-answer', 'next-answer']);
        assert.equal(sent[0].answeredAt, '2026-12-14T12:00:00.000Z');
        assert.equal(sent[1].answeredAt, '2026-12-14T12:01:00.000Z');
        assert.equal(sent[0].credentials, 'same-origin');
        assert.equal(sent[1].credentials, 'same-origin');
        assert.equal(storage.getItem(QUEUE_STORAGE_KEY), null);
        assert.deepEqual(parked(storage), [{
            id: 'stuck-answer',
            workshop_option_id: '1',
            answer_option_id: '10',
            attempts: MAX_ATTEMPTS,
            answered_at: '2026-12-14T12:00:00.000Z',
        }]);
        assert.equal(component.notice, PARKED_NOTICE);
        assert.match(component.notice, /nog niet verzonden/);
        assert.equal(component.sent, false);
        assert.equal(component.waitingCount, 1);
        assert.equal(component.waitingLabel, '1 antwoord wacht op verzending');
    });
}

test('parked responses are recovered to pending on startup and resent with the same ids', async () => {
    const storage = memoryStorage({
        [PARKED_STORAGE_KEY]: JSON.stringify([
            {
                id: 'parked-1',
                workshop_option_id: '2',
                answer_option_id: '21',
                attempts: MAX_ATTEMPTS,
                answered_at: '2026-12-14T12:00:00.000Z',
            },
            {
                id: 'parked-2',
                workshop_option_id: '1',
                answer_option_id: '10',
                attempts: MAX_ATTEMPTS,
                answered_at: '2026-12-14T12:05:00.000Z',
            },
        ]),
    });
    const sent = [];
    const { component } = mount({
        storage,
        fetch: async (url, init) => {
            sent.push({
                id: init.body.get('client_uuid'),
                answeredAt: init.body.get('answered_at'),
                workshopId: init.body.get('workshop_option_id'),
                answerId: init.body.get('answer_option_id'),
            });

            return savedResponse();
        },
    });

    const innerFlush = component.flushQueue.bind(component);
    let flushing;
    component.flushQueue = () => {
        flushing = innerFlush();

        return flushing;
    };
    component.init();
    await flushing;

    assert.deepEqual(sent, [
        {
            id: 'parked-1',
            answeredAt: '2026-12-14T12:00:00.000Z',
            workshopId: '2',
            answerId: '21',
        },
        {
            id: 'parked-2',
            answeredAt: '2026-12-14T12:05:00.000Z',
            workshopId: '1',
            answerId: '10',
        },
    ]);
    assert.equal(storage.getItem(PARKED_STORAGE_KEY), null);
    assert.equal(storage.getItem(QUEUE_STORAGE_KEY), null);
    assert.equal(component.waitingCount, 0);
    assert.equal(component.notice, '');
});

test('parked responses move back to pending before a failed resend', async () => {
    const storage = memoryStorage({
        [PARKED_STORAGE_KEY]: JSON.stringify([
            {
                id: 'parked-keep',
                workshop_option_id: '1',
                answer_option_id: '10',
                attempts: MAX_ATTEMPTS,
                answered_at: '2026-12-14T13:00:00.000Z',
            },
        ]),
    });
    const { component } = mount({
        storage,
        schedule(fn, delay) {
            return { fn, delay };
        },
        fetch: async () => {
            throw new TypeError('Failed to fetch');
        },
    });

    component.recoverParkedResponses();

    assert.equal(storage.getItem(PARKED_STORAGE_KEY), null);
    assert.deepEqual(queued(storage), [{
        id: 'parked-keep',
        workshop_option_id: '1',
        answer_option_id: '10',
        attempts: 0,
        answered_at: '2026-12-14T13:00:00.000Z',
    }]);
    assert.equal(component.waitingCount, 1);
    assert.equal(component.waitingLabel, waitingQueueLabel(1));

    await component.flushQueue();

    assert.equal(queued(storage)[0].id, 'parked-keep');
    assert.equal(queued(storage)[0].answered_at, '2026-12-14T13:00:00.000Z');
    assert.equal(component.waitingCount, 1);
});

test('the online event recovers parked responses and resends the original payload', async () => {
    const events = new EventTarget();
    const previousWindow = globalThis.window;
    globalThis.window = events;
    let online = false;
    const sent = [];
    const storage = memoryStorage({
        [PARKED_STORAGE_KEY]: JSON.stringify([
            {
                id: 'parked-online',
                workshop_option_id: '2',
                answer_option_id: '11',
                attempts: MAX_ATTEMPTS,
                answered_at: '2026-12-14T14:00:00.000Z',
            },
        ]),
    });

    try {
        const { component } = mount({
            storage,
            fetch: async (url, init) => {
                sent.push({
                    id: init.body.get('client_uuid'),
                    answeredAt: init.body.get('answered_at'),
                });

                if (!online) {
                    throw new TypeError('Failed to fetch');
                }

                return savedResponse();
            },
        });
        component.init();
        await settle();

        assert.equal(parked(storage).length, 0);
        assert.equal(queued(storage)[0].id, 'parked-online');
        assert.equal(component.waitingCount, 1);
        assert.equal(component.waitingLabel, '1 antwoord wacht op verzending');

        online = true;
        events.dispatchEvent(new Event('online'));
        await settle();

        assert.deepEqual(sent.at(-1), {
            id: 'parked-online',
            answeredAt: '2026-12-14T14:00:00.000Z',
        });
        assert.equal(storage.getItem(QUEUE_STORAGE_KEY), null);
        assert.equal(storage.getItem(PARKED_STORAGE_KEY), null);
        assert.equal(component.waitingCount, 0);
    } finally {
        if (previousWindow === undefined) {
            delete globalThis.window;
        } else {
            globalThis.window = previousWindow;
        }
    }
});

test('the waiting indicator counts pending and parked answers', async () => {
    const scheduled = [];
    const { component, storage } = mount({
        schedule(fn, delay) {
            scheduled.push({ fn, delay });

            return { fn, delay };
        },
        fetch: async () => {
            throw new TypeError('Failed to fetch');
        },
    });

    assert.equal(component.waitingCount, 0);
    assert.equal(waitingQueueLabel(3), '3 antwoorden wachten op verzending');

    component.chooseWorkshop('1');
    component.chooseRating('Tevreden');
    await component.pending;

    assert.equal(queued(storage).length, 1);
    assert.equal(component.waitingCount, 1);
    assert.equal(component.waitingLabel, '1 antwoord wacht op verzending');

    component.rememberFailure({
        id: 'queued-2',
        workshop_option_id: '2',
        answer_option_id: '21',
        answered_at: '2026-12-14T15:00:00.000Z',
    });
    component.rememberFailure({
        id: 'queued-3',
        workshop_option_id: '1',
        answer_option_id: '11',
        answered_at: '2026-12-14T15:01:00.000Z',
    });

    assert.equal(component.waitingCount, 3);
    assert.equal(component.waitingLabel, '3 antwoorden wachten op verzending');
});

test('an unreadable queue is kept for recovery and staff see a Dutch warning', async () => {
    const storage = memoryStorage({
        [QUEUE_STORAGE_KEY]: '{niet-json',
    });
    const { component } = mount({ storage });

    component.init();

    assert.equal(storage.getItem(QUEUE_STORAGE_KEY), '{niet-json');
    assert.equal(storage.getItem(UNREADABLE_QUEUE_KEY), '{niet-json');
    assert.equal(component.notice, UNREADABLE_NOTICE);

    component.chooseWorkshop('1');
    component.chooseRating('Tevreden');
    await component.pending;

    assert.equal(storage.getItem(QUEUE_STORAGE_KEY), '{niet-json');
    assert.equal(component.notice, UNREADABLE_NOTICE);
});

test('a full storage does not claim that the answer was saved on the device', async () => {
    const storage = {
        getItem() {
            return null;
        },
        setItem() {
            const error = new Error('quota');
            error.name = 'QuotaExceededError';
            throw error;
        },
        removeItem() {},
    };
    const { component } = mount({
        storage,
        fetch: async () => {
            throw new TypeError('Failed to fetch');
        },
    });

    component.chooseWorkshop('1');
    component.chooseRating('Tevreden');
    await component.pending;

    assert.equal(component.notice, STORAGE_FAILED_NOTICE);
    assert.notEqual(component.notice, OFFLINE_NOTICE);
});

test('an unfinished choice is cleared after 20 seconds without a tap', () => {
    const timers = [];
    const { component } = mount({
        idleSchedule(fn, delay) {
            const timer = { fn, delay };
            timers.push(timer);

            return timer;
        },
        clearIdleTimer(timer) {
            const index = timers.indexOf(timer);

            if (index >= 0) {
                timers.splice(index, 1);
            }
        },
    });

    component.chooseWorkshop('1');

    assert.equal(component.workshopId, '1');
    assert.equal(timers.at(-1)?.delay, IDLE_RESET_MS);

    timers.at(-1).fn();

    assert.equal(component.workshopId, '');
    assert.equal(component.ratingText, '');
});
