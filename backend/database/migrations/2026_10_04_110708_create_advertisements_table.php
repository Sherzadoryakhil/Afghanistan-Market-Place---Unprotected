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
        Schema::create('advertisements', function (Blueprint $table) {
            $table->id();

            // If a user row is ever deleted, their ads go with it.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // A category or location that is still in use cannot be deleted.
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();

            $table->enum('type', ['product', 'service']);
            $table->string('title', 150);
            $table->text('description');
            $table->decimal('price', 12, 2)->nullable();
            $table->enum('status', ['active', 'sold', 'removed'])->default('active');
            $table->string('removed_reason', 255)->nullable();
            $table->timestamps();

            // Soft delete: adds deleted_at so a delete can be undone.
            $table->softDeletes();

            // Speeds up listing pages: "active products", "active services".
            $table->index(['status', 'type']);

            // Used for keyword search in Phase 10.
            $table->fullText(['title', 'description']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('advertisements');
    }
};
