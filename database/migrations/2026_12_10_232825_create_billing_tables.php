<?php

use App\Services\Billing\ModuleCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Venta por suscripción (multi-cliente): cada cliente es una cuenta con su plan, módulos, cupones y pagos.
     * Los datos actuales quedan en una cuenta inicial con el plan más completo, sin borrar nada.
     */
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            $table->decimal('price_monthly', 12, 2)->default(0);
            $table->decimal('price_yearly', 12, 2)->default(0);
            $table->boolean('is_free')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->unsignedInteger('max_farms')->nullable();
            $table->unsignedInteger('max_animals')->nullable();
            $table->unsignedInteger('max_users')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('plan_modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->string('module', 60);
            $table->unique(['plan_id', 'module']);
        });

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('active');
            $table->string('billing_cycle', 10)->default('monthly');
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_ends_at')->nullable();
            $table->unsignedSmallInteger('grace_days')->default(5);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tenant_module_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('module', 60);
            $table->boolean('enabled');
            $table->unique(['tenant_id', 'module']);
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('description')->nullable();
            $table->string('discount_type', 10);
            $table->decimal('discount_value', 12, 2);
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->unsignedInteger('redemptions_count')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->string('billing_cycle', 10);
            $table->unsignedSmallInteger('months');
            $table->decimal('base_amount', 12, 2);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('amount', 12, 2);
            $table->string('method', 30);
            $table->string('reference', 120);
            $table->date('paid_on');
            $table->string('status', 20)->default('pending');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_notes', 500)->nullable();
            $table->timestamp('period_starts_at')->nullable();
            $table->timestamp('period_ends_at')->nullable();
            $table->string('invoice_number', 20)->nullable()->unique();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->string('subject', 150);
            $table->string('priority', 10)->default('normal');
            $table->string('status', 20)->default('open');
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'last_activity_at']);
        });

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('support_ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('from_staff')->default(false);
            $table->text('body');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('tenant_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        Schema::table('farms', function (Blueprint $table) {
            $table->foreignId('tenant_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        $this->seedDefaultPlans();
        $this->moveExistingDataToInitialTenant();
    }

    public function down(): void
    {
        Schema::table('farms', fn (Blueprint $table) => $table->dropConstrainedForeignId('tenant_id'));
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('tenant_id'));
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('support_ticket_messages');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('tenant_module_overrides');
        Schema::dropIfExists('tenants');
        Schema::dropIfExists('plan_modules');
        Schema::dropIfExists('plans');
    }

    private function seedDefaultPlans(): void
    {
        $now = now();
        $plans = [
            'gratis' => ['name' => 'Gratis', 'description' => 'Para empezar a llevar el hato en orden.', 'price_monthly' => 0, 'price_yearly' => 0, 'is_free' => true, 'is_default' => true, 'max_farms' => 1, 'max_animals' => 50, 'max_users' => 2, 'sort_order' => 1, 'modules' => ModuleCatalog::DEFAULT_FREE_MODULES],
            'profesional' => ['name' => 'Profesional', 'description' => 'Producción, reproducción y finanzas de la finca.', 'price_monthly' => 49900, 'price_yearly' => 499000, 'is_free' => false, 'is_default' => false, 'max_farms' => 3, 'max_animals' => 500, 'max_users' => 8, 'sort_order' => 2, 'modules' => [...ModuleCatalog::DEFAULT_FREE_MODULES, 'milk-production', 'reproduction', 'animal-movements', 'paddocks', 'finance', 'cattle-prices', 'reports']],
            'hacienda' => ['name' => 'Hacienda', 'description' => 'Todo el sistema, sin límites, para varias fincas.', 'price_monthly' => 99900, 'price_yearly' => 999000, 'is_free' => false, 'is_default' => false, 'max_farms' => null, 'max_animals' => null, 'max_users' => null, 'sort_order' => 3, 'modules' => ModuleCatalog::keys()],
        ];

        foreach ($plans as $slug => $plan) {
            $modules = $plan['modules'];
            unset($plan['modules']);
            $planId = DB::table('plans')->insertGetId([...$plan, 'slug' => $slug, 'is_active' => true, 'trial_days' => 0, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('plan_modules')->insert(array_map(fn (string $module): array => ['plan_id' => $planId, 'module' => $module], array_values(array_unique($modules))));
        }
    }

    private function moveExistingDataToInitialTenant(): void
    {
        if (! DB::table('users')->exists() && ! DB::table('farms')->exists()) {
            return;
        }

        $now = now();
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => config('app.name', 'Mi ganadería'),
            'slug' => 'cuenta-principal',
            'contact_email' => config('services.super_admin.email'),
            'plan_id' => DB::table('plans')->where('slug', 'hacienda')->value('id'),
            'status' => 'active',
            'billing_cycle' => 'yearly',
            'current_period_ends_at' => null,
            'notes' => 'Cuenta inicial con los datos existentes antes de habilitar la venta por suscripción. Sin vencimiento.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('users')->update(['tenant_id' => $tenantId]);
        DB::table('farms')->update(['tenant_id' => $tenantId]);
    }
};
