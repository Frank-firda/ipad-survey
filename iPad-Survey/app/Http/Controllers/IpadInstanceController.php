<?php

namespace App\Http\Controllers;

use App\Models\IpadInstance;
use App\Models\Workshop;
use App\Models\WorkshopOption;
use App\Support\SafeQueryExceptionLog;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class IpadInstanceController extends Controller
{
    /**
     * @var list<string>
     */
    private const DEFAULT_ANSWERS = [
        'Zeer ontevreden',
        'Ontevreden',
        'Tevreden',
        'Zeer tevreden',
    ];

    public function index(Request $request): View
    {
        $status = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(['active', 'inactive', 'all'])],
        ], [
            'status.in' => 'Kies actief, inactief of alles.',
        ])['status'] ?? 'active';

        $instances = IpadInstance::query()
            ->withCount(['responses', 'workshopOptions'])
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->latest('created_at')
            ->get();

        return view('ipad-instances.index', compact('instances', 'status'));
    }

    public function create(): View
    {
        $ipadInstance = null;
        $catalog = Workshop::activeCatalog();
        $workshopRows = $this->workshopRows(null);
        $archivedLinked = [];
        $archivedNames = Workshop::archivedNames();
        $selectedWorkshops = $this->selectedWorkshopNames(null, $workshopRows);
        $workshops = $catalog->pluck('text')->all();
        $answerOptionRows = $this->answerOptionRows(null);
        $createdInstance = session('created_instance_id')
            ? IpadInstance::with(['workshopOptions.workshop', 'answerOptions'])->find(session('created_instance_id'))
            : null;

        return view('ipad-instances.form', compact(
            'ipadInstance',
            'selectedWorkshops',
            'workshops',
            'workshopRows',
            'archivedLinked',
            'archivedNames',
            'answerOptionRows',
            'createdInstance',
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedInstance($request);

        try {
            $instance = DB::transaction(function () use ($data): IpadInstance {
                $instance = IpadInstance::create([
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'header_text' => $data['header_text'] ?? IpadInstance::DEFAULT_PROMPT,
                    'question_text' => $data['question_text'] ?? IpadInstance::DEFAULT_PROMPT,
                    'pairing_code' => $this->newPairingCode(),
                ]);

                $this->syncWorkshops($instance, $data['workshops']);
                $this->syncAnswerOptions($instance, $data['answer_options']);

                return $instance;
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (QueryException $exception) {
            if (! $this->isConstraintViolation($exception)) {
                throw $exception;
            }

            SafeQueryExceptionLog::error(
                'Failed to create an iPad instance.',
                $exception,
                'create_ipad_instance',
            );

            return back()
                ->withInput()
                ->with('error', 'De iPad-instantie kon niet worden aangemaakt. Probeer het opnieuw.');
        }

        return redirect()
            ->route('ipad-instances.create')
            ->with('created_instance_id', $instance->id);
    }

    public function show(IpadInstance $ipadInstance): View
    {
        $ipadInstance->load([
            'workshopOptions.workshop',
            'answerOptions',
            'responses' => fn ($query) => $query->with('answerOption', 'workshopOption')->latest('created_at')->limit(10),
        ]);
        $ipadInstance->loadCount('responses');

        return view('ipad-instances.show', compact('ipadInstance'));
    }

    public function edit(IpadInstance $ipadInstance): View
    {
        $ipadInstance->load(['workshopOptions.workshop', 'answerOptions']);
        $catalog = Workshop::activeCatalog();
        $allRows = $this->workshopRows($ipadInstance, includeArchived: true);
        $workshopRows = array_values(array_filter(
            $allRows,
            fn (array $row) => ! ($row['archived'] ?? false),
        ));
        $archivedLinked = array_values(array_filter(
            $allRows,
            fn (array $row) => (bool) ($row['archived'] ?? false),
        ));
        $archivedNames = Workshop::archivedNames();
        $selectedWorkshops = $this->selectedWorkshopNames($ipadInstance, $workshopRows);
        $workshops = $catalog->pluck('text')->all();
        $answerOptionRows = $this->answerOptionRows($ipadInstance);
        $createdInstance = null;

        return view('ipad-instances.form', compact(
            'ipadInstance',
            'selectedWorkshops',
            'workshops',
            'workshopRows',
            'archivedLinked',
            'archivedNames',
            'answerOptionRows',
            'createdInstance',
        ));
    }

    public function update(Request $request, IpadInstance $ipadInstance): RedirectResponse
    {
        $data = $this->validatedInstance($request, $ipadInstance);

        try {
            DB::transaction(function () use ($data, $ipadInstance): void {
                $attributes = [
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                ];

                if (array_key_exists('header_text', $data)) {
                    $attributes['header_text'] = $data['header_text'];
                }

                if (array_key_exists('question_text', $data)) {
                    $attributes['question_text'] = $data['question_text'];
                }

                $ipadInstance->update($attributes);
                $this->syncWorkshops($ipadInstance, $data['workshops']);
                $this->syncAnswerOptions($ipadInstance, $data['answer_options']);
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (QueryException $exception) {
            if (! $this->isConstraintViolation($exception)) {
                throw $exception;
            }

            SafeQueryExceptionLog::error(
                'Failed to update an iPad instance.',
                $exception,
                'update_ipad_instance',
                $ipadInstance->id,
            );

            return back()
                ->withInput()
                ->with('error', 'De iPad-instantie kon niet worden bijgewerkt. Probeer het opnieuw.');
        }

        return redirect()
            ->route('ipad-instances.show', $ipadInstance)
            ->with('status', 'De iPad-instantie is bijgewerkt.');
    }

    public function destroy(IpadInstance $ipadInstance): RedirectResponse
    {
        try {
            $blocked = DB::transaction(function () use ($ipadInstance): bool {
                $locked = IpadInstance::query()->whereKey($ipadInstance->id)->lockForUpdate()->first();

                if (! $locked) {
                    return false;
                }

                if ($locked->responses()->exists()) {
                    return true;
                }

                $locked->delete();

                return false;
            });
        } catch (QueryException $exception) {
            if (! $this->isConstraintViolation($exception)) {
                throw $exception;
            }

            SafeQueryExceptionLog::error(
                'Failed to delete an iPad instance because related answers still exist.',
                $exception,
                'delete_ipad_instance',
                $ipadInstance->id,
            );

            $blocked = true;
        }

        if ($blocked) {
            return redirect()
                ->back(fallback: route('ipad-instances.show', $ipadInstance))
                ->with('error', 'Deze iPad-instantie kan niet worden verwijderd omdat er al antwoorden aan gekoppeld zijn.');
        }

        return redirect()
            ->route('ipad-instances.index')
            ->with('status', 'De iPad-instantie is verwijderd.');
    }

    public function toggle(Request $request, IpadInstance $ipadInstance): RedirectResponse
    {
        $request->validate([
            'is_active' => ['required', 'boolean'],
        ], [
            'is_active.required' => 'Geef aan of de instantie actief moet zijn.',
            'is_active.boolean' => 'Geef aan of de instantie actief moet zijn.',
        ]);
        $active = $request->boolean('is_active');

        $ipadInstance->update(['is_active' => $active]);

        return redirect()
            ->back(fallback: route('ipad-instances.index'))
            ->with('status', $active
                ? 'De iPad-instantie is geactiveerd.'
                : 'De iPad-instantie is gedeactiveerd.');
    }

    private function validatedInstance(Request $request, ?IpadInstance $instance = null): array
    {
        $merge = [];

        $workshops = is_array($request->input('workshops'))
            ? $this->normalizeWorkshopInput($request->input('workshops'))
            : [];

        if ($instance) {
            $instance->loadMissing('workshopOptions.workshop');
            $workshops = $this->keepArchivedWorkshops($instance, is_array($workshops) ? $workshops : []);
        }

        if ($workshops !== [] || $instance) {
            $merge['workshops'] = $workshops;
        }

        if (is_array($request->input('answer_options'))) {
            $merge['answer_options'] = $this->normalizeAnswerOptionInput($request->input('answer_options'));
        }

        $rawName = $request->attributes->get('untrimmed_name', $request->input('name'));

        if (is_string($rawName)) {
            $merge['name'] = trim($rawName);
        }

        foreach (['header_text', 'question_text'] as $field) {
            if (! $request->exists($field) || ! is_string($request->input($field))) {
                continue;
            }

            $trimmed = trim($request->input($field));
            $merge[$field] = $field === 'header_text' && $trimmed === '' ? null : $trimmed;
        }

        $request->merge($merge);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:1000'],
            'header_text' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'question_text' => ['sometimes', 'required', 'string', 'max:1000'],
            'workshops' => ['required', 'array', 'min:1', 'max:50'],
            'workshops.*.id' => ['nullable', 'integer'],
            'workshops.*.workshop_id' => ['nullable', 'integer'],
            'workshops.*.text' => ['required', 'string', 'max:255'],
            'answer_options' => ['required', 'array', 'min:2', 'max:5'],
            'answer_options.*.id' => ['nullable', 'integer'],
            'answer_options.*.text' => ['required', 'string', 'max:255'],
        ], [
            'name.required' => is_string($rawName) && $rawName !== '' && trim($rawName) === ''
                ? 'Een naam mag niet alleen uit spaties bestaan.'
                : 'Vul een naam in voor de iPad-instantie.',
            'header_text.max' => 'De koptekst mag maximaal 1000 tekens bevatten.',
            'question_text.required' => 'Vul de vraagtekst in.',
            'question_text.max' => 'De vraagtekst mag maximaal 1000 tekens bevatten.',
            'workshops.required' => 'Kies minimaal één workshop.',
            'workshops.min' => 'Kies minimaal één workshop.',
            'workshops.max' => 'Een instantie kan maximaal 50 workshops hebben.',
            'workshops.*.id.integer' => 'Een workshop hoort niet bij deze instantie.',
            'workshops.*.workshop_id.integer' => 'Deze workshop is niet geldig.',
            'workshops.*.text.required' => 'Vul een workshopnaam in.',
            'workshops.*.text.max' => 'Een workshopnaam mag maximaal 255 tekens bevatten.',
            'answer_options.required' => 'Voeg minimaal twee antwoordopties toe.',
            'answer_options.min' => 'Voeg minimaal twee antwoordopties toe.',
            'answer_options.max' => 'Een iPad-instantie kan maximaal vijf antwoordopties hebben.',
            'answer_options.*.id.integer' => 'Een antwoordoptie hoort niet bij deze instantie.',
            'answer_options.*.text.required' => 'Vul een antwoordoptie in.',
            'answer_options.*.text.max' => 'Een antwoordoptie mag maximaal 255 tekens bevatten.',
        ]);

        $errors = [
            ...$this->workshopBoundaryErrors($data['workshops'], $instance),
            ...$this->answerOptionBoundaryErrors($data['answer_options'], $instance),
        ];

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    /**
     * @param  list<array<string, mixed>>  $workshops
     * @return array<string, list<string>>
     */
    private function workshopBoundaryErrors(array $workshops, ?IpadInstance $instance): array
    {
        $ownedWorkshops = $instance
            ? $instance->workshopOptions()->with('workshop')->get()->keyBy('id')
            : collect();
        $errors = [];
        $seenTexts = [];
        $seenWorkshopIds = [];
        $seenCatalogIds = [];

        foreach ($workshops as $index => $row) {
            $id = isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null;
            $catalogId = isset($row['workshop_id']) && $row['workshop_id'] !== '' ? (int) $row['workshop_id'] : null;
            $text = mb_strtolower(trim((string) ($row['text'] ?? '')));

            if ($text !== '') {
                if (isset($seenTexts[$text])) {
                    $errors["workshops.{$index}.text"] = 'Een workshop kan maar één keer worden geselecteerd.';
                }

                $seenTexts[$text] = true;
            }

            if ($id) {
                if (isset($seenWorkshopIds[$id])) {
                    $errors["workshops.{$index}.id"] = 'Een workshop kan maar één keer worden geselecteerd.';
                }

                $seenWorkshopIds[$id] = true;

                if (! $ownedWorkshops->has($id)) {
                    $errors["workshops.{$index}.id"] = 'Een workshop hoort niet bij deze instantie.';
                }
            }

            if ($catalogId) {
                if (isset($seenCatalogIds[$catalogId])) {
                    $errors["workshops.{$index}.workshop_id"] = 'Een workshop kan maar één keer worden geselecteerd.';
                }

                $seenCatalogIds[$catalogId] = true;

                if (! Workshop::query()->whereKey($catalogId)->exists()) {
                    $errors["workshops.{$index}.workshop_id"] = 'Deze workshop is niet geldig.';
                }
            }

            $owned = $id ? $ownedWorkshops->get($id) : null;
            $catalog = $catalogId
                ? Workshop::query()->find($catalogId)
                : ($owned?->workshop ?? Workshop::findByName((string) ($row['text'] ?? '')));

            if (! $catalogId && ! $owned) {
                $insensitive = Workshop::findByNameInsensitive((string) ($row['text'] ?? ''));

                if ($insensitive && $insensitive->text !== trim((string) ($row['text'] ?? ''))) {
                    $errors["workshops.{$index}.text"] = 'Er bestaat al een workshop met deze naam.';
                }
            }
            $alreadyLinked = $owned && (
                ($catalog && (int) $owned->workshop_id === (int) $catalog->id)
                || mb_strtolower(trim((string) $owned->text)) === $text
            );

            if ($catalog?->isArchived() && ! $alreadyLinked) {
                $errors["workshops.{$index}.text"] = 'Deze workshop is gearchiveerd.';
            }
        }

        return $errors;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, list<string>>
     */
    private function answerOptionBoundaryErrors(array $rows, ?IpadInstance $instance): array
    {
        $allowedIds = $instance
            ? $instance->answerOptions()->pluck('id')->map(fn ($id) => (int) $id)->all()
            : [];
        $errors = [];
        $seenTexts = [];
        $seenIds = [];

        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $answerText = mb_strtolower(trim((string) ($row['text'] ?? '')));

            if ($answerText !== '') {
                if (isset($seenTexts[$answerText])) {
                    $errors["answer_options.{$index}.text"] = 'Antwoordopties moeten uniek zijn.';
                }

                $seenTexts[$answerText] = true;
            }

            $answerId = isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null;

            if (! $answerId) {
                continue;
            }

            if (isset($seenIds[$answerId]) || ! in_array($answerId, $allowedIds, true)) {
                $errors["answer_options.{$index}.id"] = 'Een antwoordoptie hoort niet bij deze instantie.';
            }

            $seenIds[$answerId] = true;
        }

        return $errors;
    }

    /**
     * @return list<array<string, mixed>>|mixed
     */
    private function normalizeWorkshopInput(mixed $workshops): mixed
    {
        if (! is_array($workshops)) {
            return $workshops;
        }

        foreach ($workshops as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            if (array_key_exists('text', $row) && is_string($row['text'])) {
                $workshops[$index]['text'] = trim($row['text']);
            }

            if (array_key_exists('id', $row) && ($row['id'] === '' || $row['id'] === null)) {
                $workshops[$index]['id'] = null;
            }

            if (array_key_exists('workshop_id', $row) && ($row['workshop_id'] === '' || $row['workshop_id'] === null)) {
                $workshops[$index]['workshop_id'] = null;
            }
        }

        return $workshops;
    }

    /**
     * @param  list<array<string, mixed>>  $workshops
     * @return list<array<string, mixed>>
     */
    private function keepArchivedWorkshops(IpadInstance $instance, array $workshops): array
    {
        $seenIds = [];
        $seenCatalogIds = [];
        $seenTexts = [];

        foreach ($workshops as $row) {
            if (! is_array($row)) {
                continue;
            }

            if (isset($row['id']) && $row['id'] !== '' && $row['id'] !== null) {
                $seenIds[(int) $row['id']] = true;
            }

            if (isset($row['workshop_id']) && $row['workshop_id'] !== '' && $row['workshop_id'] !== null) {
                $seenCatalogIds[(int) $row['workshop_id']] = true;
            }

            $text = mb_strtolower(trim((string) ($row['text'] ?? '')));

            if ($text !== '') {
                $seenTexts[$text] = true;
            }
        }

        foreach ($instance->workshopOptions as $workshop) {
            if (! $workshop->isArchived()) {
                continue;
            }

            if (
                isset($seenIds[$workshop->id])
                || ($workshop->workshop_id && isset($seenCatalogIds[$workshop->workshop_id]))
                || isset($seenTexts[mb_strtolower(trim((string) $workshop->text))])
            ) {
                continue;
            }

            $workshops[] = [
                'id' => $workshop->id,
                'workshop_id' => $workshop->workshop_id,
                'text' => $workshop->text,
            ];
        }

        return $workshops;
    }

    /**
     * @return list<array{id?: int|null, text: string}>
     */
    private function normalizeAnswerOptionInput(mixed $rows): array
    {
        if (! is_array($rows)) {
            return [];
        }

        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            if (array_key_exists('text', $row) && is_string($row['text'])) {
                $rows[$index]['text'] = trim($row['text']);
            }

            if (array_key_exists('id', $row) && ($row['id'] === '' || $row['id'] === null)) {
                $rows[$index]['id'] = null;
            }
        }

        return $rows;
    }

    /**
     * Rows the admin form can render without using the workshop name as an array key.
     *
     * @return list<array{id: int|null, workshop_id: int|null, text: string, archived: bool}>
     */
    private function workshopRows(?IpadInstance $instance, bool $includeArchived = false): array
    {
        $old = old('workshops');

        if (is_array($old) && $this->isStructuredWorkshopList($old)) {
            return collect($old)->map(function ($row) {
                $text = trim((string) ($row['text'] ?? ''));
                $catalogId = isset($row['workshop_id']) && $row['workshop_id'] !== '' ? (int) $row['workshop_id'] : null;
                $catalog = $catalogId
                    ? Workshop::query()->find($catalogId)
                    : Workshop::findByName($text);

                return [
                    'id' => isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null,
                    'workshop_id' => $catalog?->id ?? $catalogId,
                    'text' => $text,
                    'archived' => (bool) $catalog?->isArchived(),
                ];
            })->filter(fn (array $row) => $includeArchived || ! $row['archived'])
                ->values()
                ->all();
        }

        if (! $instance) {
            return [];
        }

        return $instance->workshopOptions
            ->filter(fn (WorkshopOption $workshop) => $includeArchived || ! $workshop->isArchived())
            ->map(fn (WorkshopOption $workshop) => [
                'id' => $workshop->id,
                'workshop_id' => $workshop->workshop_id,
                'text' => $workshop->workshop?->text ?? $workshop->text,
                'archived' => $workshop->isArchived(),
            ])->values()->all();
    }

    /**
     * @return list<array{id: int|null, text: string}>
     */
    private function answerOptionRows(?IpadInstance $instance): array
    {
        $old = old('answer_options');

        if (is_array($old)) {
            return collect($old)->map(fn ($option) => [
                'id' => is_array($option) && isset($option['id']) && $option['id'] !== '' ? (int) $option['id'] : null,
                'text' => trim((string) (is_array($option) ? ($option['text'] ?? '') : '')),
            ])->values()->all();
        }

        if ($instance && $instance->answerOptions->isNotEmpty()) {
            return $instance->answerOptions->map(fn ($option) => [
                'id' => $option->id,
                'text' => $option->text,
            ])->values()->all();
        }

        return collect(self::DEFAULT_ANSWERS)->map(fn (string $text) => [
            'id' => null,
            'text' => $text,
        ])->all();
    }

    /**
     * @param  list<array{id: int|null, text: string}>  $workshopRows
     * @return list<string>
     */
    private function selectedWorkshopNames(?IpadInstance $instance, array $workshopRows): array
    {
        $old = old('workshops');

        if (is_array($old) && ! $this->isStructuredWorkshopList($old)) {
            return collect($old)
                ->filter(fn ($name) => is_string($name) && trim($name) !== '')
                ->map(fn (string $name) => trim($name))
                ->values()
                ->all();
        }

        if ($workshopRows !== []) {
            return collect($workshopRows)->pluck('text')->filter(fn ($text) => $text !== '')->values()->all();
        }

        return $instance?->workshopOptions->pluck('text')->all() ?? [];
    }

    /**
     * @param  array<int|string, mixed>  $rows
     */
    private function isStructuredWorkshopList(array $rows): bool
    {
        $first = reset($rows);

        return is_array($first) && array_key_exists('text', $first);
    }

    /**
     * @param  list<array{id?: int|null, workshop_id?: int|null, text: string}>  $workshops
     */
    private function syncWorkshops(IpadInstance $instance, array $workshops): void
    {
        $existing = $instance->workshopOptions()->with('workshop')->get()->keyBy('id');
        $keep = [];

        foreach ($workshops as $index => $row) {
            $id = isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null;
            $catalogId = isset($row['workshop_id']) && $row['workshop_id'] !== '' ? (int) $row['workshop_id'] : null;
            $option = $id ? $existing->get($id) : null;

            if ($id && ! $option) {
                throw ValidationException::withMessages([
                    "workshops.{$index}.id" => 'Een workshop hoort niet bij deze instantie.',
                ]);
            }

            $catalog = $this->resolveCatalogWorkshop($row, $option, $catalogId);

            if (! $option) {
                $option = $existing->first(
                    fn (WorkshopOption $owned) => (int) $owned->workshop_id === (int) $catalog->id,
                );
            }

            if ($option) {
                if ((int) $option->workshop_id !== (int) $catalog->id) {
                    $option->update([
                        'workshop_id' => $catalog->id,
                        'text' => $catalog->text,
                    ]);
                } elseif (trim((string) $row['text']) !== $catalog->text) {
                    $this->renameCatalogWorkshop($catalog, trim((string) $row['text']), $index);
                    $option->refresh();
                }
            } else {
                if (trim((string) $row['text']) !== $catalog->text && ! $catalogId) {
                    $this->renameCatalogWorkshop($catalog, trim((string) $row['text']), $index);
                }

                $option = $instance->workshopOptions()->create([
                    'workshop_id' => $catalog->id,
                    'text' => $catalog->fresh()->text,
                ]);
            }

            $keep[] = $option->id;
        }

        $instance->workshopOptions()->with('workshop')->whereNotIn('id', $keep)->get()->each(function (WorkshopOption $workshop) use (&$keep): void {
            if ($workshop->isArchived()) {
                $keep[] = $workshop->id;

                return;
            }

            if ($workshop->responses()->exists()) {
                throw ValidationException::withMessages([
                    'workshops' => 'De workshop "'.$workshop->text.'" kan niet worden losgekoppeld omdat er al antwoorden aan gekoppeld zijn.',
                ]);
            }

            try {
                $workshop->delete();
            } catch (QueryException $exception) {
                if (! $this->isConstraintViolation($exception)) {
                    throw $exception;
                }

                throw ValidationException::withMessages([
                    'workshops' => 'De workshop "'.$workshop->text.'" kan niet worden losgekoppeld omdat er al antwoorden aan gekoppeld zijn.',
                ]);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function resolveCatalogWorkshop(array $row, ?WorkshopOption $option, ?int $catalogId): Workshop
    {
        if ($catalogId) {
            $catalog = Workshop::query()->find($catalogId);

            if (! $catalog) {
                throw ValidationException::withMessages([
                    'workshops' => 'Deze workshop is niet geldig.',
                ]);
            }

            return $catalog;
        }

        if ($option?->workshop) {
            return $option->workshop;
        }

        $text = trim((string) ($row['text'] ?? ''));
        $existing = Workshop::findByName($text);

        if ($existing) {
            return $existing;
        }

        $insensitive = Workshop::findByNameInsensitive($text);

        if ($insensitive) {
            throw ValidationException::withMessages([
                'workshops' => 'Er bestaat al een workshop met deze naam.',
            ]);
        }

        return Workshop::findOrCreateByName($text);
    }

    private function renameCatalogWorkshop(Workshop $catalog, string $text, int $index): void
    {
        if ($text === '' || $text === $catalog->text) {
            return;
        }

        $taken = Workshop::findByNameInsensitive($text);

        if ($taken && (int) $taken->id !== (int) $catalog->id) {
            throw ValidationException::withMessages([
                "workshops.{$index}.text" => 'Er bestaat al een workshop met deze naam.',
            ]);
        }

        $catalog->renameTo($text);
    }

    /**
     * @param  list<array{id?: int|null, text: string}>  $rows
     */
    private function syncAnswerOptions(IpadInstance $instance, array $rows): void
    {
        $kept = [];

        foreach (array_values($rows) as $index => $row) {
            $text = trim($row['text']);
            $id = isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null;

            if ($id) {
                $option = $instance->answerOptions()->whereKey($id)->first();

                if (! $option) {
                    throw ValidationException::withMessages([
                        "answer_options.{$index}.id" => 'Een antwoordoptie hoort niet bij deze instantie.',
                    ]);
                }

                $option->update([
                    'text' => $text,
                    'sort_order' => $index + 1,
                    'value' => $index + 1,
                ]);
            } else {
                $option = $instance->answerOptions()->create([
                    'text' => $text,
                    'value' => $index + 1,
                    'sort_order' => $index + 1,
                ]);
            }

            $kept[] = $option->id;
        }

        $instance->answerOptions()->whereNotIn('id', $kept)->get()->each(function ($option): void {
            if ($option->responses()->exists()) {
                throw ValidationException::withMessages([
                    'answer_options' => 'De antwoordoptie "'.$option->text.'" kan niet worden verwijderd omdat er al antwoorden aan gekoppeld zijn.',
                ]);
            }

            try {
                $option->delete();
            } catch (QueryException $exception) {
                if (! $this->isConstraintViolation($exception)) {
                    throw $exception;
                }

                throw ValidationException::withMessages([
                    'answer_options' => 'De antwoordoptie "'.$option->text.'" kan niet worden verwijderd omdat er al antwoorden aan gekoppeld zijn.',
                ]);
            }
        });
    }

    private function isConstraintViolation(QueryException $exception): bool
    {
        if ($exception instanceof UniqueConstraintViolationException) {
            return true;
        }

        $sqlState = (string) ($exception->errorInfo[0] ?? '');

        return str_starts_with($sqlState, '23');
    }

    private function newPairingCode(): string
    {
        do {
            $code = 'FIR-'.Str::upper(Str::random(4)).'-'.Str::upper(Str::random(4));
        } while (IpadInstance::where('pairing_code', $code)->exists());

        return $code;
    }
}
