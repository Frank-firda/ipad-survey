import assert from 'node:assert/strict';
import { test } from 'node:test';
import { DEFAULT_ANSWERS, instanceForm, PRESET_WORKSHOPS } from '../../resources/js/instance-form.js';

test('preset workshops stay presets and custom names keep their ids and options', () => {
    const form = instanceForm({
        presets: PRESET_WORKSHOPS,
        selected: ['Workshop Techniek', 'Open dag robotica'],
        workshops: ['Workshop Techniek', 'Open dag robotica', 'Laser snijden'],
        ids: {
            'Workshop Techniek': 4,
            'Open dag robotica': 9,
            'Laser snijden': 3,
        },
        options: {
            'Open dag robotica': [
                { id: 11, text: 'Uitstekend', key: 'a' },
                { id: 12, text: 'Kan beter', key: 'b' },
            ],
            'Laser snijden': [
                { id: 1, text: 'Goed', key: 'c' },
                { id: 2, text: 'Matig', key: 'd' },
            ],
        },
    });

    assert.deepEqual(form.selectedPresets, ['Workshop Techniek']);
    assert.deepEqual(form.custom.map((item) => [item.name, item.included, item.id]), [
        ['Open dag robotica', true, 9],
        ['Laser snijden', false, 3],
    ]);
    assert.deepEqual(form.selected, ['Workshop Techniek', 'Open dag robotica']);
    assert.equal(form.submitted[0].id, 4);
    assert.equal(form.submitted[0].text, 'Workshop Techniek');
    assert.equal(form.submitted[1].id, 9);
    assert.equal(form.submitted[1].answer_options ? form.submitted[1].options[0].id : form.submitted[1].options[0].id, 11);
    assert.equal(form.custom[0].options[1].text, 'Kan beter');
    assert.equal(form.custom[1].options[0].text, 'Goed');
});

test('renaming a custom workshop keeps its id and answer options, including names with brackets', () => {
    const form = instanceForm({
        selected: ['Open dag robotica'],
        workshops: ['Open dag robotica'],
        ids: { 'Open dag robotica': 15 },
        options: {
            'Open dag robotica': [
                { id: 21, text: 'Uitstekend', key: 'a' },
                { id: 22, text: 'Kan beter', key: 'b' },
            ],
        },
    });
    const item = form.custom[0];

    item.name = 'Hal]A "speciaal" [extra]';
    form.syncCustomName(item);

    assert.equal(item.id, 15);
    assert.equal(item.name, 'Hal]A "speciaal" [extra]');
    assert.equal(form.submitted.length, 1);
    assert.equal(form.submitted[0].id, 15);
    assert.equal(form.submitted[0].text, 'Hal]A "speciaal" [extra]');
    assert.deepEqual(form.submitted[0].options.map((option) => [option.id, option.text]), [
        [21, 'Uitstekend'],
        [22, 'Kan beter'],
    ]);
    assert.equal(Object.hasOwn(form, 'Hal]A "speciaal" [extra]'), false);
});

test('structured old input restores ids, bracket names, and answer options', () => {
    const form = instanceForm({
        structured: [
            {
                id: '15',
                text: 'Hal]A "speciaal"',
                answer_options: [
                    { id: '21', text: 'Uitstekend' },
                    { id: '', text: 'Kan beter' },
                ],
            },
        ],
    });

    assert.equal(form.custom.length, 1);
    assert.equal(form.custom[0].id, 15);
    assert.equal(form.custom[0].name, 'Hal]A "speciaal"');
    assert.equal(form.submitted[0].id, 15);
    assert.equal(form.submitted[0].text, 'Hal]A "speciaal"');
    assert.deepEqual(form.submitted[0].options.map((option) => [option.id, option.text]), [
        [21, 'Uitstekend'],
        [null, 'Kan beter'],
    ]);
});

test('adding a custom workshop creates at least two answer options and preserves them when renamed', () => {
    const form = instanceForm({ selected: [], workshops: [] });

    form.newWorkshopName = '  Eigen keuze  ';
    form.addCustom();

    assert.equal(form.newWorkshopName, '');
    assert.equal(form.submitted[0].id, null);
    assert.equal(form.submitted[0].text, 'Eigen keuze');
    assert.ok(form.custom[0].options.length >= 2);
    assert.equal(form.custom[0].options.length, DEFAULT_ANSWERS.length);
    assert.deepEqual(form.custom[0].options.map((option) => option.text), DEFAULT_ANSWERS);

    form.custom[0].options[0].text = 'Uitstekend';
    form.custom[0].options[1].text = 'Kan beter';
    form.custom[0].name = 'Open dag robotica ';
    form.syncCustomName(form.custom[0]);

    assert.equal(form.custom[0].name, 'Open dag robotica ');
    assert.deepEqual(form.selected, ['Open dag robotica']);
    assert.equal(form.submitted[0].options[0].text, 'Uitstekend');

    form.commitCustomName(form.custom[0]);

    assert.equal(form.custom[0].name, 'Open dag robotica');
    assert.equal(form.submitted[0].options[1].text, 'Kan beter');
    assert.equal(form.custom[0].id, null);
});

