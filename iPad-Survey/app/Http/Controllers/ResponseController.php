<?php

namespace App\Http\Controllers;

use App\Models\IpadInstance;
use App\Models\Response;
use App\Support\KioskPairing;
use App\Support\PairingCode;
use App\Support\ResponseDistribution;
use App\Support\SafeQueryExceptionLog;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ResponseController extends Controller
{
    public function index(Request $request, ResponseDistribution $distribution): View
    {
        $filters = $this->validatedFilters($request);

        $responses = $this->filteredResponses($filters)->paginate(20)->withQueryString();
        $instances = IpadInstance::query()->orderBy('name')->get(['id', 'name']);
        $distributions = null;

        if (! empty($filters['instance'])) {
            $distributions = $distribution->forInstance(
                (int) $filters['instance'],
                $filters['from'] ?? null,
                $filters['to'] ?? null,
            );
        }

        return view('responses.index', compact('responses', 'instances', 'filters', 'distributions'));
    }

    public function export(Request $request): BinaryFileResponse
    {
        $filters = $this->validatedFilters($request);
        $responses = $this->filteredResponses($filters)->get();

        return response()->download(
            $this->writeXlsx($responses),
            'ipad-survey-antwoorden.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        )->deleteFileAfterSend(true);
    }

    public function publicForm(): View
    {
        return view('public.answers-code');
    }

    public function publicLookup(Request $request): RedirectResponse
    {
        $instance = $this->instanceFromCode($request);

        if (! $instance) {
            return back()
                ->withInput()
                ->withErrors(['pairing_code' => 'Deze koppelcode is niet geldig. Controleer de code en probeer het opnieuw.']);
        }

        $request->session()->put('public_answers_instance_id', $instance->id);
        $request->session()->regenerate();

        return redirect()->route('public.answers.show');
    }

    public function publicShow(Request $request, ResponseDistribution $distribution): View|RedirectResponse
    {
        $instanceId = $request->session()->get('public_answers_instance_id');
        $instance = $instanceId
            ? IpadInstance::with('workshopOptions')->find($instanceId)
            : null;

        if (! $instance || ! $instance->is_active) {
            $request->session()->forget('public_answers_instance_id');

            return redirect()->route('public.answers');
        }

        $responses = Response::query()
            ->with(['workshopOption', 'answerOption'])
            ->where('ipad_instance_id', $instance->id)
            ->latest('created_at')
            ->paginate(20);

        $distributions = $distribution->forInstance($instance->id);

        return view('public.answers', compact('instance', 'responses', 'distributions'));
    }

    public function publicClear(Request $request): RedirectResponse
    {
        $request->session()->forget('public_answers_instance_id');

        return redirect()->route('public.answers');
    }

    public function pair(Request $request): RedirectResponse
    {
        $instance = $this->instanceFromCode($request);

        if (! $instance) {
            return back()
                ->withInput()
                ->withErrors(['pairing_code' => 'Deze koppelcode is niet geldig. Controleer de code en probeer het opnieuw.']);
        }

        $request->session()->put('kiosk_instance_id', $instance->id);
        $request->session()->regenerate();
        KioskPairing::remember($instance->id);

        return redirect()->route('kiosk.survey');
    }

    public function survey(Request $request): View|RedirectResponse
    {
        $instanceId = $request->session()->get('kiosk_instance_id');
        $instance = $instanceId
            ? IpadInstance::with(['workshopOptions.workshop', 'answerOptions'])->find($instanceId)
            : null;

        if (! $instance || ! $instance->is_active) {
            $request->session()->forget('kiosk_instance_id');

            return redirect()->route('home');
        }

        $instance->setRelation(
            'workshopOptions',
            $instance->workshopOptions
                ->filter(fn ($workshop) => ! $workshop->isArchived())
                ->values(),
        );

        return view('kiosk.survey', [
            'instance' => $instance,
            'kioskState' => $this->kioskState($instance),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $instanceId = $request->session()->get('kiosk_instance_id');
        $instance = $instanceId ? IpadInstance::find($instanceId) : null;

        if (! $instance || ! $instance->is_active) {
            $request->session()->forget('kiosk_instance_id');

            if ($request->expectsJson()) {
                return response()->json([
                    'saved' => false,
                    'message' => 'Deze iPad is niet gekoppeld of niet actief.',
                ], 409);
            }

            return redirect()->route('home');
        }

        $activeWorkshops = $instance->workshopOptions()
            ->with('workshop')
            ->get()
            ->filter(fn ($workshop) => ! $workshop->isArchived());
        $workshopRule = $activeWorkshops->isNotEmpty() ? 'required' : 'nullable';
        $data = $request->validate([
            'answer_option_id' => ['required', 'integer', 'exists:answer_options,id'],
            'workshop_option_id' => [$workshopRule, 'integer', 'exists:workshop_options,id'],
            'client_uuid' => ['sometimes', 'nullable', 'uuid'],
            'answered_at' => ['sometimes', 'nullable'],
        ], [
            'answer_option_id.required' => 'Selecteer een antwoord.',
            'answer_option_id.exists' => 'Dit antwoord is niet geldig. Probeer het opnieuw.',
            'workshop_option_id.required' => 'Selecteer een workshop.',
            'workshop_option_id.exists' => 'Deze workshop is niet geldig. Probeer het opnieuw.',
            'client_uuid.uuid' => 'De client-uuid is ongeldig.',
        ]);

        $workshopOption = isset($data['workshop_option_id'])
            ? $instance->workshopOptions()->with('workshop')->find($data['workshop_option_id'])
            : null;
        $answerOption = $instance->answerOptions()->find($data['answer_option_id']);

        if ($workshopOption && $workshopOption->isArchived()) {
            $workshopOption = null;
        }

        if (! $answerOption || (isset($data['workshop_option_id']) && ! $workshopOption)) {
            throw ValidationException::withMessages([
                'answer_option_id' => 'De gekozen optie is niet geldig. Probeer het opnieuw.',
            ]);
        }

        $clientUuid = $data['client_uuid'] ?? null;
        $answeredAt = $this->resolveAnsweredAt($data['answered_at'] ?? null);

        try {
            $foreignClientUuid = false;

            DB::transaction(function () use ($instance, $answerOption, $workshopOption, $clientUuid, $answeredAt, &$foreignClientUuid): void {
                $attributes = [
                    'ipad_instance_id' => $instance->id,
                    'answer_option_id' => $answerOption->id,
                    'workshop_option_id' => $workshopOption?->id,
                    'answer_text' => $answerOption->text,
                    'created_at' => $answeredAt,
                ];

                if ($clientUuid) {
                    $existing = Response::query()->where('client_uuid', $clientUuid)->first();

                    if ($existing) {
                        $foreignClientUuid = (int) $existing->ipad_instance_id !== (int) $instance->id;

                        return;
                    }

                    $instance->responses()->create($attributes + ['client_uuid' => $clientUuid]);

                    return;
                }

                $instance->responses()->create($attributes);
            });

            if ($foreignClientUuid) {
                return $this->foreignClientUuidResponse($request);
            }
        } catch (UniqueConstraintViolationException $exception) {
            $existing = $clientUuid
                ? Response::query()->where('client_uuid', $clientUuid)->first()
                : null;

            if ($existing && (int) $existing->ipad_instance_id !== (int) $instance->id) {
                return $this->foreignClientUuidResponse($request);
            }

            if (! $existing) {
                SafeQueryExceptionLog::error(
                    'Failed to save a kiosk response.',
                    $exception,
                    'save_kiosk_response',
                    $instance->id,
                );

                $message = 'Je antwoord kon niet worden opgeslagen. Controleer de verbinding en probeer het opnieuw.';

                if ($request->expectsJson()) {
                    return response()->json([
                        'saved' => false,
                        'message' => $message,
                    ], 500);
                }

                return back()
                    ->withInput()
                    ->with('response_error', $message);
            }
        } catch (QueryException $exception) {
            SafeQueryExceptionLog::error(
                'Failed to save a kiosk response.',
                $exception,
                'save_kiosk_response',
                $instance->id,
            );

            $message = 'Je antwoord kon niet worden opgeslagen. Controleer de verbinding en probeer het opnieuw.';

            if ($request->expectsJson()) {
                return response()->json([
                    'saved' => false,
                    'message' => $message,
                ], 500);
            }

            return back()
                ->withInput()
                ->with('response_error', $message);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'saved' => true,
                'message' => 'Je antwoord is opgeslagen.',
            ], 201);
        }

        return redirect()->route('kiosk.survey')->with('response_saved', true);
    }

    private function foreignClientUuidResponse(Request $request): JsonResponse|RedirectResponse
    {
        $message = 'Dit antwoord-id hoort bij een andere iPad. Probeer het opnieuw.';

        if ($request->expectsJson()) {
            return response()->json([
                'saved' => false,
                'message' => $message,
            ], 422);
        }

        return back()
            ->withInput()
            ->with('response_error', $message);
    }

    private function resolveAnsweredAt(mixed $value): Carbon
    {
        if ($value === null || $value === '') {
            return now();
        }

        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?$/', $value) !== 1) {
            throw ValidationException::withMessages([
                'answered_at' => 'De tijd van het antwoord is ongeldig.',
            ]);
        }

        try {
            $answeredAt = Carbon::parse($value);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'answered_at' => 'De tijd van het antwoord is ongeldig.',
            ]);
        }

        if ($answeredAt->greaterThan(now())) {
            return now();
        }

        $earliest = now()->copy()->subHours(24);

        if ($answeredAt->lessThan($earliest)) {
            return $earliest;
        }

        return $answeredAt->timezone(config('app.timezone'));
    }

    /**
     * @param  Collection<int, Response>  $responses
     */
    private function writeXlsx($responses): string
    {
        $temp = tempnam(sys_get_temp_dir(), 'ipad-xlsx-');

        if ($temp === false) {
            throw new \RuntimeException('Could not create a temporary export file.');
        }

        $path = $temp.'.xlsx';

        if (! rename($temp, $path)) {
            @unlink($temp);

            throw new \RuntimeException('Could not create a temporary export file.');
        }

        $writer = new Writer;
        $opened = false;

        try {
            $writer->openToFile($path);
            $opened = true;
            $writer->addRow(Row::fromValues([
                'Datum en tijd',
                'iPad-instantie',
                'Workshop',
                'Antwoord',
                'Score',
            ], detectFormulas: false));

            foreach ($responses as $response) {
                $writer->addRow(Row::fromValues([
                    $response->created_at->format('Y-m-d H:i:s'),
                    $this->spreadsheetCell($response->ipadInstance->name),
                    $this->spreadsheetCell($response->workshopOption?->text ?? ''),
                    $this->spreadsheetCell($response->answer_text),
                    $response->answerOption->value,
                ], detectFormulas: false));
            }

            $writer->close();
        } catch (\Throwable $exception) {
            if ($opened) {
                try {
                    $writer->close();
                } catch (\Throwable) {
                    // Keep the original export failure.
                }
            }

            @unlink($path);

            throw $exception;
        }

        return $path;
    }

    /**
     * @return array{sent: bool, workshopId: string, ratingText: string, answers: array<string, list<array{id: int, text: string}>>}
     */
    private function kioskState(IpadInstance $instance): array
    {
        $oldAnswerId = (string) old('answer_option_id', '');
        $ratingText = '';
        $answers = [];

        foreach ($instance->answerOptions as $option) {
            $answers[] = [
                'id' => $option->id,
                'text' => $option->text,
            ];

            if ($oldAnswerId !== '' && (string) $option->id === $oldAnswerId) {
                $ratingText = $option->text;
            }
        }

        return [
            'sent' => (bool) session('response_saved'),
            'workshopId' => (string) old('workshop_option_id', ''),
            'ratingText' => $ratingText,
            'answers' => $answers,
        ];
    }

    private function instanceFromCode(Request $request): ?IpadInstance
    {
        $raw = $request->input('pairing_code');

        if (is_string($raw) && mb_strlen($raw) > 64) {
            throw ValidationException::withMessages([
                'pairing_code' => 'De koppelcode is te lang.',
            ]);
        }

        $request->merge([
            'pairing_code' => PairingCode::normalize($raw),
        ]);

        $data = $request->validate([
            'pairing_code' => ['required', 'string', 'max:20'],
        ], [
            'pairing_code.required' => 'Vul de koppelcode in.',
            'pairing_code.string' => 'Vul de koppelcode in.',
            'pairing_code.max' => 'De koppelcode is te lang.',
        ]);

        return IpadInstance::query()
            ->where('is_active', true)
            ->where('pairing_code', $data['pairing_code'])
            ->first();
    }

    private function filteredResponses(array $filters)
    {
        return Response::query()
            ->with(['ipadInstance', 'workshopOption', 'answerOption'])
            ->when($filters['instance'] ?? null, fn ($query, $instance) => $query->where('ipad_instance_id', $instance))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('created_at', '>=', Carbon::parse($from)->startOfMinute()->toDateTimeString()))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('created_at', '<=', Carbon::parse($to)->endOfMinute()->toDateTimeString()))
            ->latest('created_at');
    }

    private function validatedFilters(Request $request): array
    {
        $rules = [
            'instance' => ['nullable', 'integer', 'exists:ipad_instances,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ];

        if ($request->filled('from')) {
            $rules['to'][] = 'after_or_equal:from';
        }

        return $request->validate($rules, [
            'instance.integer' => 'Kies een geldige iPad-instantie.',
            'instance.exists' => 'Kies een geldige iPad-instantie.',
            'from.date' => 'Vul een geldige begindatum en tijd in.',
            'to.date' => 'Vul een geldige einddatum en tijd in.',
            'to.after_or_equal' => 'De einddatum moet na of gelijk aan de begindatum liggen.',
        ]);
    }

    private function spreadsheetCell(string $value): string
    {
        return preg_match('/^[\t\r ]*[=+\-@]/u', $value) === 1 ? "'".$value : $value;
    }
}
