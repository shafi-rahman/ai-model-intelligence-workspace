<?php

declare(strict_types=1);

namespace App\Modules\Provider\Http\Controllers;

use App\Modules\Provider\Http\Resources\ProviderResource;
use App\Modules\Provider\Models\Provider;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProviderController
{
    /** Global provider catalog (enabled only). */
    public function index(): AnonymousResourceCollection
    {
        return ProviderResource::collection(
            Provider::where('enabled', true)->orderBy('name')->get()
        );
    }
}
