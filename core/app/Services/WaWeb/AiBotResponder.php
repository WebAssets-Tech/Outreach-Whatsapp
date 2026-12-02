<?php

namespace App\Services\WaWeb;

use App\Models\AiBot;
use App\Models\User;
use App\Models\WaWeb\WaWebChat;
use App\Models\WaWeb\WaWebMessage;

/**
 * Resolves WhatsApp Web AI persona bots per device/trigger and executes multi-turn replies.
 */
class AiBotResponder
{
    public function resolveBotForDevice(
        User $user,
        int $waDeviceId,
        string $incomingText = '',
        ?int $assignedBotId = null
    ): ?AiBot {
        if (!$user->wa_web_available) {
            return null;
        }

        if ($assignedBotId) {
            $assigned = AiBot::where('user_id', $user->id)->active()->find($assignedBotId);
            if ($assigned && $assigned->trigger_mode !== 'manual') {
                if (!$assigned->wa_device_id || (int) $assigned->wa_device_id === $waDeviceId) {
                    return $assigned;
                }
            }
        }

        $bots = AiBot::where('user_id', $user->id)
            ->active()
            ->where('trigger_mode', '!=', 'manual')
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        if ($bots->isEmpty()) {
            return null;
        }

        // 1. Device-specific bot first
        foreach ($bots->where('wa_device_id', $waDeviceId) as $bot) {
            if ($this->matchesTrigger($bot, $incomingText)) {
                return $bot;
            }
        }

        // 2. Global (unpinned) default/fallback bots
        $globalBots = $bots->filter(fn (AiBot $bot) => !$bot->wa_device_id);
        foreach ($globalBots->sortByDesc('is_default') as $bot) {
            if ($this->matchesTrigger($bot, $incomingText)) {
                return $bot;
            }
        }

        return null;
    }

    /**
     * Generate a reply using the bot's user-configured AI provider, temperature, memory, and handoff rules.
     *
     * @param  array<int, array{role: string, content: string}> $history
     * @return array{success: bool, response: ?string, handoff: bool, error?: ?string}
     */
    public function replyWithBot(AiBot $bot, string $userMessage, array $history = []): array
    {
        $normalized = mb_strtolower(trim($userMessage));

        foreach ($bot->getHandoffKeywordList() as $kw) {
            if ($kw !== '' && str_contains($normalized, $kw)) {
                return [
                    'success'  => true,
                    'response' => $bot->fallback_response ?: null,
                    'handoff'  => true,
                ];
            }
        }

        $runtime     = $bot->resolveRuntimeConfig();
        $memoryLimit = max(0, min(20, (int) $bot->context_memory_limit));
        $trimmed     = $memoryLimit > 0 ? array_slice($history, -$memoryLimit) : [];

        $result = (new WaWebAiProviderClient())->generateChatReply(
            $runtime,
            $bot->buildSystemInstruction(),
            $trimmed,
            $userMessage,
            [
                'temperature' => (float) $bot->temperature,
                'max_tokens'  => (int) $bot->max_tokens,
            ]
        );

        if (!empty($result['success']) && trim((string) ($result['response'] ?? '')) !== '') {
            $bot->increment('total_replies');

            return [
                'success'  => true,
                'response' => trim((string) $result['response']),
                'handoff'  => false,
            ];
        }

        return [
            'success'  => false,
            'response' => $bot->fallback_response ?: null,
            'handoff'  => false,
            'error'    => $result['response'] ?? 'Unable to generate AI response.',
        ];
    }

    /**
     * Load recent WhatsApp Web chat messages chronologically as chat turns.
     *
     * @return array<int, array{role: string, content: string}>
     */
    public function loadWaWebHistory(WaWebChat $chat, int $limit, ?int $excludeMessageId = null): array
    {
        if ($limit <= 0) {
            return [];
        }

        $rows = WaWebMessage::where('wa_web_chat_id', $chat->id)
            ->when($excludeMessageId, fn ($q) => $q->where('id', '!=', $excludeMessageId))
            ->whereNotNull('body')
            ->where('body', '!=', '')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();

        return $rows->map(fn (WaWebMessage $m) => [
            'role'    => $m->direction === 'out' ? 'assistant' : 'user',
            'content' => (string) $m->body,
        ])->values()->all();
    }

    private function matchesTrigger(AiBot $bot, string $incomingText): bool
    {
        if ($bot->trigger_mode === 'all') {
            return true;
        }

        if ($bot->trigger_mode === 'keyword') {
            $normalized = mb_strtolower(trim($incomingText));
            if ($normalized === '') {
                return false;
            }
            foreach ($bot->getTriggerKeywordList() as $kw) {
                if ($kw !== '' && str_contains($normalized, $kw)) {
                    return true;
                }
            }
        }

        return false;
    }
}
