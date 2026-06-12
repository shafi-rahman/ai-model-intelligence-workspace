<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Auth\Actions\RegisterUserAction;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(ProviderCatalogSeeder::class);
        $this->call(ModelPricingSeeder::class); // backfill prices on any synced models

        // Demo login: demo@amiw.test / password (idempotent — auto-creates a
        // workspace with the user as owner, like a real signup).
        if (! User::where('email', 'demo@amiw.test')->exists()) {
            app(RegisterUserAction::class)->execute([
                'name' => 'Demo User',
                'email' => 'demo@amiw.test',
                'password' => 'password',
                'organization_name' => 'Demo Workspace',
            ]);
        }
    }
}
