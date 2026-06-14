<?php

declare(strict_types=1);

namespace App\Modules\Chat\Http\Controllers;

use App\Models\User;
use App\Modules\Chat\Http\Requests\StoreChatRequest;
use App\Modules\Chat\Http\Resources\ChatResource;
use App\Modules\Chat\Models\Chat;
use App\Modules\Organization\Models\Organization;
use App\Modules\Provider\Enums\ProviderKeyStatus;
use App\Modules\Provider\Models\AiModel;
use App\Modules\Provider\Models\Provider;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class ChatController
{
    /** The acting user's chats in the active org (org via global scope). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $chats = Chat::where('created_by', $request->user()->id)->latest()->get();

        return ChatResource::collection($chats);
    }

    public function store(StoreChatRequest $request): JsonResource
    {
        $chat = Chat::create([
            'created_by' => $request->user()->id,
            // Default new chats to a fast Groq model when none is specified.
            'model_id' => $request->validated('model_id') ?? $this->defaultModelId($request->user()),
            'project_id' => $request->validated('project_id'),
            'title' => $request->validated('title'),
        ]);

        return ChatResource::make($chat);
    }

    /**
     * Pick a sensible default model for a new chat: a Groq model (fast, low latency)
     * the user has an active key for, preferring the org's selected set. Returns null
     * if Groq isn't usable, so the user picks a model themselves.
     */
    private function defaultModelId(User $user): ?string
    {
        $groqId = Provider::where('key', 'groq')->value('id');
        if (! $groqId) {
            return null;
        }

        // Only default to Groq if the user actually has an active key for it.
        $hasKey = $user->providerKeys()
            ->where('provider_id', $groqId)
            ->where('status', ProviderKeyStatus::Active)
            ->exists();
        if (! $hasKey) {
            return null;
        }

        $selected = Organization::find($user->current_organization_id)?->settings['selected_model_ids'] ?? [];

        // Prefer a selected Groq model; fall back to any Groq model.
        $query = AiModel::where('provider_id', $groqId);

        return (! empty($selected) ? (clone $query)->whereIn('id', $selected)->orderBy('name')->value('id') : null)
            ?? $query->orderBy('name')->value('id');
    }

    public function show(Request $request, string $chat): JsonResource
    {
        $model = $this->resolveOwnedChat($request, $chat);

        return ChatResource::make($model->load('messages'));
    }

    /** Switch the chat's model (mid-conversation). */
    public function update(Request $request, string $chat): JsonResource
    {
        $request->validate(['model_id' => ['required', 'uuid', 'exists:models,id']]);
        $model = $this->resolveOwnedChat($request, $chat);
        $model->update(['model_id' => $request->string('model_id')]);

        return ChatResource::make($model->fresh());
    }

    private function resolveOwnedChat(Request $request, string $id): Chat
    {
        return Chat::where('created_by', $request->user()->id)->findOrFail($id);
    }
}
