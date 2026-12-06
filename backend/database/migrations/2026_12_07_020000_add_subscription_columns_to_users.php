<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('plan', 20)->default('free');
            $t->string('subscription_status', 30)->nullable();
            $t->timestamp('plan_renews_at')->nullable();
            $t->string('stripe_customer_id')->nullable()->index();
            $t->string('stripe_subscription_id')->nullable()->index();
        });
        Schema::create('subscription_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('stripe_event_id')->nullable()->unique();
            $t->string('type', 80);
            $t->string('summary', 300)->nullable();
            $t->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('subscription_events');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['plan', 'subscription_status', 'plan_renews_at', 'stripe_customer_id', 'stripe_subscription_id']));
    }
};
