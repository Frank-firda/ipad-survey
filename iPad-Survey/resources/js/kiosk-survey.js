export function ratingKey(text) {
    return String(text ?? '').trim().toLocaleLowerCase('nl-NL');
}

export function findAnswer(answers, workshopId, ratingText) {
    const options = answers?.[String(workshopId)] ?? [];
    const key = ratingKey(ratingText);

    if (key === '') {
        return null;
    }

    return options.find((option) => ratingKey(option.text) === key) ?? null;
}

/**
 * A visitor can choose a workshop and a rating in either order.
 * The response is ready to save only when both are present and the rating
 * belongs to the chosen workshop.
 */
export function applyChoice(current, choice, answers) {
    const workshopId = choice.type === 'workshop'
        ? String(choice.workshopId ?? '')
        : String(current.workshopId ?? '');
    const ratingText = choice.type === 'rating'
        ? String(choice.ratingText ?? '')
        : String(current.ratingText ?? '');

    if (!workshopId || ratingKey(ratingText) === '') {
        return {
            workshopId,
            ratingText,
            answerId: '',
            submit: false,
            message: !workshopId && ratingKey(ratingText) !== '' ? 'hint' : '',
        };
    }

    const match = findAnswer(answers, workshopId, ratingText);

    if (!match) {
        return {
            workshopId,
            ratingText: '',
            answerId: '',
            submit: false,
            message: 'mismatch',
        };
    }

    return {
        workshopId,
        ratingText: match.text,
        answerId: String(match.id),
        submit: true,
        message: '',
    };
}

export function kioskSurvey(config = {}) {
    return {
        sent: Boolean(config.sent),
        workshopId: config.workshopId ? String(config.workshopId) : '',
        ratingText: config.ratingText ? String(config.ratingText) : '',
        answerId: '',
        message: '',
        sending: false,
        answers: config.answers ?? {},
        init() {
            if (this.sent) {
                setTimeout(() => {
                    this.sent = false;
                }, 1800);
            }
        },
        isRatingSelected(text) {
            return ratingKey(this.ratingText) !== '' && ratingKey(this.ratingText) === ratingKey(text);
        },
        chooseWorkshop(workshopId) {
            this.commit({ type: 'workshop', workshopId });
        },
        chooseRating(ratingText) {
            this.commit({ type: 'rating', ratingText });
        },
        commit(choice) {
            if (this.sending) {
                return;
            }

            const next = applyChoice(
                { workshopId: this.workshopId, ratingText: this.ratingText },
                choice,
                this.answers,
            );

            this.workshopId = next.workshopId;
            this.ratingText = next.ratingText;
            this.answerId = next.answerId;
            this.message = next.message;

            if (!next.submit) {
                return;
            }

            this.sending = true;
            this.$nextTick(() => {
                const form = this.$refs.form;
                const workshops = form.elements.workshop_option_id;

                if (workshops && typeof workshops.length === 'number') {
                    workshops.value = this.workshopId;
                } else if (workshops) {
                    workshops.checked = true;
                }

                if (form.elements.answer_option_id) {
                    form.elements.answer_option_id.value = this.answerId;
                }

                form.requestSubmit();
            });
        },
        onSubmit(event) {
            if (this.sending && this.workshopId && this.answerId) {
                return;
            }

            event.preventDefault();
            this.sending = false;
            this.message = this.workshopId ? 'need-rating' : 'need-workshop';
        },
    };
}
