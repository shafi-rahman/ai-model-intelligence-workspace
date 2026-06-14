<?php

declare(strict_types=1);

namespace App\Modules\Chat\Http\Controllers;

use App\Modules\Chat\Actions\SendChatMessageAction;
use App\Modules\Chat\Http\Requests\SendMessageRequest;
use App\Modules\Chat\Http\Resources\MessageResource;
use App\Modules\Chat\Jobs\StreamChatResponseJob;
use App\Modules\Chat\Models\Chat;
use App\Modules\Provider\Exceptions\ProviderException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatMessageController
{
    /** Non-streaming send: returns the assistant message synchronously. */
    public function store(SendMessageRequest $request, string $chat, SendChatMessageAction $action): JsonResponse
    {
        $model = $this->resolveOwnedChat($request, $chat);

        try {
            $assistant = $action->execute($request->user(), $model, $request->parts(), $request->attachments());
        } catch (ProviderException $e) {
            return response()->json([
                'message' => $e->error->message,
                'code' => $e->error->code->value,
            ], 502);
        }

        return MessageResource::make($assistant)->response()->setStatusCode(201);
    }

    /** Streaming send: queues generation; the client listens on the chat channel. */
    public function stream(SendMessageRequest $request, string $chat): JsonResponse
    {
        $model = $this->resolveOwnedChat($request, $chat);

        StreamChatResponseJob::dispatch(
            $model->organization_id,
            $request->user()->id,
            $model->id,
            $request->parts(),
            $request->attachments(),
        )->onQueue('high');

        return response()->json([
            'channel' => "chat.{$model->id}",
            'message' => 'Streaming started.',
        ], 202);
    }

    private function resolveOwnedChat(Request $request, string $id): Chat
    {
        return Chat::where('created_by', $request->user()->id)->findOrFail($id);
    }
}
