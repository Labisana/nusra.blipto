<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'division')) {
                $table->string('division', 100)->nullable()->after('role');
            }
            if (! Schema::hasColumn('users', 'sub_division')) {
                $table->string('sub_division', 100)->nullable()->after('division');
            }
        });

        // Backfill default division/sub_division for existing Technical Support users
        DB::table('users')
            ->where('role', 'ts_area')
            ->whereNull('division')
            ->update([
                'division' => 'Technical Operation',
                'sub_division' => 'Technical Support Area',
            ]);

        DB::table('users')
            ->where('role', 'ts_representative')
            ->whereNull('division')
            ->update([
                'division' => 'Technical Operation',
                'sub_division' => 'Technical Support Reps',
            ]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $cols = [];
            if (Schema::hasColumn('users', 'sub_division')) {
                $cols[] = 'sub_division';
            }
            if (Schema::hasColumn('users', 'division')) {
                $cols[] = 'division';
            }
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
