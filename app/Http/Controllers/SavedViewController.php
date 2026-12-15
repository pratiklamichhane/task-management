<?php

namespace App\Http\Controllers;

use App\Models\SavedView;
use Illuminate\Http\Request;

class SavedViewController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'layout' => ['required', 'in:list,board'],
            'filters' => ['nullable', 'array'],
        ]);

        if (SavedView::query()->where('user_id', $request->user()->id)->count() >= 20) {
            return back()->withErrors(['name' => 'You can save up to 20 views.']);
        }

        $request->user()->savedViews()->create([
            'workspace_id' => $request->user()->workspace()->id,
            'name' => $data['name'],
            'layout' => $data['layout'],
            'filters' => $data['filters'] ?? [],
        ]);

        return back();
    }

    public function destroy(Request $request, SavedView $savedView)
    {
        abort_unless($savedView->user_id === $request->user()->id, 403);
        $savedView->delete();

        return back();
    }
}
