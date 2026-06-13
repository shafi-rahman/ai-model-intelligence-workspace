<?php

declare(strict_types=1);

namespace App\Modules\Provider\Http\Controllers;

use App\Modules\Organization\Models\Organization;
use App\Modules\Provider\Drivers\ProviderDriverFactory;
use App\Modules\Provider\DTOs\ChatRequest;
use App\Modules\Provider\DTOs\Message;
use App\Modules\Provider\Enums\ProviderKeyStatus;
use App\Modules\Provider\Exceptions\ProviderException;
use App\Modules\Provider\Http\Resources\AiModelResource;
use App\Modules\Provider\Models\AiModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ModelController
{
    /**
     * Models for the pickers. By default returns only the org's *selected* models
     * (so the chat/comparison dropdowns stay focused); ?all=1 returns the full
     * catalog for the selection screen. Falls back to all when nothing is selected.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $selected = $this->org($request)->settings['selected_model_ids'] ?? [];

        $models = AiModel::with('provider')
            ->when($request->filled('provider_id'), fn ($q) => $q->where('provider_id', $request->string('provider_id')))
            ->when(! $request->boolean('all') && ! empty($selected), fn ($q) => $q->whereIn('id', $selected))
            ->orderBy('name')
            ->get();

        return AiModelResource::collection($models);
    }

    /** The org's selected model ids. */
    public function selection(Request $request): JsonResponse
    {
        return response()->json(['model_ids' => $this->org($request)->settings['selected_model_ids'] ?? []]);
    }

    /** Replace the org's selected model set (manage_providers). */
    public function updateSelection(Request $request): JsonResponse
    {
        $request->validate([
            'model_ids' => ['present', 'array'],
            'model_ids.*' => ['uuid', 'exists:models,id'],
        ]);

        $org = $this->org($request);
        $settings = $org->settings ?? [];
        $settings['selected_model_ids'] = array_values($request->input('model_ids', []));
        $org->update(['settings' => $settings]);

        return response()->json(['model_ids' => $settings['selected_model_ids'], 'count' => count($settings['selected_model_ids'])]);
    }

    /** Quick health check of one model via a tiny call with the user's key. */
    public function test(Request $request, string $model, ProviderDriverFactory $factory): JsonResponse
    {
        $aiModel = AiModel::with('provider')->findOrFail($model);

        $key = $request->user()->providerKeys()
            ->where('provider_id', $aiModel->provider_id)
            ->where('status', ProviderKeyStatus::Active)
            ->first();

        if (! $key) {
            return response()->json(['ok' => false, 'error' => 'No active key for this provider.']);
        }

        $startedAt = microtime(true);
        try {
            $driver = $factory->for($aiModel->provider);
            // 60s bar — room for large/cold-starting models without false-flagging.
            $context = $factory->contextFor($aiModel->provider, $key->encrypted_key, timeout: 60);
            $driver->chat(new ChatRequest($aiModel->model_key, [Message::text('user', 'Reply with: ok')], maxTokens: 5), $context);

            return response()->json(['ok' => true, 'ms' => (int) ((microtime(true) - $startedAt) * 1000)]);
        } catch (ProviderException $e) {
            return response()->json(['ok' => false, 'ms' => (int) ((microtime(true) - $startedAt) * 1000), 'error' => $e->error->message]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'ms' => (int) ((microtime(true) - $startedAt) * 1000), 'error' => 'Could not reach the provider.']);
        }
    }

    private function org(Request $request): Organization
    {
        return Organization::findOrFail($request->user()->current_organization_id);
    }
}
