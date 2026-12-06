<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('app_settings', function (Blueprint $t) {
            $t->string('key', 120)->primary();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('ai_usages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->date('used_on');
            $t->unsignedInteger('count')->default(0);
            $t->timestamps();
            $t->unique(['user_id', 'used_on']);
        });
    }
    public function down(): void { Schema::dropIfExists('ai_usages'); Schema::dropIfExists('app_settings'); }
};
