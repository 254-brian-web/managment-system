<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('duplicate_flags', function (Blueprint $table): void {
            $table->unique(['member_one_id', 'member_two_id', 'match_type'], 'duplicate_flags_pair_match_unique');
        });

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->index(['record_type', 'record_id'], 'audit_logs_record_type_record_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropIndex('audit_logs_record_type_record_id_index');
        });

        Schema::table('duplicate_flags', function (Blueprint $table): void {
            $table->dropUnique('duplicate_flags_pair_match_unique');
        });
    }
};
