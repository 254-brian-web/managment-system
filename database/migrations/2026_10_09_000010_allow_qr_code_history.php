<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $indexes = Schema::getIndexes('qr_codes');
        $hasSupportingIndex = collect($indexes)->contains(fn (array $index): bool =>
            ! $index['unique'] && ($index['columns'][0] ?? null) === 'member_id'
        );

        // MySQL requires an index for the member_id foreign key. Create the
        // replacement index first so dropping the old unique index is safe.
        if (! $hasSupportingIndex) {
            Schema::table('qr_codes', function (Blueprint $table): void {
                $table->index('member_id', 'qr_codes_member_id_index');
            });
        }

        if (! Schema::hasColumn('qr_codes', 'active_member_id')) {
            Schema::table('qr_codes', function (Blueprint $table): void {
                $table->unsignedBigInteger('active_member_id')
                    ->nullable()
                    ->virtualAs('CASE WHEN revoked_at IS NULL THEN member_id ELSE NULL END');
            });
        }

        if (! Schema::hasIndex('qr_codes', 'qr_codes_active_member_id_unique', 'unique')) {
            Schema::table('qr_codes', function (Blueprint $table): void {
                $table->unique('active_member_id', 'qr_codes_active_member_id_unique');
            });
        }

        foreach (Schema::getIndexes('qr_codes') as $index) {
            if ($index['unique'] && $index['columns'] === ['member_id']) {
                Schema::table('qr_codes', function (Blueprint $table) use ($index): void {
                    $table->dropUnique($index['name']);
                });
            }
        }
    }

    public function down(): void
    {
        $duplicatesExist = DB::table('qr_codes')
            ->select('member_id')
            ->groupBy('member_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicatesExist) {
            throw new LogicException(
                'Cannot restore the one-QR-per-member constraint while QR history contains multiple records for a member.'
            );
        }

        $hasUniqueMemberIndex = collect(Schema::getIndexes('qr_codes'))->contains(fn (array $index): bool =>
            $index['unique'] && $index['columns'] === ['member_id']
        );

        if (! $hasUniqueMemberIndex) {
            Schema::table('qr_codes', function (Blueprint $table): void {
                $table->unique('member_id', 'qr_codes_member_id_unique');
            });
        }

        if (Schema::hasIndex('qr_codes', 'qr_codes_active_member_id_unique')) {
            Schema::table('qr_codes', function (Blueprint $table): void {
                $table->dropUnique('qr_codes_active_member_id_unique');
            });
        }

        if (Schema::hasColumn('qr_codes', 'active_member_id')) {
            Schema::table('qr_codes', function (Blueprint $table): void {
                $table->dropColumn('active_member_id');
            });
        }

        if (Schema::hasIndex('qr_codes', 'qr_codes_member_id_index')) {
            Schema::table('qr_codes', function (Blueprint $table): void {
                $table->dropIndex('qr_codes_member_id_index');
            });
        }
    }
};
