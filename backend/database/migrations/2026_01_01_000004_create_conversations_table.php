<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();

            // The channel and the channel-specific conversation identifier.
            // For Slack this is the channel + thread_ts; for WhatsApp it
            // is the phone number; for Teams it's the conversation reference.
            $table->string('channel', 16);                 // 'slack' | 'teams' | 'whatsapp' | 'web'
            $table->string('external_thread_ref', 256);

            $table->string('user_external_ref', 256)->nullable();
            $table->string('user_display_name')->nullable();

            $table->timestamp('last_activity_at')->useCurrent();
            $table->timestamps();

            $table->unique(['tenant_id', 'channel', 'external_thread_ref']);
            $table->index(['tenant_id', 'last_activity_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
