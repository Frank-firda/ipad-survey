import assert from 'node:assert/strict';
import { mock, test } from 'node:test';
import { applyChoice, kioskSurvey } from '../../resources/js/kiosk-survey.js';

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

function mount(extra = {}) {
    const submitted = [];
    const component = kioskSurvey({
        sent: false,
        workshopId: '',
        ratingText: '',
        answers,
        ...extra,
    });
    const form = {
        elements: {
            workshop_option_id: { value: '', length: 2 },
            answer_option_id: { value: '' },
        },
        requestSubmit() {
            const event = {
                prevented: false,
                preventDefault() {
                    this.prevented = true;
                },
            };
            component.onSubmit(event);
            if (event.prevented) {
                throw new Error('The completed choice was blocked.');
            }
            submitted.push({
                workshopId: form.elements.workshop_option_id.value,
                answerId: form.elements.answer_option_id.value,
            });
        },
    };
    component.$refs = { form };
    component.$nextTick = (callback) => callback();

    return { component, submitted };
}

test('a rating chosen before the workshop submits that workshop’s matching answer', () => {
    const { component, submitted } = mount();

    component.chooseRating('Tevreden');

    assert.equal(component.workshopId, '');
    assert.equal(component.ratingText, 'Tevreden');
    assert.equal(component.message, 'hint');
    assert.equal(component.isRatingSelected('tevreden'), true);
    assert.equal(component.isRatingSelected('Slecht'), false);
    assert.deepEqual(submitted, []);

    component.chooseWorkshop('2');

    assert.deepEqual(submitted, [{ workshopId: '2', answerId: '20' }]);
    assert.equal(component.ratingText, 'Tevreden');
    assert.equal(component.message, '');
});

test('a workshop chosen before the rating submits that workshop’s answer', () => {
    const { component, submitted } = mount();

    component.chooseWorkshop('1');
    component.chooseWorkshop('2');

    assert.equal(component.workshopId, '2');
    assert.equal(component.message, '');
    assert.deepEqual(submitted, []);

    component.chooseRating('  slecht ');

    assert.deepEqual(submitted, [{ workshopId: '2', answerId: '21' }]);
    assert.equal(component.ratingText, 'Slecht');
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

test('a rating that does not belong to the chosen workshop is rejected', () => {
    const { component, submitted } = mount();

    component.chooseRating('Slecht');
    component.chooseWorkshop('1');

    assert.deepEqual(submitted, []);
    assert.equal(component.workshopId, '1');
    assert.equal(component.ratingText, '');
    assert.equal(component.message, 'mismatch');
    assert.equal(component.isRatingSelected('Slecht'), false);

    component.chooseRating('Ontevreden');

    assert.deepEqual(submitted, [{ workshopId: '1', answerId: '11' }]);
});

test('a second tap does not submit another response while the first is saving', () => {
    const { component, submitted } = mount();

    component.chooseWorkshop('1');
    component.chooseRating('Tevreden');
    component.chooseRating('Ontevreden');
    component.chooseWorkshop('2');

    assert.deepEqual(submitted, [{ workshopId: '1', answerId: '10' }]);
});

test('one workshop is checked without rewriting its value', () => {
    const submitted = [];
    const component = kioskSurvey({
        sent: false,
        workshopId: '',
        ratingText: 'Tevreden',
        answers: { 7: [{ id: 70, text: 'Tevreden' }] },
    });
    const workshop = { value: '7', checked: false };
    const form = {
        elements: {
            workshop_option_id: workshop,
            answer_option_id: { value: '' },
        },
        requestSubmit() {
            submitted.push({
                checked: workshop.checked,
                workshopValue: workshop.value,
                answerId: form.elements.answer_option_id.value,
            });
        },
    };
    component.$refs = { form };
    component.$nextTick = (callback) => callback();

    component.chooseWorkshop('7');

    assert.deepEqual(submitted, [{ checked: true, workshopValue: '7', answerId: '70' }]);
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

test('the confirmation overlay clears itself so the kiosk returns to the start', () => {
    mock.timers.enable({ apis: ['setTimeout'] });

    try {
        const component = kioskSurvey({
            sent: true,
            workshopId: '',
            ratingText: '',
            answers: {},
        });
        component.init();

        assert.equal(component.sent, true);
        mock.timers.tick(1799);
        assert.equal(component.sent, true);
        mock.timers.tick(1);
        assert.equal(component.sent, false);
        assert.equal(component.workshopId, '');
        assert.equal(component.ratingText, '');
    } finally {
        mock.timers.reset();
    }
});
