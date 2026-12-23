<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_activities', function (Blueprint $table): void {
            if (! Schema::hasColumn('maintenance_activities', 'customer_id')) {
                $table->foreignId('customer_id')->nullable()->after('sid')->constrained('customers')->nullOnDelete();
            }
        });

        // Backfill customer_id menggunakan kecocokan SID
        $rows = DB::table('maintenance_activities')
            ->whereNull('customer_id')
            ->whereNotNull('sid')
            ->where('sid', '!=', '')
            ->get(['id', 'sid']);

        foreach ($rows as $row) {
            $sid = strtolower(trim((string) $row->sid));
            $customerId = DB::table('customers')
                ->whereRaw('LOWER(TRIM(sid)) = ?', [$sid])
                ->value('id');

            if ($customerId) {
                DB::table('maintenance_activities')
                    ->where('id', $row->id)
                    ->update(['customer_id' => $customerId]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('maintenance_activities', function (Blueprint $table): void {
            if (Schema::hasColumn('maintenance_activities', 'customer_id')) {
                $table->dropConstrainedForeignId('customer_id');
            }
        });
    }
};
