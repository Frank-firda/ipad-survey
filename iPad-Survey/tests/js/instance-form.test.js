import assert from 'node:assert/strict';
import { test } from 'node:test';
import { DEFAULT_ANSWERS, instanceForm, PRESET_WORKSHOPS } from '../../resources/js/instance-form.js';

test('preset workshops stay presets and custom names stay editable', () => {
    const form = instanceForm({
        presets: PRESET_WORKSHOPS,
        selected: ['Workshop Techniek', 'Open dag robotica'],
        workshops: ['Workshop Techniek', 'Open dag robotica', 'Laser snijden'],
        options: {
            'Open dag robotica': [
                { id: 9, text: 'Uitstekend', key: 'a' },
                { id: 10, text: 'Kan beter', key: 'b' },
            ],
            'Laser snijden': [
                { id: 1, text: 'Goed', key: 'c' },
                { id: 2, text: 'Matig', key: 'd' },
            ],
        },
    });

    assert.deepEqual(form.selectedPresets, ['Workshop Techniek']);
    assert.deepEqual(form.custom.map((item) => [item.name, item.included]), [
        ['Open dag robotica', true],
        ['Laser snijden', false],
    ]);
    assert.deepEqual(form.selected, ['Workshop Techniek', 'Open dag robotica']);
    assert.equal(form.options['Open dag robotica'][0].id, 9);
    assert.equal(form.options['Open dag robotica'][1].text, 'Kan beter');
    assert.equal(form.options['Laser snijden'][0].text, 'Goed');
});

test('adding a custom workshop creates at least two answer options and preserves them when renamed', () => {
    const form = instanceForm({ selected: [], workshops: [] });

    form.newWorkshopName = '  Eigen keuze  ';
    form.addCustom();

    assert.equal(form.newWorkshopName, '');
    assert.deepEqual(form.selected, ['Eigen keuze']);
    assert.ok(form.options['Eigen keuze'].length >= 2);
    assert.equal(form.options['Eigen keuze'].length, DEFAULT_ANSWERS.length);
    assert.deepEqual(form.options['Eigen keuze'].map((option) => option.text), DEFAULT_ANSWERS);

    form.options['Eigen keuze'][0].text = 'Uitstekend';
    form.options['Eigen keuze'][1].text = 'Kan beter';
    const item = form.custom[0];
    item.name = 'Open dag robotica ';
    form.syncCustomName(item);

    assert.equal(item.name, 'Open dag robotica ');
    assert.deepEqual(form.selected, ['Open dag robotica']);
    assert.equal(form.options['Open dag robotica'][0].text, 'Uitstekend');
    assert.equal(form.options['Eigen keuze'], undefined);

    form.commitCustomName(item);

    assert.equal(item.name, 'Open dag robotica');
    assert.equal(form.options['Open dag robotica'][1].text, 'Kan beter');
});

test('a preset name selects the preset instead of creating a custom workshop', () => {
    const form = instanceForm();

    form.newWorkshopName = 'workshop techniek';
    form.addCustom();

    assert.deepEqual(form.selectedPresets, ['Workshop Techniek']);
    assert.deepEqual(form.custom, []);
    assert.ok(form.options['Workshop Techniek'].length >= 2);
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
    assert.equal(form.options.Tweede, undefined);
});

test('answer options cannot drop below two and can be added again', () => {
    const form = instanceForm();
    form.newWorkshopName = 'Eigen keuze';
    form.addCustom();

    while (form.options['Eigen keuze'].length > 2) {
        form.removeOption('Eigen keuze', form.options['Eigen keuze'].length - 1);
    }

    form.removeOption('Eigen keuze', 0);

    assert.equal(form.options['Eigen keuze'].length, 2);

    form.addOption('Eigen keuze');

    assert.equal(form.options['Eigen keuze'].length, 3);
    assert.equal(form.options['Eigen keuze'][2].text, '');
    assert.equal(form.options['Eigen keuze'][2].id, null);
});

test('a workshop that was not submitted can be included again with its saved options', () => {
    const form = instanceForm({
        selected: ['Workshop Techniek'],
        workshops: ['Workshop Techniek', 'Laser snijden'],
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
    assert.deepEqual(form.selected, ['Workshop Techniek', 'Laser snijden']);
    assert.equal(form.options['Laser snijden'][0].id, 4);
    assert.equal(form.options['Laser snijden'][1].text, 'Matig');
});

test('clearing a custom name parks its options until a new name is entered', () => {
    const form = instanceForm({
        selected: ['Open dag robotica'],
        workshops: ['Open dag robotica'],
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

    assert.deepEqual(form.selected, []);
    assert.equal(form.options['Open dag robotica'], undefined);

    item.name = 'Nieuwe naam';
    form.syncCustomName(item);

    assert.deepEqual(form.selected, ['Nieuwe naam']);
    assert.deepEqual(form.options['Nieuwe naam'].map((option) => option.text), ['Uitstekend', 'Kan beter']);
});

test('nested answer-option errors stay addressable by workshop and index', () => {
    const form = instanceForm({
        fieldErrors: {
            'answer_options.Eigen keuze.1.text': ['Antwoordopties binnen een workshop moeten uniek zijn.'],
            'answer_options.Eigen keuze': ['Voeg minimaal twee antwoordopties toe.'],
        },
    });

    assert.equal(form.optionMessage('Eigen keuze', 1), 'Antwoordopties binnen een workshop moeten uniek zijn.');
    assert.equal(form.workshopAnswerMessage('Eigen keuze'), 'Voeg minimaal twee antwoordopties toe.');
    assert.equal(form.optionMessage('Eigen keuze', 0), '');
});

test('submit trims custom names before they are posted', () => {
    const form = instanceForm();
    form.newWorkshopName = 'Eigen keuze';
    form.addCustom();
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
    assert.deepEqual(form.selected, ['Eigen keuze']);
});
