<?php

namespace App\Http\Controllers\SubLeader;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AssistantContactInput;
use App\Services\AssistantContactQueries;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ContactController extends Controller
{
    public function index(Request $request, AssistantContactQueries $contacts): View
    {
        $assistant = $request->user();
        $query = $contacts->active($assistant);
        $contactsCount = (clone $query)->count();
        $target = User::TARGET_SUB_LEADER;

        return view('subleader.contacts.index', [
            'contacts' => $query->latest()->paginate(20),
            'contactsCount' => $contactsCount,
            'target' => $target,
            'progress' => $target > 0 ? min(100, (int) round(($contactsCount / $target) * 100)) : 0,
            'isTopmatch' => $assistant->isTopmatch(),
        ]);
    }

    public function store(Request $request, AssistantContactInput $input): RedirectResponse
    {
        $message = $input->store($request->user(), $request->only(['entries', 'company_name', 'phone', 'city']));

        return back()->with('success', $message);
    }

    public function import(Request $request, AssistantContactInput $input): RedirectResponse
    {
        $message = $input->import($request->user(), $request->file('file'));

        return back()->with('success', $message);
    }
}
