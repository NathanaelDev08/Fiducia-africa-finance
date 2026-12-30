<?php

namespace App\Http\Controllers;

use App\Services\AiAssistantService;
use App\Services\FreeOcrService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AiChatController extends Controller
{
    public function __construct(
        private readonly AiAssistantService $ai,
        private readonly FreeOcrService $ocr,
    ) {}

    public function index(Request $request)
    {
        $company = $this->currentCompany($request);
        $user = $request->user();

        $messages = DB::table('ai_chat_messages')
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->limit(100)
            ->get(['id', 'role', 'content', 'provider', 'created_at']);

        return Inertia::render('System/AiAssistant', [
            'messages' => $messages,
            'aiStatus' => $this->ai->status(),
            'ocrEngines' => $this->ocr->availableEngines(),
            'companySnapshot' => $this->ai->buildCompanyContext($company),
        ]);
    }

    public function history(Request $request)
    {
        $company = $this->currentCompany($request);
        $user = $request->user();

        $messages = DB::table('ai_chat_messages')
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->limit(60)
            ->get(['id', 'role', 'content', 'provider', 'created_at']);

        return response()->json([
            'messages' => $messages,
            'status' => $this->ai->status(),
        ]);
    }

    public function send(Request $request)
    {
        $company = $this->currentCompany($request);
        $user = $request->user();

        $data = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $history = DB::table('ai_chat_messages')
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(12)
            ->get(['role', 'content'])
            ->reverse()
            ->map(fn ($m) => ['role' => (string) $m->role, 'content' => (string) $m->content])
            ->values()
            ->all();

        $userMsgId = DB::table('ai_chat_messages')->insertGetId([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role' => 'user',
            'content' => trim($data['message']),
            'provider' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = $this->ai->reply($company, trim($data['message']), $history);

        $assistantMsgId = DB::table('ai_chat_messages')->insertGetId([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role' => 'assistant',
            'content' => $result['reply'],
            'provider' => $result['provider'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'user_message' => [
                    'id' => $userMsgId,
                    'role' => 'user',
                    'content' => trim($data['message']),
                ],
                'assistant_message' => [
                    'id' => $assistantMsgId,
                    'role' => 'assistant',
                    'content' => $result['reply'],
                    'provider' => $result['provider'],
                    'model' => $result['model'],
                ],
                'status' => $this->ai->status(),
            ]);
        }

        return back()->with('success', 'Réponse de l’assistant IA générée.');
    }

    public function clear(Request $request)
    {
        $company = $this->currentCompany($request);
        $user = $request->user();

        DB::table('ai_chat_messages')
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', 'Historique de discussion effacé.');
    }
}
