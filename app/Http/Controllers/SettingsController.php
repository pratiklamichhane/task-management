<?php

namespace App\Http\Controllers;

use App\Enums\StatusCategory;
use App\Models\IssueCategory;
use App\Models\IssueStatus;
use App\Models\Label;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function index(Request $request)
    {
        $workspace = $request->user()->workspace();
        $this->authorize('view', $workspace);

        return inertia('Settings/Index', [
            'workspace' => ['id' => $workspace->id, 'name' => $workspace->name],
            'can_edit' => $request->user()->can('update', $workspace),
            'statuses' => $workspace->statuses()->get(['id', 'name', 'color', 'category', 'position']),
            'categories' => $workspace->categories()->get(['id', 'name', 'color']),
            'labels' => $workspace->labels()->orderBy('name')->get(['id', 'name', 'color']),
            'status_categories' => array_column(StatusCategory::cases(), 'value'),
        ]);
    }

    public function update(Request $request)
    {
        $workspace = $request->user()->workspace();
        $this->authorize('update', $workspace);
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $workspace->update($data);

        return back();
    }

    public function storeStatus(Request $request)
    {
        $workspace = $request->user()->workspace();
        $this->authorize('update', $workspace);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('issue_statuses', 'name')->where('workspace_id', $workspace->id)],
            'category' => ['required', Rule::in(array_column(StatusCategory::cases(), 'value'))],
            'color' => ['nullable', 'string', 'max:16'],
        ]);
        $workspace->statuses()->create([
            'name' => $data['name'],
            'category' => $data['category'],
            'color' => $data['color'] ?? '#6e7781',
            'position' => ((int) $workspace->statuses()->max('position')) + 10,
        ]);

        return back();
    }

    public function reorderStatuses(Request $request)
    {
        $workspace = $request->user()->workspace();
        $this->authorize('update', $workspace);
        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
        ]);
        foreach ($data['ids'] as $index => $id) {
            IssueStatus::query()
                ->where('workspace_id', $workspace->id)
                ->where('id', $id)
                ->update(['position' => $index + 1]);
        }

        return back();
    }

    public function storeCategory(Request $request)
    {
        $workspace = $request->user()->workspace();
        $this->authorize('update', $workspace);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'color' => ['nullable', 'string', 'max:16'],
        ]);
        $workspace->categories()->create([
            'name' => $data['name'],
            'color' => $data['color'] ?? '#6e7781',
            'position' => ((int) $workspace->categories()->max('position')) + 1,
        ]);

        return back();
    }

    public function updateCategory(Request $request, IssueCategory $category)
    {
        $this->authorize('update', $request->user()->workspace());
        abort_unless($category->workspace_id === $request->user()->workspace()->id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'color' => ['nullable', 'string', 'max:16'],
        ]);
        $category->update($data);

        return back();
    }

    public function storeLabel(Request $request)
    {
        $workspace = $request->user()->workspace();
        abort_unless($request->user()->isManager(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'color' => ['nullable', 'string', 'max:16'],
        ]);
        $workspace->labels()->create([
            'name' => $data['name'],
            'color' => $data['color'] ?? '#6e7781',
        ]);

        return back();
    }

    public function destroyLabel(Request $request, Label $label)
    {
        abort_unless($request->user()->isAdmin() && $label->workspace_id === $request->user()->workspace()->id, 403);
        $label->delete();

        return back();
    }
}
