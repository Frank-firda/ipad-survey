<?php

namespace App\Http\Controllers;

use App\Models\IpadInstance;
use App\Models\Workshop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        ], [
            'name.required' => 'Vul een workshopnaam in.',
        ]);

        Workshop::archiveByName($data['name']);

        if ($request->expectsJson()) {
            return response()->json([
                'archived' => true,
                'name' => trim($data['name']),
            ]);
        }

        return back()->with('status', 'De workshop is gearchiveerd.');
    }

    public function restore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'from' => ['nullable', 'string', 'max:50'],
        ], [
            'name.required' => 'Vul een workshopnaam in.',
        ]);

        Workshop::restoreByName($data['name']);

        return redirect()
            ->route('workshop-archive.index', array_filter([
                'from' => $data['from'] ?? null,
            ]))
            ->with('status', 'De workshop is teruggezet.');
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
