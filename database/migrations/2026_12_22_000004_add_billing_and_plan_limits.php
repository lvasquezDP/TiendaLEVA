<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table): void {
            $table->string('stripe_price_id')->nullable()->after('interval');
            $table->unsignedInteger('max_employees')->nullable()->after('stripe_price_id');
            $table->unsignedInteger('max_pos_devices')->nullable()->after('max_employees');
            $table->unsignedInteger('max_warehouses')->nullable()->after('max_pos_devices');
            $table->unsignedInteger('max_branches')->nullable()->after('max_warehouses');
            $table->unsignedInteger('max_products')->nullable()->after('max_branches');
            $table->unsignedInteger('max_suppliers')->nullable()->after('max_products');
            $table->json('features')->nullable()->after('max_suppliers');
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->string('billing_provider', 20)->nullable()->after('status');
            $table->string('provider_customer_id')->nullable()->after('billing_provider');
            $table->string('provider_subscription_id')->nullable()->after('provider_customer_id');
            $table->string('provider_status', 40)->nullable()->after('provider_subscription_id');
            $table->boolean('cancel_at_period_end')->default(false)->after('provider_status');
            $table->timestamp('grace_ends_at')->nullable()->after('cancel_at_period_end');
            $table->timestamp('last_payment_at')->nullable()->after('grace_ends_at');
            $table->timestamp('last_payment_failed_at')->nullable()->after('last_payment_at');
            $table->timestamp('canceled_at')->nullable()->after('last_payment_failed_at');

            $table->index('provider_subscription_id', 'subscriptions_provider_subscription_index');
        });

        Schema::create('billing_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 20);
            $table->string('event_id');
            $table->string('event_type')->nullable();
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'event_id'], 'billing_webhook_events_provider_event_unique');
            $table->index(['provider', 'processed_at'], 'billing_webhook_events_provider_processed_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_webhook_events');

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropIndex('subscriptions_provider_subscription_index');
            $table->dropColumn([
                'billing_provider',
                'provider_customer_id',
                'provider_subscription_id',
                'provider_status',
                'cancel_at_period_end',
                'grace_ends_at',
                'last_payment_at',
                'last_payment_failed_at',
                'canceled_at',
            ]);
        });

        Schema::table('plans', function (Blueprint $table): void {
            $table->dropColumn([
                'stripe_price_id',
                'max_employees',
                'max_pos_devices',
                'max_warehouses',
                'max_branches',
                'max_products',
                'max_suppliers',
                'features',
            ]);
        });
    }
};
