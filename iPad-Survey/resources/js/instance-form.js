export const PRESET_WORKSHOPS = [
    'Workshop Software Development',
    'Workshop Media & Design',
    'Workshop Techniek',
    'Workshop Zorg & Welzijn',
    'Workshop Ondernemen',
];

export const DEFAULT_ANSWERS = [
    'Zeer ontevreden',
    'Ontevreden',
    'Tevreden',
    'Zeer tevreden',
];

function makeKey() {
    return Math.random().toString(36).slice(2);
}

function normalize(name) {
    return String(name ?? '').trim();
}

function sameName(left, right) {
    return normalize(left).toLocaleLowerCase('nl-NL') === normalize(right).toLocaleLowerCase('nl-NL');
}

function canonicalPreset(name, presets) {
    return presets.find((preset) => sameName(preset, name)) ?? null;
}

function nullableId(value) {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    const number = Number(value);

    return Number.isFinite(number) ? number : null;
}

function blankOptions() {
    return DEFAULT_ANSWERS.map((text) => ({
        id: null,
        text,
        key: makeKey(),
    }));
}

function copyOptionList(rows) {
    if (! Array.isArray(rows) || rows.length === 0) {
        return blankOptions();
    }

    return rows.map((row) => ({
        id: nullableId(row?.id),
        text: String(row?.text ?? ''),
        key: String(row?.key || makeKey()),
    }));
}

function isStructured(rows) {
    return Array.isArray(rows) && rows.some((row) => row && typeof row === 'object' && ! Array.isArray(row) && Object.prototype.hasOwnProperty.call(row, 'text'));
}

/**
 * Admin form state. Answer options live on the workshop row, and the
 * submitted fields are workshops[i][text] plus workshops[i][answer_options][j],
 * so a rename keeps the workshop id and the name is never part of the field name.
 */