test('a preset name selects the preset instead of creating a custom workshop', () => {
    const form = instanceForm();

    form.newWorkshopName = 'workshop techniek';
    form.addCustom();

    assert.deepEqual(form.selectedPresets, ['Workshop Techniek']);
    assert.deepEqual(form.custom, []);
    assert.ok(form.submitted[0].options.length >= 2);
    assert.equal(form.submitted[0].id, null);
    assert.equal(form.submitted[0].text, 'Workshop Techniek');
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

    assert.equal(second.name, 'Tweede');
    assert.equal(form.workshopNotice, 'Een workshop kan maar één keer worden geselecteerd.');
    assert.deepEqual(form.selected, ['Eerste', 'Tweede']);

    form.newWorkshopName = 'eerste';
    form.addCustom();

    assert.equal(form.custom.filter((item) => item.name.toLocaleLowerCase('nl-NL') === 'eerste').length, 1);

    form.removeCustom(second);

    assert.equal(form.custom.some((item) => item.name === 'Tweede'), false);
    assert.deepEqual(form.selected, ['Eerste']);
});

test('answer options cannot drop below two and can be added again', () => {
    const form = instanceForm();
    form.newWorkshopName = 'Eigen keuze';
    form.addCustom();
    const row = form.submitted[0];

    while (row.options.length > 2) {
        form.removeOption(row, row.options.length - 1);
    }

    form.removeOption(row, 0);

    assert.equal(row.options.length, 2);

    form.addOption(row);

    assert.equal(row.options.length, 3);
    assert.equal(row.options[2].text, '');
    assert.equal(row.options[2].id, null);
});

test('a workshop that was not submitted can be included again with its saved options and id', () => {
    const form = instanceForm({
        selected: ['Workshop Techniek'],
        workshops: ['Workshop Techniek', 'Laser snijden'],
        ids: { 'Laser snijden': 8 },
        options: {
            'Laser snijden': [
                { id: 4, text: 'Goed', key: 'a' },
                { id: 5, text: 'Matig', key: 'b' },
            ],
        },
    });

    assert.equal(form.custom[0].included, false);
    assert.deepEqual(form.selected, ['Workshop Techniek']);

    form.includeCustom(form.custom[0]);

    assert.equal(form.custom[0].included, true);
    assert.equal(form.submitted[1].id, 8);
    assert.equal(form.submitted[1].text, 'Laser snijden');
    assert.equal(form.submitted[1].options[0].id, 4);
    assert.equal(form.submitted[1].options[1].text, 'Matig');
});

test('clearing a custom name keeps its id and options until a new name is entered', () => {
    const form = instanceForm({
        selected: ['Open dag robotica'],
        workshops: ['Open dag robotica'],
        ids: { 'Open dag robotica': 15 },
        options: {
            'Open dag robotica': [
                { id: null, text: 'Uitstekend', key: 'a' },
                { id: null, text: 'Kan beter', key: 'b' },
            ],
        },
    });
    const item = form.custom[0];

    item.name = '';
    form.syncCustomName(item);

    assert.deepEqual(form.submitted.map((row) => row.text), ['']);
    assert.equal(form.submitted[0].id, 15);
    assert.equal(item.id, 15);
    assert.equal(item.options[0].text, 'Uitstekend');

    item.name = 'Nieuwe naam';
    form.syncCustomName(item);

    assert.deepEqual(form.selected, ['Nieuwe naam']);
    assert.equal(form.submitted[0].id, 15);
    assert.deepEqual(form.submitted[0].options.map((option) => option.text), ['Uitstekend', 'Kan beter']);
});

test('nested answer-option errors use the indexed workshop contract', () => {
    const form = instanceForm({
        selected: ['Eigen keuze'],
        workshops: ['Eigen keuze'],
        fieldErrors: {
            'workshops.0.text': ['Vul een workshopnaam in.'],
            'workshops.0.answer_options.1.text': ['Antwoordopties binnen een workshop moeten uniek zijn.'],
            'workshops.0.answer_options': ['Voeg minimaal twee antwoordopties toe.'],
        },
    });

    assert.equal(form.textMessage(form.submitted[0]), 'Vul een workshopnaam in.');
    assert.equal(form.optionMessage(0, 1), 'Antwoordopties binnen een workshop moeten uniek zijn.');
    assert.equal(form.workshopAnswerMessage(0), 'Voeg minimaal twee antwoordopties toe.');
    assert.equal(form.optionMessage(0, 0), '');
});

test('renaming a saved custom workshop to a preset name keeps its id', () => {
    const form = instanceForm({
        rows: [
            {
                id: 15,
                text: 'Open dag robotica',
                answer_options: [
                    { id: 21, text: 'Uitstekend' },
                    { id: 22, text: 'Kan beter' },
                ],
            },
        ],
    });
    const item = form.custom[0];

    item.name = 'workshop techniek';
    form.syncCustomName(item);

    assert.equal(item.id, 15);
    assert.equal(form.custom.length, 1);
    assert.deepEqual(form.selectedPresets, []);
    assert.equal(form.submitted.length, 1);
    assert.equal(form.submitted[0].id, 15);
    assert.equal(form.submitted[0].text, 'workshop techniek');
    assert.deepEqual(form.submitted[0].options.map((option) => [option.id, option.text]), [
        [21, 'Uitstekend'],
        [22, 'Kan beter'],
    ]);

    item.name = 'Workshop Techniek';
    form.commitCustomName(item);

    assert.equal(form.submitted[0].id, 15);
    assert.equal(form.submitted[0].text, 'Workshop Techniek');
    assert.deepEqual(form.selectedPresets, []);
});

test('submit trims custom names without dropping the workshop id', () => {
    const form = instanceForm({
        ids: { 'Eigen keuze': 6 },
        selected: ['Eigen keuze'],
        workshops: ['Eigen keuze'],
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
    assert.equal(form.custom[0].id, 6);
    assert.equal(form.submitted[0].id, 6);
    assert.equal(form.submitted[0].text, 'Eigen keuze');
});
