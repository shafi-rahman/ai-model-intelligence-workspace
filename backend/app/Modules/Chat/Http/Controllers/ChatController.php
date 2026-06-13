<?php

declare(strict_types=1);

namespace App\Modules\Chat\Http\Controllers;

use App\Modules\Chat\Http\Requests\StoreChatRequest;
use App\Modules\Chat\Http\Resources\ChatResource;
use App\Modules\Chat\Models\Chat;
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
            'model_id' => $request->validated('model_id'),
            'project_id' => $request->validated('project_id'),
            'title' => $request->validated('title'),
        ]);

        return ChatResource::make($chat);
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
