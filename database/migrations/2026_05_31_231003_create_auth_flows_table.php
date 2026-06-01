<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Ephemeral authentication flow state. Primarily cached in Redis with a
     * 5 minute TTL, but persisted here as well for resilience and auditing.
     */
    public function up(): void
    {
        Schema::create('auth_flows', function (Blueprint $table): void {
            $table->uuid('flow_id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // spatie/laravel-model-states value
            $table->string('state', 64);
            $table->string('action', 64);
            $table->string('client_id', 191)->nullable();
            // achieved assurance level
            $table->unsignedTinyInteger('assurance_level')->default(0);
            $table->unsignedTinyInteger('required_assurance_level')->default(1);
            $table->json('context')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index('state');
            $table->index('expires_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('auth_flows');
    }
};
