<?php

namespace App\Http\Controllers;

use App\Models\Feedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FeedbackController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Feedback/Index', [
            'categories' => Feedback::CATEGORIES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', Rule::in(Feedback::CATEGORIES)],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
            'page_url' => ['nullable', 'string', 'max:2048'],
        ]);

        $user = $request->user();
        $company = $user->currentCompany() ?? $user->companies()->first();

        Feedback::create([
            ...$validated,
            'user_id' => $user->id,
            'company_id' => $company?->id,
            'status' => Feedback::STATUS_NEW,
        ]);

        return back()->with('success', 'Merci, votre avis a bien été enregistré.');
    }
}
