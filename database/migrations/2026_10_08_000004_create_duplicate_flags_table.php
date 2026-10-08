<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('duplicate_flags', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_one_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('member_two_id')->constrained('members')->cascadeOnDelete();
            $table->string('match_type', 30);
            $table->decimal('similarity_score', 5, 2)->nullable();
            $table->string('status', 20)->default('open')->index();
            $table->text('resolution_note')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['member_one_id', 'member_two_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('duplicate_flags');
    }
};