export function instanceForm(config = {}) {
    const presets = Array.isArray(config.presets) && config.presets.length > 0
        ? config.presets.map((name) => normalize(name)).filter(Boolean)
        : [...PRESET_WORKSHOPS];
    const ids = config.ids && typeof config.ids === 'object' ? config.ids : {};
    const optionMap = config.options && typeof config.options === 'object' ? config.options : {};
    const selectedList = Array.isArray(config.selected) ? config.selected : [];
    const catalog = Array.isArray(config.workshops) ? config.workshops : [];

    const presetIds = {};
    const presetOptions = {};
    const selectedPresets = [];
    const custom = [];

    const rememberPreset = (name, id, options) => {
        const preset = canonicalPreset(name, presets);

        if (! preset) {
            return false;
        }

        if (! selectedPresets.includes(preset)) {
            selectedPresets.push(preset);
        }

        if (id !== undefined) {
            presetIds[preset] = nullableId(id);
        }

        if (options) {
            presetOptions[preset] = copyOptionList(options);
        }

        return true;
    };

    const rememberCustom = (name, included, id = null, options = null, allowEmpty = false) => {
        const trimmed = normalize(name);

        if ((trimmed === '' && ! allowEmpty) || canonicalPreset(trimmed, presets)) {
            return;
        }

        const existing = custom.find((item) => sameName(item.name, trimmed));

        if (existing) {
            if (included) {
                existing.included = true;
            }

            if (existing.id == null && id != null) {
                existing.id = nullableId(id);
            }

            return;
        }

        custom.push({
            key: makeKey(),
            id: nullableId(id),
            name: trimmed,
            included: Boolean(included),
            options: copyOptionList(options),
        });
    };

    const sourceRows = Array.isArray(config.rows)
        ? config.rows
        : (isStructured(config.structured) ? config.structured : null);

    if (sourceRows) {
        for (const row of sourceRows) {
            const text = row?.text;
            const options = Array.isArray(row?.answer_options) ? row.answer_options : null;

            if (! rememberPreset(text, row?.id, options)) {
                rememberCustom(text, true, row?.id, options, true);
            }
        }
    } else {
        for (const name of selectedList) {
            if (! rememberPreset(name, ids[name], optionMap[name])) {
                rememberCustom(name, true, ids[name], optionMap[name]);
            }
        }

        for (const name of catalog) {
            if (canonicalPreset(name, presets)) {
                if (ids[name] != null && presetIds[name] == null) {
                    presetIds[name] = nullableId(ids[name]);
                }

                continue;
            }

            rememberCustom(name, selectedList.some((selected) => sameName(selected, name)), ids[name], optionMap[name]);
        }
    }

    for (const name of presets) {
        if (presetIds[name] == null && ids[name] != null) {
            presetIds[name] = nullableId(ids[name]);
        }

        if (! presetOptions[name] && Array.isArray(optionMap[name])) {
            presetOptions[name] = copyOptionList(optionMap[name]);
        }
    }

    const form = {
        search: '',
        presets,
        selectedPresets,
        presetIds,
        presetOptions,
        custom,
        defaults: [...DEFAULT_ANSWERS],
        confirm: false,
        previewVisible: Boolean(config.previewVisible),
        newWorkshopName: '',
        workshopNotice: '',
        fieldErrors: config.fieldErrors && typeof config.fieldErrors === 'object' ? config.fieldErrors : {},
        selected: [],
        submitted: [],

        init() {
            this.syncSelected();
        },

        syncSelected() {
            const rows = [];

            for (const name of this.selectedPresets) {
                this.ensurePreset(name);
                rows.push({
                    key: `preset:${name}`,
                    id: this.presetIds[name] ?? null,
                    text: name,
                    options: this.presetOptions[name],
                });
            }

            for (const item of this.custom) {
                const text = normalize(item.name);

                if (! item.included) {
                    continue;
                }

                if (! item.options || item.options.length === 0) {
                    item.options = blankOptions();
                }

                rows.push({
                    key: item.key,
                    id: item.id ?? null,
                    text,
                    options: item.options,
                });
            }

            this.submitted = rows;
            this.selected = rows.map((row) => row.text);
        },

        ensurePreset(name) {
            if (! this.presetOptions[name] || this.presetOptions[name].length === 0) {
                this.presetOptions[name] = blankOptions();
            }
        },

        presetVisible(name) {
            const query = this.search.trim().toLocaleLowerCase('nl-NL');

            if (query === '') {
                return true;
            }

            return String(name).toLocaleLowerCase('nl-NL').includes(query);
        },

        messageFor(key) {
            const messages = this.fieldErrors[key];

            return Array.isArray(messages) ? (messages[0] ?? '') : '';
        },

        submittedIndexFor(targetKey) {
            return this.submitted.findIndex((row) => row.key === targetKey);
        },

        textMessage(row) {
            const index = this.submitted.findIndex((item) => item.key === row.key);

            if (index < 0) {
                return '';
            }

            return this.messageFor(`workshops.${index}.text`) || this.messageFor(`workshops.${index}`);
        },

        optionMessage(rowIndex, optionIndex) {
            return this.messageFor(`workshops.${rowIndex}.answer_options.${optionIndex}.text`);
        },

        workshopAnswerMessage(rowIndex) {
            return this.messageFor(`workshops.${rowIndex}.answer_options`);
        },

        addOption(row) {
            if (! row.options) {
                row.options = [];
            }

            row.options.push({ id: null, text: '', key: makeKey() });
        },

        removeOption(row, index) {
            if (! row.options || row.options.length <= 2) {
                return;
            }

            row.options.splice(index, 1);
        },

        moveOption(row, index, direction) {
            const next = index + direction;
            const list = row.options;

            if (! list || next < 0 || next >= list.length) {
                return;
            }

            const [item] = list.splice(index, 1);
            list.splice(next, 0, item);
        },

        matchingPreset(name) {
            return canonicalPreset(name, this.presets);
        },

        nameTaken(name, except) {
            const trimmed = normalize(name);

            if (trimmed === '') {
                return false;
            }

            if (this.selectedPresets.some((preset) => sameName(preset, trimmed))) {
                return true;
            }

            return this.custom.some((row) => row.key !== except?.key && sameName(row.name, trimmed));
        },

        adoptPreset(item, preset) {
            if (! this.selectedPresets.includes(preset)) {
                this.selectedPresets.push(preset);
            }

            const destination = this.presetOptions[preset];
            const destinationSaved = Array.isArray(destination) && destination.some((option) => option?.id);

            if (item.options && ! destinationSaved) {
                this.presetOptions[preset] = item.options;
            }

            this.ensurePreset(preset);
            this.custom = this.custom.filter((row) => row.key !== item.key);
            this.workshopNotice = '';
            this.previewVisible = true;
            this.syncSelected();
        },

        syncCustomName(item) {
            const next = normalize(item.name);

            if (next === '') {
                this.workshopNotice = '';
                this.syncSelected();

                return;
            }

            const preset = this.matchingPreset(next);

            if (preset && item.id == null) {
                this.adoptPreset(item, preset);

                return;
            }

            if (this.nameTaken(next, item)) {
                this.workshopNotice = 'Een workshop kan maar één keer worden geselecteerd.';
                item.name = this.submitted.find((row) => row.key === item.key)?.text ?? '';

                return;
            }

            this.workshopNotice = '';
            this.syncSelected();
        },

        commitCustomName(item) {
            item.name = normalize(item.name);
            this.syncCustomName(item);
        },

        addCustom() {
            const name = normalize(this.newWorkshopName);

            if (name === '') {
                this.workshopNotice = 'Vul een workshopnaam in.';

                return;
            }

            const preset = this.matchingPreset(name);

            if (preset) {
                if (! this.selectedPresets.includes(preset)) {
                    this.selectedPresets.push(preset);
                }

                this.ensurePreset(preset);
                this.newWorkshopName = '';
                this.workshopNotice = '';
                this.previewVisible = true;
                this.syncSelected();

                return;
            }

            const existing = this.custom.find((row) => sameName(row.name, name));

            if (existing) {
                this.newWorkshopName = '';
                this.includeCustom(existing);

                return;
            }

            this.custom.push({
                key: makeKey(),
                id: null,
                name,
                included: true,
                options: blankOptions(),
            });
            this.newWorkshopName = '';
            this.workshopNotice = '';
            this.previewVisible = true;
            this.syncSelected();
        },

        includeCustom(item) {
            const name = normalize(item.name);

            if (name === '') {
                this.workshopNotice = 'Vul een workshopnaam in.';

                return;
            }

            const preset = this.matchingPreset(name);

            if (preset && item.id == null) {
                item.name = name;
                this.adoptPreset(item, preset);

                return;
            }

            if (this.nameTaken(name, item)) {
                this.workshopNotice = 'Een workshop kan maar één keer worden geselecteerd.';

                return;
            }

            item.name = name;
            item.included = true;

            if (! item.options || item.options.length === 0) {
                item.options = blankOptions();
            }

            this.workshopNotice = '';
            this.previewVisible = true;
            this.syncSelected();
        },

        removeCustom(item) {
            this.custom = this.custom.filter((row) => row.key !== item.key);
            this.syncSelected();
        },

        prepareSubmit(event) {
            [...this.custom].forEach((item) => this.commitCustomName(item));

            const names = this.selected.map((name) => name.toLocaleLowerCase('nl-NL'));

            if (names.length !== new Set(names).size) {
                event.preventDefault();
                this.confirm = false;
                this.workshopNotice = 'Een workshop kan maar één keer worden geselecteerd.';
            }
        },
    };

    form.syncSelected();

    return form;
}
