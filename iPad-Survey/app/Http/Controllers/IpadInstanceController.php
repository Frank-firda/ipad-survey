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
        $selectedWorkshops = old('workshops', []);
        $workshops = $this->workshopCatalog(null);
        $answerOptionState = $this->answerOptionState(null, $selectedWorkshops);
        $createdInstance = session('created_instance_id')
            ? IpadInstance::with('workshopOptions')->find(session('created_instance_id'))
            : null;

        return view('ipad-instances.form', compact(
            'ipadInstance',
            'selectedWorkshops',
            'workshops',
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

                $this->syncWorkshops($instance, $data['workshops'], $data['answer_options'] ?? []);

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
        $workshops = $this->workshopCatalog($ipadInstance);
        $selectedWorkshops = old('workshops', $ipadInstance->workshopOptions->pluck('text')->all());
        $answerOptionState = $this->answerOptionState($ipadInstance, $selectedWorkshops);
        $createdInstance = null;

        return view('ipad-instances.form', compact(
            'ipadInstance',
            'selectedWorkshops',
            'workshops',
            'answerOptionState',
            'createdInstance',
        ));
    }

    public function update(Request $request, IpadInstance $ipadInstance): RedirectResponse
    {
        $data = $this->validatedInstance($request);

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
                $this->syncWorkshops($ipadInstance, $data['workshops'], $data['answer_options'] ?? []);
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
        $ipadInstance->delete();

        return redirect()
            ->route('ipad-instances.index')
            ->with('status', 'De iPad-instantie is verwijderd.');
    }

    public function toggle(Request $request, IpadInstance $ipadInstance): RedirectResponse
    {
        if ($request->exists('is_active')) {
            $request->validate([
                'is_active' => ['boolean'],
            ], [
                'is_active.boolean' => 'Geef aan of de instantie actief moet zijn.',
            ]);
            $active = $request->boolean('is_active');
        } else {
            $active = ! $ipadInstance->is_active;
        }

        $ipadInstance->update(['is_active' => $active]);

        return redirect()
            ->back(fallback: route('ipad-instances.index'))
            ->with('status', $active
                ? 'De iPad-instantie is geactiveerd.'
                : 'De iPad-instantie is gedeactiveerd.');
    }

    private function validatedInstance(Request $request): array
    {
        $merge = [
            'answer_options' => $this->normalizeAnswerInput($request->input('answer_options')),
        ];

        if (is_array($request->input('workshops'))) {
            $merge['workshops'] = array_map(
                fn ($name) => is_string($name) ? trim($name) : $name,
                $request->input('workshops'),
            );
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
            'workshops.*' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
            'answer_options' => ['nullable', 'array'],
            'answer_options.*' => ['array', 'min:2'],
            'answer_options.*.*.id' => ['nullable', 'integer'],
            'answer_options.*.*.text' => ['required', 'string', 'max:255'],
        ], [
            'name.required' => 'Vul een naam in voor de iPad-instantie.',
            'header_text.max' => 'De koptekst mag maximaal 1000 tekens bevatten.',
            'question_text.required' => 'Vul de vraagtekst in.',
            'question_text.max' => 'De vraagtekst mag maximaal 1000 tekens bevatten.',
            'workshops.required' => 'Selecteer minimaal één workshop.',
            'workshops.min' => 'Selecteer minimaal één workshop.',
            'workshops.max' => 'Een instantie kan maximaal 50 workshops hebben.',
            'workshops.*.required' => 'Vul een workshopnaam in.',
            'workshops.*.max' => 'Een workshopnaam mag maximaal 255 tekens bevatten.',
            'workshops.*.distinct' => 'Een workshop kan maar één keer worden geselecteerd.',
            'answer_options.*.min' => 'Voeg minimaal twee antwoordopties toe.',
            'answer_options.*.*.text.required' => 'Vul een antwoordoptie in.',
            'answer_options.*.*.text.max' => 'Een antwoordoptie mag maximaal 255 tekens bevatten.',
        ]);

        $this->assertDistinctAnswerTexts($data['workshops'], $data['answer_options'] ?? []);

        return $data;
    }

    /**
     * Preset workshop names plus any names already stored or submitted, so the
     * existing checkbox form can still render custom workshops.
     *
     * @return list<string>
     */
    private function workshopCatalog(?IpadInstance $instance): array
    {
        $current = $instance?->workshopOptions->pluck('text')->all() ?? [];
        $submitted = old('workshops', []);

        if (! is_array($submitted)) {
            $submitted = [];
        }

        $names = [];

        foreach ([...self::WORKSHOPS, ...$current, ...$submitted] as $name) {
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
     * @param  list<string>  $selectedWorkshops
     * @return array<string, list<array{id: int|null, text: string, key: string}>>
     */
    private function answerOptionState(?IpadInstance $instance, array $selectedWorkshops): array
    {
        $old = old('answer_options');
        $state = [];

        if (is_array($old)) {
            foreach ($old as $workshop => $rows) {
                if (! is_array($rows)) {
                    continue;
                }

                $state[$workshop] = collect($rows)->map(fn ($row) => [
                    'id' => isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null,
                    'text' => (string) ($row['text'] ?? ''),
                    'key' => (string) Str::random(8),
                ])->values()->all();
            }
        } elseif ($instance) {
            $state = $instance->workshopOptions->mapWithKeys(fn (WorkshopOption $workshop) => [
                $workshop->text => $workshop->answerOptions->map(fn ($option) => [
                    'id' => $option->id,
                    'text' => $option->text,
                    'key' => 'option-'.$option->id,
                ])->values()->all(),
            ])->all();
        }

        foreach ($selectedWorkshops as $workshop) {
            if (! isset($state[$workshop]) || $state[$workshop] === []) {
                $state[$workshop] = collect(self::DEFAULT_ANSWERS)->map(fn (string $text) => [
                    'id' => null,
                    'text' => $text,
                    'key' => (string) Str::random(8),
                ])->all();
            }
        }

        return $state;
    }

    private function normalizeAnswerInput(mixed $input): ?array
    {
        if (! is_array($input)) {
            return null;
        }

        foreach ($input as $workshop => $rows) {
            if (! is_array($rows)) {
                continue;
            }

            foreach ($rows as $index => $row) {
                if (is_array($row) && (($row['id'] ?? '') === '')) {
                    $input[$workshop][$index]['id'] = null;
                }
            }
        }

        return $input;
    }

    /**
     * @param  list<string>  $workshops
     * @param  array<string, list<array{text?: string}>>  $payload
     */
    private function assertDistinctAnswerTexts(array $workshops, array $payload): void
    {
        $errors = [];

        foreach (array_keys($payload) as $name) {
            if (! in_array($name, $workshops, true)) {
                $errors['answer_options'] = 'Antwoordopties horen bij een geselecteerde workshop.';
            }
        }

        foreach ($workshops as $name) {
            if (! isset($payload[$name]) || ! is_array($payload[$name])) {
                continue;
            }

            $seen = [];

            foreach ($payload[$name] as $index => $row) {
                $text = mb_strtolower(trim((string) ($row['text'] ?? '')));

                if ($text === '') {
                    continue;
                }

                if (isset($seen[$text])) {
                    $errors["answer_options.{$name}.{$index}.text"] = 'Antwoordopties binnen een workshop moeten uniek zijn.';
                }

                $seen[$text] = true;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  list<string>  $names
     * @param  array<string, list<array{id?: int|null, text: string}>>  $payload
     */
    private function syncWorkshops(IpadInstance $instance, array $names, array $payload): void
    {
        $existing = $instance->workshopOptions()->with('answerOptions')->get()->keyBy('text');
        $keep = [];

        foreach ($names as $name) {
            $workshop = $existing->get($name) ?? $instance->workshopOptions()->create(['text' => $name]);
            $keep[] = $workshop->id;
            $rows = $payload[$name] ?? $this->defaultAnswerRows();
            $this->syncAnswerOptions($workshop, $rows);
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
     * @return list<array{id: null, text: string}>
     */
    private function defaultAnswerRows(): array
    {
        return collect(self::DEFAULT_ANSWERS)->map(fn (string $text) => [
            'id' => null,
            'text' => $text,
        ])->all();
    }

    /**
     * @param  list<array{id?: int|null, text: string}>  $rows
     */
    private function syncAnswerOptions(WorkshopOption $workshop, array $rows): void
    {
        $kept = [];

        foreach (array_values($rows) as $index => $row) {
            $text = trim($row['text']);
            $id = isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null;

            if ($id) {
                $option = $workshop->answerOptions()->whereKey($id)->first();

                if (! $option) {
                    throw ValidationException::withMessages([
                        'answer_options' => 'Een antwoordoptie hoort niet bij deze workshop.',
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

        $workshop->answerOptions()->whereNotIn('id', $kept)->get()->each(function ($option): void {
            if ($option->responses()->exists()) {
                throw ValidationException::withMessages([
                    'answer_options' => 'De antwoordoptie "'.$option->text.'" kan niet worden verwijderd omdat er al antwoorden aan gekoppeld zijn.',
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
