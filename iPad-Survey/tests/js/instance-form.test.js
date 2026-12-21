import assert from 'node:assert/strict';
import { test } from 'node:test';
import { DEFAULT_ANSWERS, instanceForm, PRESET_WORKSHOPS } from '../../resources/js/instance-form.js';

test('preset workshops stay presets and custom names keep their ids', () => {
    const form = instanceForm({
        presets: PRESET_WORKSHOPS,
        selected: ['Workshop Techniek', 'Open dag robotica'],
        workshops: ['Workshop Techniek', 'Open dag robotica', 'Laser snijden'],
        ids: {
            'Workshop Techniek': 4,
            'Open dag robotica': 9,
            'Laser snijden': 3,
        },
        rows: [
            { id: 4, text: 'Workshop Techniek' },
            { id: 9, text: 'Open dag robotica' },
        ],
        answerOptions: [
            { id: 11, text: 'Uitstekend', key: 'a' },
            { id: 12, text: 'Kan beter', key: 'b' },
        ],
    });

    assert.deepEqual(form.selectedPresets, ['Workshop Techniek']);
    assert.deepEqual(form.custom.map((item) => [item.name, item.included, item.id]), [
        ['Open dag robotica', true, 9],
    ]);
    assert.deepEqual(form.selected, ['Workshop Techniek', 'Open dag robotica']);
    assert.equal(form.submitted[0].id, 4);
    assert.equal(form.submitted[1].id, 9);
    assert.equal(form.options[0].id, 11);
    assert.equal(form.options[1].text, 'Kan beter');
});

test('renaming a custom workshop keeps its id, including names with brackets', () => {
    const form = instanceForm({
        rows: [{ id: 15, text: 'Open dag robotica' }],
        answerOptions: [
            { id: 21, text: 'Uitstekend', key: 'a' },
            { id: 22, text: 'Kan beter', key: 'b' },
        ],
    });
    const item = form.custom[0];

    item.name = 'Hal]A "speciaal" [extra]';
    form.syncCustomName(item);

    assert.equal(item.id, 15);
    assert.equal(form.submitted[0].id, 15);
    assert.equal(form.submitted[0].text, 'Hal]A "speciaal" [extra]');
    assert.deepEqual(form.options.map((option) => [option.id, option.text]), [
        [21, 'Uitstekend'],
        [22, 'Kan beter'],
    ]);
});

test('structured old input restores workshop ids and instance answer options', () => {
    const form = instanceForm({
        rows: [{ id: '15', text: 'Hal]A "speciaal"' }],
        answerOptions: [
            { id: '21', text: 'Uitstekend' },
            { id: '', text: 'Kan beter' },
        ],
    });

    assert.equal(form.custom[0].id, 15);
    assert.equal(form.submitted[0].text, 'Hal]A "speciaal"');
    assert.deepEqual(form.options.map((option) => [option.id, option.text]), [
        [21, 'Uitstekend'],
        [null, 'Kan beter'],
    ]);
});

test('adding a custom workshop uses the instance answer list and preserves edits', () => {
    const form = instanceForm({ selected: [], workshops: [] });

    form.newWorkshopName = '  Eigen keuze  ';
    form.addCustom();

    assert.equal(form.submitted[0].text, 'Eigen keuze');
    assert.equal(form.options.length, DEFAULT_ANSWERS.length);

    form.options[0].text = 'Uitstekend';
    form.options[1].text = 'Kan beter';
    form.custom[0].name = 'Open dag robotica';
    form.syncCustomName(form.custom[0]);

    assert.deepEqual(form.selected, ['Open dag robotica']);
    assert.equal(form.options[0].text, 'Uitstekend');
});

test('a preset name selects the preset instead of creating a custom workshop', () => {
    const form = instanceForm();

    form.newWorkshopName = 'workshop techniek';
    form.addCustom();

    assert.deepEqual(form.selectedPresets, ['Workshop Techniek']);
    assert.deepEqual(form.custom, []);
    assert.equal(form.submitted[0].text, 'Workshop Techniek');
    assert.ok(form.options.length >= 2);
});

