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

function blankOptions() {
    return DEFAULT_ANSWERS.map((text) => ({
        id: null,
        text,
        key: makeKey(),
    }));
}

function copyOptions(options) {
    const copy = {};

    if (! options || typeof options !== 'object') {
        return copy;
    }

    for (const [name, rows] of Object.entries(options)) {
        if (! Array.isArray(rows)) {
            continue;
        }

        copy[name] = rows.map((row) => ({
            id: row?.id ?? null,
            text: String(row?.text ?? ''),
            key: String(row?.key || makeKey()),
        }));
    }

    return copy;
}

/**
 * Admin form state for preset workshops, free-text workshops, and the
 * answer options that belong to each selected workshop name.
 */
export function instanceForm(config = {}) {
    const presets = Array.isArray(config.presets) && config.presets.length > 0
        ? config.presets.map((name) => normalize(name)).filter(Boolean)
        : [...PRESET_WORKSHOPS];
    const selectedList = Array.isArray(config.selected) ? config.selected : [];
    const catalog = Array.isArray(config.workshops) ? config.workshops : [];

    const selectedPresets = [];

    for (const name of selectedList) {
        const preset = canonicalPreset(name, presets);

        if (preset && ! selectedPresets.includes(preset)) {
            selectedPresets.push(preset);
        }
    }

    const custom = [];
    const remember = (name, included) => {
        const trimmed = normalize(name);

        if (trimmed === '' || canonicalPreset(trimmed, presets)) {
            return;
        }

        const existing = custom.find((item) => sameName(item.name, trimmed));

        if (existing) {
            if (included) {
                existing.included = true;
            }

            return;
        }

        custom.push({
            key: makeKey(),
            name: trimmed,
            included: Boolean(included),
            previousName: trimmed,
            parkedOptions: null,
        });
    };

    for (const name of catalog) {
        remember(name, selectedList.some((selected) => sameName(selected, name)));
    }

    for (const name of selectedList) {
        remember(name, true);
    }

    const form = {
        search: '',
        presets,
        selectedPresets,
        custom,
        options: copyOptions(config.options),
        defaults: [...DEFAULT_ANSWERS],
        confirm: false,
        previewVisible: Boolean(config.previewVisible),
        newWorkshopName: '',
        workshopNotice: '',
        fieldErrors: config.fieldErrors && typeof config.fieldErrors === 'object' ? config.fieldErrors : {},
        selected: [],

        init() {
            this.syncSelected();
        },

        syncSelected() {
            this.selected = [
                ...this.selectedPresets,
                ...this.custom
                    .filter((item) => item.included && normalize(item.name) !== '')
                    .map((item) => normalize(item.name)),
            ];
            this.selected.forEach((workshop) => this.ensure(workshop));
        },

        ensure(workshop) {
            if (! this.options[workshop] || this.options[workshop].length === 0) {
                this.options[workshop] = blankOptions();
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

        optionMessage(workshop, index) {
            return this.messageFor(`answer_options.${workshop}.${index}.text`);
        },

        workshopAnswerMessage(workshop) {
            return this.messageFor(`answer_options.${workshop}`);
        },

        addOption(workshop) {
            this.ensure(workshop);
            this.options[workshop].push({ id: null, text: '', key: makeKey() });
        },

        removeOption(workshop, index) {
            const list = this.options[workshop];

            if (! list || list.length <= 2) {
                return;
            }

            list.splice(index, 1);
        },

        moveOption(workshop, index, direction) {
            const next = index + direction;
            const list = this.options[workshop];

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

        sourceOptions(item, previous) {
            if (item?.parkedOptions) {
                return item.parkedOptions;
            }

            if (previous && this.options[previous]) {
                return this.options[previous];
            }

            return null;
        },

        transferOptions(previous, next, item) {
            if (! next || previous === next) {
                return;
            }

            const source = this.sourceOptions(item, previous);
            const destination = this.options[next];
            const destinationSaved = Array.isArray(destination) && destination.some((row) => row?.id);

            if (source && ! destinationSaved) {
                this.options[next] = source;
            }

            if (item) {
                item.parkedOptions = null;
            }

            if (previous && previous !== next && Object.prototype.hasOwnProperty.call(this.options, previous)) {
                delete this.options[previous];
            }
        },

        adoptPreset(item, preset) {
            const previous = item.previousName || '';

            if (! this.selectedPresets.includes(preset)) {
                this.selectedPresets.push(preset);
            }

            this.transferOptions(previous, preset, item);
            this.custom = this.custom.filter((row) => row.key !== item.key);
            this.workshopNotice = '';
            this.previewVisible = true;
            this.syncSelected();
        },

        syncCustomName(item) {
            const next = normalize(item.name);
            const previous = item.previousName ?? '';

            if (next === previous) {
                this.syncSelected();

                return;
            }

            if (next === '') {
                if (previous && this.options[previous]) {
                    item.parkedOptions = this.options[previous];
                    delete this.options[previous];
                }

                item.previousName = '';
                this.workshopNotice = '';
                this.syncSelected();

                return;
            }

            const preset = this.matchingPreset(next);

            if (preset) {
                this.adoptPreset(item, preset);

                return;
            }

            if (this.nameTaken(next, item)) {
                this.workshopNotice = 'Een workshop kan maar één keer worden geselecteerd.';
                item.name = previous;

                return;
            }

            this.workshopNotice = '';
            this.transferOptions(previous, next, item);
            item.previousName = next;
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
                name,
                included: true,
                previousName: name,
                parkedOptions: null,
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

            if (preset) {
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

            if (! item.previousName) {
                item.previousName = name;
            }

            this.workshopNotice = '';
            this.previewVisible = true;
            this.syncCustomName(item);
        },

        removeCustom(item) {
            const name = normalize(item.previousName || item.name);
            this.custom = this.custom.filter((row) => row.key !== item.key);

            if (name && this.options[name] && ! this.selectedPresets.some((preset) => sameName(preset, name))) {
                delete this.options[name];
            }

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
