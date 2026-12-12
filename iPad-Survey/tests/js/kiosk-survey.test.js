import assert from 'node:assert/strict';
import { mock, test } from 'node:test';
import {
    CONFIRMATION_MS,
    OFFLINE_NOTICE,
    QUEUE_STORAGE_KEY,
    applyChoice,
    isSuccessfulResponse,
    kioskSurvey,
} from '../../resources/js/kiosk-survey.js';

const DUTCH_NOTICE = 'Je antwoord is nog niet verzonden. Het is bewaard op dit apparaat en wordt automatisch verstuurd zodra de verbinding terug is.';

const answers = {
    1: [
        { id: 10, text: 'Tevreden' },
        { id: 11, text: 'Ontevreden' },
    ],
    2: [
        { id: 20, text: 'Tevreden' },
        { id: 21, text: 'Slecht' },
    ],
};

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

function okResponse(status = 200, extra = {}) {
    return {
        ok: status >= 200 && status < 300,
        status,
        redirected: false,
        ...extra,
    };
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

    assert.deepEqual(submitted, [{ url: '/kiosk/responses', workshopId: '2', answerId: '20' }]);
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

test('a rating that does not belong to the chosen workshop is rejected', async () => {
    const { component, submitted } = mount();

    component.chooseRating('Slecht');
    component.chooseWorkshop('1');

    assert.deepEqual(submitted, []);
    assert.equal(component.workshopId, '1');
    assert.equal(component.ratingText, '');
    assert.equal(component.message, 'mismatch');
    assert.equal(component.isRatingSelected('Slecht'), false);
    assert.equal(component.notice, '');

    component.chooseRating('Ontevreden');
    await component.pending;

    assert.deepEqual(submitted, [{ url: '/kiosk/responses', workshopId: '1', answerId: '11' }]);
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
        answers: { 7: [{ id: 70, text: 'Tevreden' }] },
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
            answers: {},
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

test('2xx and 3xx responses count as saved answers', () => {
    assert.equal(isSuccessfulResponse({ ok: true, status: 200, redirected: false }), true);
    assert.equal(isSuccessfulResponse({ ok: true, status: 201, redirected: false }), true);
    assert.equal(isSuccessfulResponse({ ok: true, status: 204, redirected: false }), true);
    assert.equal(isSuccessfulResponse({ ok: false, status: 302, redirected: false }), true);
    assert.equal(isSuccessfulResponse({ ok: false, status: 301, redirected: false }), true);
    assert.equal(isSuccessfulResponse({ ok: true, status: 200, redirected: true }), true);
    assert.equal(isSuccessfulResponse({ ok: false, status: 200, redirected: true }), true);
    assert.equal(isSuccessfulResponse({ ok: false, status: 404, redirected: false }), false);
    assert.equal(isSuccessfulResponse({ ok: false, status: 422, redirected: false }), false);
    assert.equal(isSuccessfulResponse({ ok: false, status: 500, redirected: true }), false);
    assert.equal(isSuccessfulResponse({ ok: false, status: 0, redirected: false }), false);
    assert.equal(isSuccessfulResponse(null), false);
});

for (const response of [
    { ok: true, status: 200, redirected: false },
    { ok: true, status: 201, redirected: false },
    { ok: false, status: 302, redirected: false },
    { ok: true, status: 200, redirected: true },
]) {
    test(`fetch status ${response.status}${response.redirected ? ' after a redirect' : ''} saves the answer`, async () => {
        let captured;
        const { component, storage } = mount({
            fetch: async (url, init) => {
                captured = { url, init };

                return response;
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
        assert.equal(component.sent, true);
        assert.equal(component.sending, false);
        assert.equal(component.notice, '');
        assert.equal(storage.getItem(QUEUE_STORAGE_KEY), null);
    });
}

test('a network failure shows the Dutch notice and queues the response', async () => {
    const { component, storage } = mount({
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

for (const status of [422, 500]) {
    test(`HTTP ${status} shows the Dutch notice and queues the response`, async () => {
        const { component, storage } = mount({
            fetch: async () => ({ ok: false, status, redirected: false }),
        });

        component.chooseWorkshop('2');
        component.chooseRating('Slecht');
        await component.pending;

        assert.equal(component.notice, DUTCH_NOTICE);
        assert.equal(component.sent, false);
        const queue = queued(storage);
        assert.equal(queue.length, 1);
        assert.equal(queue[0].workshop_option_id, '2');
        assert.equal(queue[0].answer_option_id, '21');
    });
}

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
        fetch: async () => {
            throw new TypeError('Failed to fetch');
        },
    });

    component.chooseWorkshop('1');
    component.chooseRating('Tevreden');
    await component.pending;

    assert.equal(component.notice, DUTCH_NOTICE);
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
