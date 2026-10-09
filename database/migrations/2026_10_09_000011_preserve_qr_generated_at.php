<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qr_codes', function (Blueprint $table): void {
            // Keep the insert default, but make issuance time immutable on updates.
            $table->timestamp('generated_at')->useCurrent()->change();
        });
    }

    public function down(): void
    {
        Schema::table('qr_codes', function (Blueprint $table): void {
            // Rolling back deliberately restores the prior automatic-update behavior.
            $table->timestamp('generated_at')->useCurrent()->useCurrentOnUpdate()->change();
        });
    }
};
