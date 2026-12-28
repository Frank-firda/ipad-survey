<?php

namespace App\Http\Controllers;

use App\Models\IpadInstance;
use App\Models\Workshop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class WorkshopArchiveController extends Controller
{
    public function index(Request $request): View
    {
        $archivedWorkshops = Workshop::archived();
        $returnTo = $this->returnUrl($request);

        return view('workshops.archive', compact('archivedWorkshops', 'returnTo'));
    }

    public function archive(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'workshop_id' => ['nullable', 'integer'],
        ], [
            'name.required' => 'Vul een workshopnaam in.',
        ]);

        $workshop = isset($data['workshop_id'])
            ? Workshop::query()->find($data['workshop_id'])
            : Workshop::findByName($data['name']);

        if (! $workshop) {
            return $this->archiveFailed(
                $request,
                'Deze workshop bestaat niet.',
            );
        }

        $blockedInstance = $this->instanceLeftWithoutWorkshop($workshop);

        if ($blockedInstance) {
            return $this->archiveFailed(
                $request,
                'De workshop kan niet worden gearchiveerd omdat iPad-instantie "'.$blockedInstance->name.'" dan geen actieve workshop meer heeft.',
            );
        }

        DB::transaction(function () use ($workshop): void {
            $workshop->archive();
        });

        if ($request->expectsJson()) {
            return response()->json([
                'archived' => true,
                'name' => $workshop->text,
                'workshop_id' => $workshop->id,
            ]);
        }

        return back()->with('status', 'De workshop is gearchiveerd.');
    }

    public function restore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'workshop_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'string', 'max:50'],
        ], [
            'name.required' => 'Vul een workshopnaam in.',
        ]);

        $workshop = isset($data['workshop_id'])
            ? Workshop::query()->find($data['workshop_id'])
            : Workshop::findByName($data['name']);

        if (! $workshop) {
            return back()
                ->withInput()
                ->withErrors(['name' => 'Deze workshop bestaat niet.'])
                ->with('error', 'Deze workshop bestaat niet.');
        }

        $workshop->restore();

        return redirect()
            ->route('workshop-archive.index', array_filter([
                'from' => $data['from'] ?? null,
            ]))
            ->with('status', 'De workshop is teruggezet.');
    }

    private function archiveFailed(Request $request, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'archived' => false,
                'message' => $message,
            ], 422);
        }

        return back()
            ->withInput()
            ->withErrors(['name' => $message])
            ->with('error', $message);
    }

    private function instanceLeftWithoutWorkshop(Workshop $workshop): ?IpadInstance
    {
        $linked = IpadInstance::query()
            ->whereHas('workshopOptions', fn ($query) => $query->where('workshop_id', $workshop->id))
            ->with(['workshopOptions.workshop'])
            ->get();

        foreach ($linked as $instance) {
            $remaining = $instance->workshopOptions
                ->filter(fn ($option) => (int) $option->workshop_id !== (int) $workshop->id && ! $option->isArchived());

            if ($remaining->isEmpty()) {
                return $instance;
            }
        }

        return null;
    }

    private function returnUrl(Request $request): string
    {
        $from = $request->query('from', $request->input('from'));

        if ($from === 'create') {
            return route('ipad-instances.create');
        }

        if (is_numeric($from)) {
            $instance = IpadInstance::query()->find((int) $from);

            if ($instance) {
                return route('ipad-instances.edit', $instance);
            }
        }

        return route('ipad-instances.index');
    }
}
