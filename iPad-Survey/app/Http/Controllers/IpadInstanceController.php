<?php

namespace App\Http\Controllers;

use App\Models\IpadInstance;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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

    public function index(): View
    {
        $instances = IpadInstance::query()
            ->withCount(['responses', 'workshopOptions'])
            ->latest('created_at')
            ->get();

        return view('ipad-instances.index', compact('instances'));
    }

    public function create(): View
    {
        $ipadInstance = null;
        $selectedWorkshops = old('workshops', []);
        $workshops = self::WORKSHOPS;
        $createdInstance = session('created_instance_id')
            ? IpadInstance::with('workshopOptions')->find(session('created_instance_id'))
            : null;

        return view('ipad-instances.form', compact(
            'ipadInstance',
            'selectedWorkshops',
            'workshops',
            'createdInstance',
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:1000'],
            'workshops' => ['required', 'array', 'min:1', 'max:5'],
            'workshops.*' => ['required', 'string', 'distinct', Rule::in(self::WORKSHOPS)],
        ], [
            'name.required' => 'Vul een naam in voor de iPad-instantie.',
            'workshops.required' => 'Selecteer minimaal één workshop.',
            'workshops.min' => 'Selecteer minimaal één workshop.',
            'workshops.*.distinct' => 'Een workshop kan maar één keer worden geselecteerd.',
            'workshops.*.in' => 'Selecteer een geldige workshop.',
        ]);

        try {
            $instance = DB::transaction(function () use ($data): IpadInstance {
                $instance = IpadInstance::create([
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'header_text' => 'Aan welke workshop heb je mee gedaan?',
                    'question_text' => 'Aan welke workshop heb je mee gedaan?',
                    'pairing_code' => $this->newPairingCode(),
                ]);

                $instance->workshopOptions()->createMany(
                    collect($data['workshops'])->map(fn (string $workshop) => ['text' => $workshop])->all(),
                );

                foreach ([
                    'Zeer ontevreden',
                    'Ontevreden',
                    'Tevreden',
                    'Zeer tevreden',
                ] as $index => $answer) {
                    $instance->answerOptions()->create([
                        'value' => $index + 1,
                        'text' => $answer,
                        'sort_order' => $index + 1,
                    ]);
                }

                return $instance;
            });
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
            'workshopOptions',
            'responses' => fn ($query) => $query->with('answerOption', 'workshopOption')->latest('created_at')->limit(10),
        ]);
        $ipadInstance->loadCount('responses');

        return view('ipad-instances.show', compact('ipadInstance'));
    }

    public function edit(IpadInstance $ipadInstance): View
    {
        $ipadInstance->load('workshopOptions');
        $workshops = self::WORKSHOPS;
        $selectedWorkshops = old('workshops', $ipadInstance->workshopOptions->pluck('text')->all());
        $createdInstance = null;

        return view('ipad-instances.form', compact(
            'ipadInstance',
            'selectedWorkshops',
            'workshops',
            'createdInstance',
        ));
    }

    public function update(Request $request, IpadInstance $ipadInstance): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:1000'],
            'workshops' => ['required', 'array', 'min:1', 'max:5'],
            'workshops.*' => ['required', 'string', 'distinct', Rule::in(self::WORKSHOPS)],
        ], [
            'name.required' => 'Vul een naam in voor de iPad-instantie.',
            'workshops.required' => 'Selecteer minimaal één workshop.',
            'workshops.min' => 'Selecteer minimaal één workshop.',
            'workshops.*.distinct' => 'Een workshop kan maar één keer worden geselecteerd.',
            'workshops.*.in' => 'Selecteer een geldige workshop.',
        ]);

        DB::transaction(function () use ($data, $ipadInstance): void {
            $ipadInstance->update([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
            ]);
            $ipadInstance->workshopOptions()->delete();
            $ipadInstance->workshopOptions()->createMany(
                collect($data['workshops'])->map(fn (string $workshop) => ['text' => $workshop])->all(),
            );
        });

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

    private function newPairingCode(): string
    {
        do {
            $code = 'FIR-'.Str::upper(Str::random(4)).'-'.Str::upper(Str::random(4));
        } while (IpadInstance::where('pairing_code', $code)->exists());

        return $code;
    }
}
