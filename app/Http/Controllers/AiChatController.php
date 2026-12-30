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

        $messages = $this->loadMessages($company->id, $user->id, 100);

        return Inertia::render('System/AiAssistant', [
            'messages' => $messages,
            'aiStatus' => $this->ai->status(),
            'ocrEngines' => $this->ocr->availableEngines(),
            'companySnapshot' => $this->ai->buildCompanyContext($company, $user),
        ]);
    }

    public function history(Request $request)
    {
        $company = $this->currentCompany($request);
        $user = $request->user();

        return response()->json([
            'messages' => $this->loadMessages($company->id, $user->id, 60),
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

        $trimmed = trim($data['message']);
        $userMsgId = DB::table('ai_chat_messages')->insertGetId([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role' => 'user',
            'content' => $trimmed,
            'provider' => null,
            'metadata' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = $this->ai->reply($company, $trimmed, $history, $user);

        $assistantMsgId = DB::table('ai_chat_messages')->insertGetId([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role' => 'assistant',
            'content' => $result['reply'],
            'provider' => $result['provider'],
            'metadata' => json_encode(['actions' => $result['actions']], JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'user_message' => [
                    'id' => $userMsgId,
                    'role' => 'user',
                    'content' => $trimmed,
                    'actions' => [],
                ],
                'assistant_message' => [
                    'id' => $assistantMsgId,
                    'role' => 'assistant',
                    'content' => $result['reply'],
                    'provider' => $result['provider'],
                    'model' => $result['model'],
                    'actions' => $result['actions'],
                ],
                'status' => $this->ai->status(),
            ]);
        }

        return back()->with('success', 'Réponse de l’assistant IA générée.');
    }

    public function executeAction(Request $request)
    {
        $company = $this->currentCompany($request);
        $user = $request->user();

        $data = $request->validate([
            'action' => ['required', 'string', 'max:60'],
            'payload' => ['nullable', 'array'],
        ]);

        $result = $this->ai->executeAction(
            $company,
            $user,
            $data['action'],
            $data['payload'] ?? [],
        );

        $assistantMsgId = DB::table('ai_chat_messages')->insertGetId([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role' => 'assistant',
            'content' => $result['message'],
            'provider' => 'action-executor',
            'metadata' => json_encode(['actions' => $result['actions']], JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => $result['ok'],
                'assistant_message' => [
                    'id' => $assistantMsgId,
                    'role' => 'assistant',
                    'content' => $result['message'],
                    'provider' => 'action-executor',
                    'actions' => $result['actions'],
                ],
            ], $result['ok'] ? 200 : 403);
        }

        return back()->with($result['ok'] ? 'success' : 'error', strip_tags($result['message']));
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

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadMessages(int $companyId, int $userId, int $limit): array
    {
        return DB::table('ai_chat_messages')
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'role', 'content', 'provider', 'metadata', 'created_at'])
            ->map(function ($m) {
                $meta = is_string($m->metadata ?? null) ? json_decode($m->metadata, true) : null;

                return [
                    'id' => $m->id,
                    'role' => $m->role,
                    'content' => $m->content,
                    'provider' => $m->provider,
                    'actions' => is_array($meta['actions'] ?? null) ? $meta['actions'] : [],
                    'created_at' => $m->created_at,
                ];
            })
            ->all();
    }
}
