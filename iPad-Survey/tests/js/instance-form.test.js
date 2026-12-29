import assert from 'node:assert/strict';
import { test } from 'node:test';
import { DEFAULT_ANSWERS, instanceForm } from '../../resources/js/instance-form.js';

const CATALOG_WORKSHOPS = [
    'Workshop Software Development',
    'Workshop Media & Design',
    'Workshop Techniek',
    'Workshop Zorg & Welzijn',
    'Workshop Ondernemen',
];

function form(config = {}) {
    return instanceForm({
        presets: CATALOG_WORKSHOPS,
        ...config,
    });
}

test('preset workshops stay presets and custom names keep their ids', () => {
    const instance = form({
        presets: CATALOG_WORKSHOPS,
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

    assert.deepEqual(instance.selectedPresets, ['Workshop Techniek']);
    assert.deepEqual(instance.custom.map((item) => [item.name, item.included, item.id]), [
        ['Open dag robotica', true, 9],
    ]);
    assert.deepEqual(instance.selected, ['Workshop Techniek', 'Open dag robotica']);
    assert.equal(instance.submitted[0].id, 4);
    assert.equal(instance.submitted[1].id, 9);
    assert.equal(instance.options[0].id, 11);
    assert.equal(instance.options[1].text, 'Kan beter');
});

test('renaming a custom workshop keeps its id, including names with brackets', () => {
    const instanceFormState = form({
        rows: [{ id: 15, text: 'Open dag robotica' }],
        answerOptions: [
            { id: 21, text: 'Uitstekend', key: 'a' },
            { id: 22, text: 'Kan beter', key: 'b' },
        ],
    });
    const item = instanceFormState.custom[0];

    item.name = 'Hal]A "speciaal" [extra]';
    instanceFormState.syncCustomName(item);

    assert.equal(item.id, 15);
    assert.equal(instanceFormState.submitted[0].id, 15);
    assert.equal(instanceFormState.submitted[0].text, 'Hal]A "speciaal" [extra]');
    assert.deepEqual(instanceFormState.options.map((option) => [option.id, option.text]), [
        [21, 'Uitstekend'],
        [22, 'Kan beter'],
    ]);
});

test('structured old input restores workshop ids and instance answer options', () => {
    const instanceFormState = form({
        rows: [{ id: '15', text: 'Hal]A "speciaal"' }],
        answerOptions: [
            { id: '21', text: 'Uitstekend' },
            { id: '', text: 'Kan beter' },
        ],
    });

    assert.equal(instanceFormState.custom[0].id, 15);
    assert.equal(instanceFormState.submitted[0].text, 'Hal]A "speciaal"');
    assert.deepEqual(instanceFormState.options.map((option) => [option.id, option.text]), [
        [21, 'Uitstekend'],
        [null, 'Kan beter'],
    ]);
});

test('adding a custom workshop uses the instance answer list and preserves edits', () => {
    const instanceFormState = form({ selected: [], workshops: [] });

    instanceFormState.newWorkshopName = '  Eigen keuze  ';
    instanceFormState.addCustom();

    assert.equal(instanceFormState.submitted[0].text, 'Eigen keuze');
    assert.equal(instanceFormState.options.length, DEFAULT_ANSWERS.length);

    instanceFormState.options[0].text = 'Uitstekend';
    instanceFormState.options[1].text = 'Kan beter';
    instanceFormState.custom[0].name = 'Open dag robotica';
    instanceFormState.syncCustomName(instanceFormState.custom[0]);

    assert.deepEqual(instanceFormState.selected, ['Open dag robotica']);
    assert.equal(instanceFormState.options[0].text, 'Uitstekend');
});

test('a preset name selects the preset instead of creating a custom workshop', () => {
    const instanceFormState = form();

    instanceFormState.newWorkshopName = 'workshop techniek';
    instanceFormState.addCustom();

    assert.deepEqual(instanceFormState.selectedPresets, ['Workshop Techniek']);
    assert.deepEqual(instanceFormState.custom, []);
    assert.equal(instanceFormState.submitted[0].text, 'Workshop Techniek');
    assert.ok(instanceFormState.options.length >= 2);
});

test('duplicate custom names are rejected and an existing row can be removed', () => {
    const instanceFormState = form();

    instanceFormState.newWorkshopName = 'Eerste';
    instanceFormState.addCustom();
    instanceFormState.newWorkshopName = 'Tweede';
    instanceFormState.addCustom();

    const second = instanceFormState.custom.find((item) => item.name === 'Tweede');
    second.name = 'Eerste';
    instanceFormState.syncCustomName(second);

    assert.equal(instanceFormState.workshopNotice, 'Een workshop kan maar één keer worden geselecteerd.');

    instanceFormState.removeCustom(second);
    assert.deepEqual(instanceFormState.selected, ['Eerste']);
});

test('answer options cannot drop below two and can be added again', () => {
    const instanceFormState = form();

    while (instanceFormState.options.length > 2) {
        instanceFormState.removeOption(instanceFormState.options.length - 1);
    }

    instanceFormState.removeOption(0);
    assert.equal(instanceFormState.options.length, 2);

    instanceFormState.addOption();
    assert.equal(instanceFormState.options.length, 3);
    assert.equal(instanceFormState.options[2].text, '');
});

test('answer options cannot go above five', () => {
    const instanceFormState = form();

    instanceFormState.addOption();
    assert.equal(instanceFormState.options.length, 5);

    instanceFormState.addOption();
    assert.equal(instanceFormState.options.length, 5);
});

test('archived workshops stay hidden and archive deselects a selected tile', async () => {
    const instanceFormState = form({
        selected: ['Workshop Techniek'],
        rows: [{ id: 4, text: 'Workshop Techniek' }],
        archivedNames: ['Workshop Robotica'],
        archivedLinked: [{ id: 8, text: 'Workshop Robotica' }],
    });

    assert.equal(instanceFormState.presetVisible('Workshop Robotica'), false);
    assert.equal(instanceFormState.presetVisible('Workshop Techniek'), true);
    assert.deepEqual(instanceFormState.selected, ['Workshop Techniek']);
    assert.equal(instanceFormState.submitted.some((row) => row.id === 8 && row.text === 'Workshop Robotica'), true);

    await instanceFormState.archiveWorkshop('Workshop Techniek', 4);

    assert.equal(instanceFormState.presetVisible('Workshop Techniek'), false);
    assert.deepEqual(instanceFormState.selected, []);
    assert.equal(instanceFormState.submitted.some((row) => row.id === 4 && row.text === 'Workshop Techniek'), true);
});

test('a workshop that was not submitted can be included again with its saved id', () => {
    const instanceFormState = form({
        selected: ['Workshop Techniek'],
        workshops: ['Workshop Techniek', 'Laser snijden'],
        ids: { 'Laser snijden': 8 },
    });

    assert.equal(instanceFormState.custom.length, 1);
    assert.equal(instanceFormState.custom[0].included, false);

    instanceFormState.includeCustom(instanceFormState.custom[0]);

    assert.equal(instanceFormState.submitted[1].id, 8);
    assert.equal(instanceFormState.submitted[1].text, 'Laser snijden');
});

test('nested answer-option errors use the instance contract', () => {
    const instanceFormState = form({
        rows: [{ text: 'Eigen keuze' }],
        fieldErrors: {
            'workshops.0.text': ['Vul een workshopnaam in.'],
            'answer_options.1.text': ['Antwoordopties moeten uniek zijn.'],
            'answer_options': ['Voeg minimaal twee antwoordopties toe.'],
        },
    });

    assert.equal(instanceFormState.textMessage(instanceFormState.submitted[0]), 'Vul een workshopnaam in.');
    assert.equal(instanceFormState.optionMessage(1), 'Antwoordopties moeten uniek zijn.');
    assert.equal(instanceFormState.answerOptionsMessage(), 'Voeg minimaal twee antwoordopties toe.');
});

test('renaming a saved custom workshop to a preset name keeps its id', () => {
    const instanceFormState = form({
        rows: [{ id: 15, text: 'Open dag robotica' }],
        answerOptions: [
            { id: 21, text: 'Uitstekend' },
            { id: 22, text: 'Kan beter' },
        ],
    });
    const item = instanceFormState.custom[0];

    item.name = 'workshop techniek';
    instanceFormState.syncCustomName(item);

    assert.equal(instanceFormState.submitted[0].id, 15);
    assert.equal(instanceFormState.submitted[0].text, 'workshop techniek');
    assert.deepEqual(instanceFormState.options.map((option) => [option.id, option.text]), [
        [21, 'Uitstekend'],
        [22, 'Kan beter'],
    ]);
});

test('archive shows the Dutch server message when the last workshop cannot be archived', async () => {
    const originalFetch = globalThis.fetch;
    const originalConfirm = globalThis.confirm;
    globalThis.confirm = () => true;
    globalThis.fetch = async () => ({
        ok: false,
        async json() {
            return {
                archived: false,
                message: 'De workshop kan niet worden gearchiveerd omdat iPad-instantie "iPad Hal" dan geen actieve workshop meer heeft.',
            };
        },
    });

    try {
        const instanceFormState = form({
            archiveUrl: '/workshop-archive',
            selected: ['Workshop Techniek'],
            rows: [{ id: 4, text: 'Workshop Techniek' }],
        });

        await instanceFormState.archiveWorkshop('Workshop Techniek', 4);

        assert.equal(
            instanceFormState.workshopNotice,
            'De workshop kan niet worden gearchiveerd omdat iPad-instantie "iPad Hal" dan geen actieve workshop meer heeft.',
        );
        assert.equal(instanceFormState.presetVisible('Workshop Techniek'), true);
    } finally {
        globalThis.fetch = originalFetch;
        globalThis.confirm = originalConfirm;
    }
});

test('submit trims custom names without dropping the workshop id', () => {
    const instanceFormState = form({
        ids: { 'Eigen keuze': 6 },
        rows: [{ id: 6, text: 'Eigen keuze' }],
    });
    instanceFormState.custom[0].name = 'Eigen keuze ';

    const event = {
        prevented: false,
        preventDefault() {
            this.prevented = true;
        },
    };
    instanceFormState.prepareSubmit(event);

    assert.equal(event.prevented, false);
    assert.equal(instanceFormState.custom[0].name, 'Eigen keuze');
    assert.equal(instanceFormState.submitted[0].id, 6);
});