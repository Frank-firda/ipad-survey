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
 * Admin form state. Answer options belong to the iPad instance; workshops
 * submit only id and text via workshops[i][id] and workshops[i][text].
 */
export function instanceForm(config = {}) {
    const presets = Array.isArray(config.presets)
        ? config.presets.map((name) => normalize(name)).filter(Boolean)
        : [];
    const ids = config.ids && typeof config.ids === 'object' ? config.ids : {};
    const selectedList = Array.isArray(config.selected) ? config.selected : [];
    const catalog = Array.isArray(config.workshops) ? config.workshops : [];

    const presetIds = {};
    const selectedPresets = [];
    const custom = [];

    const rememberPreset = (name, id) => {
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

        return true;
    };

    const rememberCustom = (name, included, id = null, allowEmpty = false) => {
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
        });
    };

    const sourceRows = Array.isArray(config.rows)
        ? config.rows
        : (isStructured(config.structured) ? config.structured : null);

    if (sourceRows) {
        for (const row of sourceRows) {
            if (! rememberPreset(row?.text, row?.id)) {
                rememberCustom(row?.text, true, row?.id, true);
            }
        }
    } else {
        for (const name of selectedList) {
            if (! rememberPreset(name, ids[name])) {
                rememberCustom(name, true, ids[name]);
            }
        }

        for (const name of catalog) {
            if (canonicalPreset(name, presets)) {
                if (ids[name] != null && presetIds[name] == null) {
                    presetIds[name] = nullableId(ids[name]);
                }

                continue;
            }

            rememberCustom(name, selectedList.some((selected) => sameName(selected, name)), ids[name]);
        }
    }

    for (const name of presets) {
        if (presetIds[name] == null && ids[name] != null) {
            presetIds[name] = nullableId(ids[name]);
        }
    }

    const archivedLinked = Array.isArray(config.archivedLinked)
        ? config.archivedLinked.map((row) => ({
            id: nullableId(row?.id),
            text: normalize(row?.text),
        })).filter((row) => row.text !== '')
        : [];
    const archivedNames = Array.isArray(config.archivedNames)
        ? config.archivedNames.map((name) => normalize(name)).filter(Boolean)
        : [];

    const form = {
        search: '',
        presets,
        selectedPresets,
        presetIds,
        custom,
        archivedLinked,
        archivedNames,
        archiveUrl: typeof config.archiveUrl === 'string' ? config.archiveUrl : '',
        options: copyOptionList(config.answerOptions),
        defaults: [...DEFAULT_ANSWERS],
        confirm: false,
        previewVisible: Boolean(config.previewVisible),
        newWorkshopName: '',
        workshopNotice: '',
        fieldErrors: config.fieldErrors && typeof config.fieldErrors === 'object' ? config.fieldErrors : {},
        selected: [],
        submitted: [],

        init() {
            this.ensureOptions();
            this.syncSelected();
        },

        syncSelected() {
            const rows = [];

            for (const name of this.selectedPresets) {
                rows.push({
                    key: `preset:${name}`,
                    id: this.presetIds[name] ?? null,
                    text: name,
                });
            }

            for (const item of this.custom) {
                const text = normalize(item.name);

                if (! item.included) {
                    continue;
                }

                rows.push({
                    key: item.key,
                    id: item.id ?? null,
                    text,
                });
            }

            for (const row of this.archivedLinked) {
                rows.push({
                    key: `archived:${row.id ?? row.text}`,
                    id: row.id ?? null,
                    text: row.text,
                });
            }

            this.submitted = rows;
            this.selected = rows
                .filter((row) => ! this.isArchived(row.text))
                .map((row) => row.text);
        },

        ensureOptions() {
            if (! this.options || this.options.length === 0) {
                this.options = blankOptions();
            }
        },

        isArchived(name) {
            return this.archivedNames.some((archived) => sameName(archived, name));
        },

        presetVisible(name) {
            if (this.isArchived(name)) {
                return false;
            }

            const query = this.search.trim().toLocaleLowerCase('nl-NL');

            if (query === '') {
                return true;
            }

            return String(name).toLocaleLowerCase('nl-NL').includes(query);
        },

        markArchived(name, id = null) {
            const trimmed = normalize(name);

            if (trimmed === '') {
                return;
            }

            if (! this.isArchived(trimmed)) {
                this.archivedNames.push(trimmed);
            }

            this.selectedPresets = this.selectedPresets.filter((preset) => ! sameName(preset, trimmed));
            this.custom = this.custom.map((item) => (
                sameName(item.name, trimmed) ? { ...item, included: false } : item
            ));

            const linkedId = nullableId(id);

            if (linkedId && ! this.archivedLinked.some((row) => row.id === linkedId)) {
                this.archivedLinked.push({ id: linkedId, text: trimmed });
            }

            this.workshopNotice = '';
            this.syncSelected();
        },

        async archiveWorkshop(name, id = null) {
            const trimmed = normalize(name);

            if (trimmed === '') {
                return;
            }

            if (typeof window !== 'undefined' && typeof window.confirm === 'function') {
                if (! window.confirm('Weet je zeker dat je deze workshop wilt archiveren?')) {
                    return;
                }
            }

            if (this.archiveUrl) {
                try {
                    const token = typeof document !== 'undefined'
                        ? (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '')
                        : '';
                    const response = await fetch(this.archiveUrl, {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': token,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({ name: trimmed }),
                        credentials: 'same-origin',
                    });

                    if (! response.ok) {
                        let message = 'De workshop kon niet worden gearchiveerd.';

                        try {
                            const body = await response.json();

                            if (body && typeof body.message === 'string' && body.message.trim() !== '') {
                                message = body.message;
                            }
                        } catch {
                            // Keep the Dutch fallback when the error body is not JSON.
                        }

                        this.workshopNotice = message;

                        return;
                    }
                } catch {
                    this.workshopNotice = 'De workshop kon niet worden gearchiveerd.';

                    return;
                }
            }

            this.markArchived(trimmed, id);
        },

        messageFor(key) {
            const messages = this.fieldErrors[key];

            return Array.isArray(messages) ? (messages[0] ?? '') : '';
        },

        textMessage(row) {
            const index = this.submitted.findIndex((item) => item.key === row.key);

            if (index < 0) {
                return '';
            }

            return this.messageFor(`workshops.${index}.text`) || this.messageFor(`workshops.${index}`);
        },

        optionMessage(optionIndex) {
            return this.messageFor(`answer_options.${optionIndex}.text`);
        },

        answerOptionsMessage() {
            return this.messageFor('answer_options');
        },

        addOption() {
            this.ensureOptions();

            if (this.options.length >= 5) {
                return;
            }

            this.options.push({ id: null, text: '', key: makeKey() });
        },

        removeOption(index) {
            if (! this.options || this.options.length <= 2) {
                return;
            }

            this.options.splice(index, 1);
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

            if (this.isArchived(name)) {
                this.workshopNotice = 'Deze workshop is gearchiveerd.';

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
                id: null,
                name,
                included: true,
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

    form.ensureOptions();
    form.syncSelected();

    return form;
}