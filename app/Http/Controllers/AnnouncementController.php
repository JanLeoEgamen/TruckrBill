<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Role;
use App\Support\Notifier;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

// Messages to everyone or to some roles, now or later (a holiday cut-off, a depot closure). The queue worker
// delivers them; one not sent yet can be cancelled.
class AnnouncementController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:send announcements')];
    }

    public function index()
    {
        return view('announcements.index', [
            'announcements' => Announcement::page(),
            'roles' => Role::query()->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'message' => ['required', 'string', 'max:500'],
            'audience' => ['required', Rule::in(Announcement::AUDIENCES)],
            'roles' => ['required_if:audience,' . Announcement::ROLES, 'array'],
            'roles.*' => ['integer'],
            'send_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:now'],
        ], ['roles.required_if' => 'Pick at least one role.'], ['send_at' => 'send time']);

        $sendAt = ($data['send_at'] ?? null) ? Carbon::parse($data['send_at']) : now();

        $id = Announcement::create($data['title'], $data['message'], $data['audience'], $data['roles'] ?? [], $sendAt, $request->user()->id);
        Notifier::announcement($id, $sendAt);

        return back()->with('success', ($data['send_at'] ?? null) ? 'Announcement scheduled.' : 'Announcement sent.');
    }

    public function destroy($id)
    {
        if (! Announcement::cancel((int) $id)) {
            return back()->withErrors(['announcement' => 'It was already sent, so it cannot be cancelled.']);
        }

        return back()->with('success', 'Announcement cancelled.');
    }
}
