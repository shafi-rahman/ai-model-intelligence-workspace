<?php

declare(strict_types=1);

namespace App\Modules\Provider\Http\Controllers;

use App\Models\AuditLog;
use App\Modules\Provider\Actions\CreateProviderKeyAction;
use App\Modules\Provider\Actions\SyncProviderModelsAction;
use App\Modules\Provider\Contracts\ProviderConnectionTester;
use App\Modules\Provider\Enums\ProviderKeyStatus;
use App\Modules\Provider\Http\Requests\StoreProviderKeyRequest;
use App\Modules\Provider\Http\Resources\AiModelResource;
use App\Modules\Provider\Http\Resources\ProviderKeyResource;
use App\Modules\Provider\Models\ProviderKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProviderKeyController
{
    /** Keys owned by the acting user in the active org (org filter via global scope). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $keys = $request->user()->providerKeys()->with('provider')->latest()->get();

        return ProviderKeyResource::collection($keys);
    }

    public function store(StoreProviderKeyRequest $request, CreateProviderKeyAction $action): JsonResponse
    {
        $key = $action->execute($request->user(), $request->validated());

        return ProviderKeyResource::make($key)->response()->setStatusCode(201);
    }

    public function destroy(Request $request, string $providerKey): JsonResponse
    {
        $key = $this->resolveOwnedKey($request, $providerKey);
        $key->delete();

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'provider_key.deleted',
            'target_type' => $key->getMorphClass(),
            'target_id' => $key->id,
            'metadata' => ['provider_id' => $key->provider_id],
        ]);

        return response()->json(['message' => 'Provider key deleted.']);
    }

    /** Validate the stored key against its provider (driver-backed when available). */
    public function test(Request $request, string $providerKey, ProviderConnectionTester $tester): JsonResponse
    {
        $key = $this->resolveOwnedKey($request, $providerKey);
        $key->loadMissing('provider');

        $result = $tester->test($key->provider, $key->encrypted_key);

        if ($result->verified === true) {
            $key->update(['status' => ProviderKeyStatus::Active, 'last_validated_at' => now()]);
        } elseif ($result->verified === false) {
            $key->update(['status' => ProviderKeyStatus::Invalid]);
        }

        return response()->json([
            'verified' => $result->verified,
            'message' => $result->message,
            'key' => ProviderKeyResource::make($key->fresh('provider')),
        ]);
    }

    /** Discover the provider's models using this key and upsert them. */
    public function syncModels(Request $request, string $providerKey, SyncProviderModelsAction $action): AnonymousResourceCollection
    {
        $key = $this->resolveOwnedKey($request, $providerKey);
        $models = $action->execute($key->load('provider'));

        return AiModelResource::collection($models);
    }

    private function resolveOwnedKey(Request $request, string $id): ProviderKey
    {
        // Scoped to the acting user's keys → 404 for anyone else's (and other orgs
        // via the global scope). Guarantees per-user ownership.
        return $request->user()->providerKeys()->findOrFail($id);
    }
}
