<?php

namespace App\Http\Controllers;

use App\Services\CatalogQuery;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicController extends Controller
{
    public function __construct(private CatalogQuery $catalog) {}

    public function overview(): View
    {
        return view('public.overview', $this->catalog->overview());
    }

    public function directory(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'topic' => ['nullable', 'string', 'max:50'],
            'category' => ['nullable', 'string', 'max:50'],
            'language' => ['nullable', 'string', 'max:50'],
            'license' => ['nullable', 'string', 'max:50'],
            'activity' => ['nullable', 'in:recent,unknown'],
            'discovered_after' => ['nullable', 'date'],
            'sort' => ['nullable', 'in:first_seen,pushed,stars,growth'],
        ]);

        return view('public.directory', [
            'projects' => $this->catalog->directory($filters),
            'filters' => $filters,
        ]);
    }

    public function project(int $id): View
    {
        $project = $this->catalog->project($id);
        $observations = $project->observations;
        $range = request('range', '30');
        if (in_array($range, ['7', '30', '90', '365'], true)) {
            $from = radar_now()->subDays((int) $range)->toDateString();
            $observations = $observations->filter(fn ($row) => $row->observed_on->toDateString() >= $from)->values();
        }

        return view('public.project', [
            'project' => $project,
            'observations' => $observations,
            'range' => $range,
            'change' => $this->catalog->sevenDayChange($project),
        ]);
    }
}
