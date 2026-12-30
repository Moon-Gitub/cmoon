<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commerce_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('empresa_id')->nullable()->index();
            $table->string('source', 32)->default('shopify');
            $table->string('topic', 100)->index();
            $table->string('idempotency_key', 255)->unique();
            $table->string('correlation_id', 255)->nullable();
            $table->string('external_id', 100)->nullable()->index();
            $table->string('status', 20)->default('pending')->index();
            $table->string('summary', 255)->nullable();
            $table->json('payload');
            $table->json('result')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commerce_events');
    }
};
