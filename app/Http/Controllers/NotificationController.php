<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function read(Request $request)
    {
        $data = $request->validate(['id' => ['nullable', 'string']]);
        $query = $request->user()->unreadNotifications();
        if (! empty($data['id'])) {
            $query->where('id', $data['id']);
        }
        $query->update(['read_at' => now()]);

        return back();
    }
}
