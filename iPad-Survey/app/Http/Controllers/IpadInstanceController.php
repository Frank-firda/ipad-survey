<?php

namespace App\Http\Controllers;

use App\Models\IpadInstance;
use App\Models\WorkshopOption;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class IpadInstanceController extends Controller
{
    private const WORKSHOPS = [
        'Workshop Software Development',
        'Workshop Media & Design',
        'Workshop Techniek',
        'Workshop Zorg & Welzijn',
        'Workshop Ondernemen',
    ];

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
        $workshopRows = $this->workshopRows(null);
        $selectedWorkshops = $this->selectedWorkshopNames(null, $workshopRows);
        $workshops = $this->workshopCatalog(null, $selectedWorkshops);
        $answerOptionState = $this->answerOptionState($workshopRows, $selectedWorkshops);
        $createdInstance = session('created_instance_id')
            ? IpadInstance::with('workshopOptions.answerOptions')->find(session('created_instance_id'))
            : null;

        return view('ipad-instances.form', compact(
            'ipadInstance',
            'selectedWorkshops',
            'workshops',
            'workshopRows',
            'answerOptionState',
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

                return $instance;
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (QueryException $exception) {
            Log::error('Failed to create an iPad instance.', ['exception' => $exception]);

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
            'workshopOptions.answerOptions',
            'responses' => fn ($query) => $query->with('answerOption', 'workshopOption')->latest('created_at')->limit(10),
        ]);
        $ipadInstance->loadCount('responses');

        return view('ipad-instances.show', compact('ipadInstance'));
    }

    public function edit(IpadInstance $ipadInstance): View
    {
        $ipadInstance->load('workshopOptions.answerOptions');
        $workshopRows = $this->workshopRows($ipadInstance);
        $selectedWorkshops = $this->selectedWorkshopNames($ipadInstance, $workshopRows);
        $workshops = $this->workshopCatalog($ipadInstance, $selectedWorkshops);
        $answerOptionState = $this->answerOptionState($workshopRows, $selectedWorkshops);
        $createdInstance = null;

        return view('ipad-instances.form', compact(
            'ipadInstance',
            'selectedWorkshops',
            'workshops',
            'workshopRows',
            'answerOptionState',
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
            });
        } catch (ValidationException $exception) {
            throw $exception;
        }

        return redirect()
            ->route('ipad-instances.show', $ipadInstance)
            ->with('status', 'De iPad-instantie is bijgewerkt.');
    }

    public function destroy(IpadInstance $ipadInstance): RedirectResponse
    {
        if ($ipadInstance->responses()->exists()) {
            return redirect()
                ->back(fallback: route('ipad-instances.show', $ipadInstance))
                ->with('error', 'Deze iPad-instantie kan niet worden verwijderd omdat er al antwoorden aan gekoppeld zijn.');
        }

        $ipadInstance->delete();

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

        if (is_array($request->input('workshops'))) {
            $merge['workshops'] = $this->normalizeWorkshopInput($request->input('workshops'));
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
            'workshops.*.text' => ['required', 'string', 'max:255'],
            'workshops.*.answer_options' => ['required', 'array', 'min:2'],
            'workshops.*.answer_options.*.id' => ['nullable', 'integer'],
            'workshops.*.answer_options.*.text' => ['required', 'string', 'max:255'],
        ], [
            'name.required' => 'Vul een naam in voor de iPad-instantie.',
            'header_text.max' => 'De koptekst mag maximaal 1000 tekens bevatten.',
            'question_text.required' => 'Vul de vraagtekst in.',
            'question_text.max' => 'De vraagtekst mag maximaal 1000 tekens bevatten.',
            'workshops.required' => 'Selecteer minimaal één workshop.',
            'workshops.min' => 'Selecteer minimaal één workshop.',
            'workshops.max' => 'Een instantie kan maximaal 50 workshops hebben.',
            'workshops.*.id.integer' => 'Een workshop hoort niet bij deze instantie.',
            'workshops.*.text.required' => 'Vul een workshopnaam in.',
            'workshops.*.text.max' => 'Een workshopnaam mag maximaal 255 tekens bevatten.',
            'workshops.*.answer_options.required' => 'Voeg minimaal twee antwoordopties toe.',
            'workshops.*.answer_options.min' => 'Voeg minimaal twee antwoordopties toe.',
            'workshops.*.answer_options.*.id.integer' => 'Een antwoordoptie hoort niet bij deze workshop.',
            'workshops.*.answer_options.*.text.required' => 'Vul een antwoordoptie in.',
            'workshops.*.answer_options.*.text.max' => 'Een antwoordoptie mag maximaal 255 tekens bevatten.',
        ]);

        $this->assertWorkshopBoundaries($data['workshops'], $instance);

        return $data;
    }

    /**
     * @param  list<array<string, mixed>>  $workshops
     */
    private function assertWorkshopBoundaries(array $workshops, ?IpadInstance $instance): void
    {
        $ownedWorkshops = $instance
            ? $instance->workshopOptions()->with('answerOptions')->get()->keyBy('id')
            : collect();
        $errors = [];
        $seenTexts = [];
        $seenWorkshopIds = [];

        foreach ($workshops as $index => $row) {
            $id = isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null;
            $text = mb_strtolower(trim((string) ($row['text'] ?? '')));
            $workshop = null;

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
                $workshop = $ownedWorkshops->get($id);

                if (! $workshop) {
                    $errors["workshops.{$index}.id"] = 'Een workshop hoort niet bij deze instantie.';
                }
            }

            $answers = $row['answer_options'] ?? [];

            if (! is_array($answers)) {
                continue;
            }

            $seenAnswers = [];
            $seenAnswerIds = [];
            $allowedAnswerIds = $workshop
                ? $workshop->answerOptions->pluck('id')->map(fn ($answerId) => (int) $answerId)->all()
                : [];

            foreach ($answers as $answerIndex => $answer) {
                if (! is_array($answer)) {
                    continue;
                }

                $answerText = mb_strtolower(trim((string) ($answer['text'] ?? '')));

                if ($answerText !== '') {
                    if (isset($seenAnswers[$answerText])) {
                        $errors["workshops.{$index}.answer_options.{$answerIndex}.text"] = 'Antwoordopties binnen een workshop moeten uniek zijn.';
                    }

                    $seenAnswers[$answerText] = true;
                }

                $answerId = isset($answer['id']) && $answer['id'] !== '' ? (int) $answer['id'] : null;

                if (! $answerId) {
                    continue;
                }

                if (isset($seenAnswerIds[$answerId]) || ! in_array($answerId, $allowedAnswerIds, true)) {
                    $errors["workshops.{$index}.answer_options.{$answerIndex}.id"] = 'Een antwoordoptie hoort niet bij deze workshop.';
                }

                $seenAnswerIds[$answerId] = true;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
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

            if (! isset($row['answer_options']) || ! is_array($row['answer_options'])) {
                continue;
            }

            foreach ($row['answer_options'] as $answerIndex => $answer) {
                if (! is_array($answer)) {
                    continue;
                }

                if (array_key_exists('text', $answer) && is_string($answer['text'])) {
                    $workshops[$index]['answer_options'][$answerIndex]['text'] = trim($answer['text']);
                }

                if (array_key_exists('id', $answer) && ($answer['id'] === '' || $answer['id'] === null)) {
                    $workshops[$index]['answer_options'][$answerIndex]['id'] = null;
                }
            }
        }

        return $workshops;
    }

    /**
     * Rows the admin form can render without using the workshop name as an array key.
     *
     * @return list<array{id: int|null, text: string, answer_options: list<array{id: int|null, text: string}>}>
     */
    private function workshopRows(?IpadInstance $instance): array
    {
        $old = old('workshops');

        if (is_array($old) && $this->isStructuredWorkshopList($old)) {
            return collect($old)->map(function ($row) {
                $answers = is_array($row['answer_options'] ?? null) ? $row['answer_options'] : [];

                return [
                    'id' => isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null,
                    'text' => trim((string) ($row['text'] ?? '')),
                    'answer_options' => collect($answers)->map(fn ($option) => [
                        'id' => is_array($option) && isset($option['id']) && $option['id'] !== '' ? (int) $option['id'] : null,
                        'text' => trim((string) (is_array($option) ? ($option['text'] ?? '') : '')),
                    ])->values()->all(),
                ];
            })->values()->all();
        }

        if (! $instance) {
            return [];
        }

        return $instance->workshopOptions->map(fn (WorkshopOption $workshop) => [
            'id' => $workshop->id,
            'text' => $workshop->text,
            'answer_options' => $workshop->answerOptions->map(fn ($option) => [
                'id' => $option->id,
                'text' => $option->text,
            ])->values()->all(),
        ])->values()->all();
    }

    /**
     * @param  list<array{id: int|null, text: string, answer_options: list<array{id: int|null, text: string}>}>  $workshopRows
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

        return is_array($first) && (array_key_exists('text', $first) || array_key_exists('answer_options', $first));
    }

    /**
     * Preset workshop names plus any names already stored or submitted, so the
     * existing checkbox form can still render custom workshops.
     *
     * @param  list<string>  $selectedWorkshops
     * @return list<string>
     */
    private function workshopCatalog(?IpadInstance $instance, array $selectedWorkshops): array
    {
        $current = $instance?->workshopOptions->pluck('text')->all() ?? [];
        $names = [];

        foreach ([...self::WORKSHOPS, ...$current, ...$selectedWorkshops] as $name) {
            if (! is_string($name)) {
                continue;
            }

            $name = trim($name);

            if ($name === '' || in_array($name, $names, true)) {
                continue;
            }

            $names[] = $name;
        }

        return $names;
    }

    /**
     * @param  list<array{id: int|null, text: string, answer_options: list<array{id: int|null, text: string}>}>  $workshopRows
     * @param  list<string>  $selectedWorkshops
     * @return array<string, list<array{id: int|null, text: string, key: string}>>
     */
    private function answerOptionState(array $workshopRows, array $selectedWorkshops): array
    {
        $state = [];

        foreach ($workshopRows as $row) {
            if ($row['text'] === '') {
                continue;
            }

            $state[$row['text']] = collect($row['answer_options'])->map(fn ($option) => [
                'id' => $option['id'],
                'text' => $option['text'],
                'key' => $option['id'] ? 'option-'.$option['id'] : (string) Str::random(8),
            ])->values()->all();
        }

        foreach ($selectedWorkshops as $workshop) {
            if (! is_string($workshop) || (isset($state[$workshop]) && $state[$workshop] !== [])) {
                continue;
            }

            $state[$workshop] = collect(self::DEFAULT_ANSWERS)->map(fn (string $text) => [
                'id' => null,
                'text' => $text,
                'key' => (string) Str::random(8),
            ])->all();
        }

        return $state;
    }

    /**
     * @param  list<array{id?: int|null, text: string, answer_options: list<array{id?: int|null, text: string}>}>  $workshops
     */
    private function syncWorkshops(IpadInstance $instance, array $workshops): void
    {
        $existing = $instance->workshopOptions()->with('answerOptions')->get()->keyBy('id');
        $keep = [];

        foreach ($workshops as $index => $row) {
            $id = isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null;
            $workshop = $id ? $existing->get($id) : null;

            if ($id && ! $workshop) {
                throw ValidationException::withMessages([
                    "workshops.{$index}.id" => 'Een workshop hoort niet bij deze instantie.',
                ]);
            }

            if ($workshop) {
                $workshop->update(['text' => $row['text']]);
            } else {
                $workshop = $instance->workshopOptions()->create(['text' => $row['text']]);
            }

            $keep[] = $workshop->id;
            $this->syncAnswerOptions($workshop, $row['answer_options'], $index);
        }

        $instance->workshopOptions()->whereNotIn('id', $keep)->get()->each(function (WorkshopOption $workshop): void {
            if ($workshop->responses()->exists()) {
                throw ValidationException::withMessages([
                    'workshops' => 'De workshop "'.$workshop->text.'" kan niet worden losgekoppeld omdat er al antwoorden aan gekoppeld zijn.',
                ]);
            }

            $workshop->delete();
        });
    }

    /**
     * @param  list<array{id?: int|null, text: string}>  $rows
     */
    private function syncAnswerOptions(WorkshopOption $workshop, array $rows, int $workshopIndex): void
    {
        $kept = [];

        foreach (array_values($rows) as $index => $row) {
            $text = trim($row['text']);
            $id = isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null;

            if ($id) {
                $option = $workshop->answerOptions()->whereKey($id)->first();

                if (! $option) {
                    throw ValidationException::withMessages([
                        "workshops.{$workshopIndex}.answer_options.{$index}.id" => 'Een antwoordoptie hoort niet bij deze workshop.',
                    ]);
                }

                $option->update([
                    'text' => $text,
                    'sort_order' => $index + 1,
                ]);
            } else {
                $option = $workshop->answerOptions()->create([
                    'text' => $text,
                    'value' => $index + 1,
                    'sort_order' => $index + 1,
                ]);
            }

            $kept[] = $option->id;
        }

        $workshop->answerOptions()->whereNotIn('id', $kept)->get()->each(function ($option) use ($workshopIndex): void {
            if ($option->responses()->exists()) {
                throw ValidationException::withMessages([
                    "workshops.{$workshopIndex}.answer_options" => 'De antwoordoptie "'.$option->text.'" kan niet worden verwijderd omdat er al antwoorden aan gekoppeld zijn.',
                ]);
            }

            $option->delete();
        });
    }

    private function newPairingCode(): string
    {
        do {
            $code = 'FIR-'.Str::upper(Str::random(4)).'-'.Str::upper(Str::random(4));
        } while (IpadInstance::where('pairing_code', $code)->exists());

        return $code;
    }
}
