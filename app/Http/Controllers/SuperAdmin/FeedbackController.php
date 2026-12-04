<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Feedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FeedbackController extends Controller
{
    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', 'all');
        if ($status !== 'all' && ! in_array($status, Feedback::STATUSES, true)) {
            $status = 'all';
        }

        $query = Feedback::with(['user:id,name,email', 'company:id,name'])->latest();

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        return Inertia::render('SuperAdmin/Feedback/Index', [
            'feedback' => $query->paginate(50)->withQueryString(),
            'status' => $status,
            'counts' => [
                'all' => Feedback::count(),
                'new' => Feedback::where('status', Feedback::STATUS_NEW)->count(),
                'read' => Feedback::where('status', Feedback::STATUS_READ)->count(),
                'archived' => Feedback::where('status', Feedback::STATUS_ARCHIVED)->count(),
            ],
        ]);
    }

    public function updateStatus(Request $request, Feedback $feedback): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(Feedback::STATUSES)],
        ]);

        $feedback->update(['status' => $validated['status']]);

        return back()->with('success', 'Statut de l’avis mis à jour.');
    }
}
