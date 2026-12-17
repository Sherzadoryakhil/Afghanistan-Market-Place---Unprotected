<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();

            // If an ad is ever hard-deleted, the conversation survives (column becomes NULL).
            $table->foreignId('advertisement_id')->nullable()->constrained()->nullOnDelete();

            // Both participants point to the users table.
            $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();

            // Used to sort the inbox, newest conversation first.
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();

            // One conversation per buyer per ad.
            $table->unique(['advertisement_id', 'buyer_id', 'seller_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
