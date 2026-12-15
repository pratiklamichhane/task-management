<?php

namespace App\Http\Controllers;

use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\Issue;
use Illuminate\Http\Request;

class ChecklistController extends Controller
{
    public function store(Request $request, Issue $issue)
    {
        $this->authorize('update', $issue);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'items' => ['nullable', 'array'],
            'items.*' => ['string', 'max:240'],
        ]);

        $list = $issue->checklists()->create([
            'title' => $data['title'],
            'position' => ($issue->checklists()->max('position') ?? 0) + 1,
        ]);

        foreach ($data['items'] ?? [] as $index => $content) {
            if (trim($content) === '') {
                continue;
            }
            $list->items()->create([
                'content' => $content,
                'position' => $index + 1,
            ]);
        }

        return back();
    }

    public function toggle(Request $request, ChecklistItem $item)
    {
        $item->loadMissing('checklist.issue');
        $this->authorize('update', $item->checklist->issue);
        $data = $request->validate(['completed' => ['required', 'boolean']]);
        $item->update(['completed' => $data['completed']]);

        return back();
    }

    public function destroy(Request $request, Checklist $checklist)
    {
        $checklist->loadMissing('issue');
        $this->authorize('update', $checklist->issue);
        $checklist->delete();

        return back();
    }
}
