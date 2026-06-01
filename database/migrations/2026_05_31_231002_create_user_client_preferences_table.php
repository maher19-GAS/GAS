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
     * Per device/app memory of the last identity a user selected. The
     * client_id is a hash of (device fingerprint + external app id) so the
     * orchestration engine can pre-select or auto-select an identity.
     */
    public function up(): void
    {
        Schema::create('user_client_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('client_id', 191);
            $table->foreignId('last_identity_id')
                ->nullable()
                ->constrained('user_identities')
                ->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'client_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_client_preferences');
    }
};
