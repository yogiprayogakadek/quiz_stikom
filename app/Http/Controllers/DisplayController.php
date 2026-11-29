<?php

namespace App\Http\Controllers;

use App\Models\Quiz;
use App\Models\QuizSession;
use App\Services\QuizEngine;
use App\Support\OrganizationContext;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class DisplayController extends Controller
{
    public function show(string $token): View
    {
        $session = $this->resolveSession($token);

        return view('display.show', [
            'session' => $session,
            'stateUrl' => route('display.state', $token),
            'channel' => 'display.'.$token,
        ]);
    }

    public function state(string $token, QuizEngine $engine): JsonResponse
    {
        $session = $this->resolveSession($token);

        return response()->json($engine->displayState($session));
    }

    private function resolveSession(string $token): QuizSession
    {
        $session = QuizSession::withoutGlobalScopes()
            ->with('organization')
            ->where('display_token', $token)
            ->firstOrFail();

        abort_if($session->organization && ! $session->organization->is_active, 404);

        if ($session->organization) {
            $context = app(OrganizationContext::class);
            $context->force($session->organization);
            $context->applyLocale($session->organization);
        }

        $session->setRelation(
            'quiz',
            Quiz::withoutGlobalScopes()->find($session->quiz_id),
        );

        return $session;
    }
}