test('duplicate custom names are rejected and an existing row can be removed', () => {
    const form = instanceForm();

    form.newWorkshopName = 'Eerste';
    form.addCustom();
    form.newWorkshopName = 'Tweede';
    form.addCustom();

    const second = form.custom.find((item) => item.name === 'Tweede');
    second.name = 'Eerste';
    form.syncCustomName(second);

    assert.equal(form.workshopNotice, 'Een workshop kan maar één keer worden geselecteerd.');

    form.removeCustom(second);
    assert.deepEqual(form.selected, ['Eerste']);
});

test('answer options cannot drop below two and can be added again', () => {
    const form = instanceForm();

    while (form.options.length > 2) {
        form.removeOption(form.options.length - 1);
    }

    form.removeOption(0);
    assert.equal(form.options.length, 2);

    form.addOption();
    assert.equal(form.options.length, 3);
    assert.equal(form.options[2].text, '');
});

test('answer options cannot go above five', () => {
    const form = instanceForm();

    form.addOption();
    assert.equal(form.options.length, 5);

    form.addOption();
    assert.equal(form.options.length, 5);
});

test('archived workshops stay hidden and archive deselects a selected tile', async () => {
    const form = instanceForm({
        selected: ['Workshop Techniek'],
        rows: [{ id: 4, text: 'Workshop Techniek' }],
        archivedNames: ['Workshop Robotica'],
        archivedLinked: [{ id: 8, text: 'Workshop Robotica' }],
    });

    assert.equal(form.presetVisible('Workshop Robotica'), false);
    assert.equal(form.presetVisible('Workshop Techniek'), true);
    assert.deepEqual(form.selected, ['Workshop Techniek']);
    assert.equal(form.submitted.some((row) => row.id === 8 && row.text === 'Workshop Robotica'), true);

    await form.archiveWorkshop('Workshop Techniek', 4);

    assert.equal(form.presetVisible('Workshop Techniek'), false);
    assert.deepEqual(form.selected, []);
    assert.equal(form.submitted.some((row) => row.id === 4 && row.text === 'Workshop Techniek'), true);
});

test('a workshop that was not submitted can be included again with its saved id', () => {
    const form = instanceForm({
        selected: ['Workshop Techniek'],
        workshops: ['Workshop Techniek', 'Laser snijden'],
        ids: { 'Laser snijden': 8 },
    });

    assert.equal(form.custom.length, 1);
    assert.equal(form.custom[0].included, false);

    form.includeCustom(form.custom[0]);

    assert.equal(form.submitted[1].id, 8);
    assert.equal(form.submitted[1].text, 'Laser snijden');
});

test('nested answer-option errors use the instance contract', () => {
    const form = instanceForm({
        rows: [{ text: 'Eigen keuze' }],
        fieldErrors: {
            'workshops.0.text': ['Vul een workshopnaam in.'],
            'answer_options.1.text': ['Antwoordopties moeten uniek zijn.'],
            'answer_options': ['Voeg minimaal twee antwoordopties toe.'],
        },
    });

    assert.equal(form.textMessage(form.submitted[0]), 'Vul een workshopnaam in.');
    assert.equal(form.optionMessage(1), 'Antwoordopties moeten uniek zijn.');
    assert.equal(form.answerOptionsMessage(), 'Voeg minimaal twee antwoordopties toe.');
});

test('renaming a saved custom workshop to a preset name keeps its id', () => {
    const form = instanceForm({
        rows: [{ id: 15, text: 'Open dag robotica' }],
        answerOptions: [
            { id: 21, text: 'Uitstekend' },
            { id: 22, text: 'Kan beter' },
        ],
    });
    const item = form.custom[0];

    item.name = 'workshop techniek';
    form.syncCustomName(item);

    assert.equal(form.submitted[0].id, 15);
    assert.equal(form.submitted[0].text, 'workshop techniek');
    assert.deepEqual(form.options.map((option) => [option.id, option.text]), [
        [21, 'Uitstekend'],
        [22, 'Kan beter'],
    ]);
});

test('submit trims custom names without dropping the workshop id', () => {
    const form = instanceForm({
        ids: { 'Eigen keuze': 6 },
        rows: [{ id: 6, text: 'Eigen keuze' }],
    });
    form.custom[0].name = 'Eigen keuze ';

    const event = {
        prevented: false,
        preventDefault() {
            this.prevented = true;
        },
    };
    form.prepareSubmit(event);

    assert.equal(event.prevented, false);
    assert.equal(form.custom[0].name, 'Eigen keuze');
    assert.equal(form.submitted[0].id, 6);
});