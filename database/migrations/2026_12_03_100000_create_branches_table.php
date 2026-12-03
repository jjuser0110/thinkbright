<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tables whose rows belong to one branch. Superadmin users keep branch_id NULL
     * (they see every branch); every other existing row moves into the default branch.
     */
    public const TABLES = [
        'users', 'students', 'account_months', 'accounts', 'payments', 'extra_receiveds',
        'food', 'salaries', 'daycare_timetables', 'one_to_one_classes', 'leave_applications',
        'bank_accounts', 'transactions',
    ];

    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 20)->nullable();
            $table->string('address')->nullable();
            $table->string('phone', 50)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        $defaultId = DB::table('branches')->insertGetId([
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('branch_id')->nullable()->after('id')->constrained('branches')->restrictOnDelete();
            });

            $query = DB::table($name);
            if ($name === 'users') {
                $query->where('role', '!=', 'superadmin');
            }
            $query->update(['branch_id' => $defaultId]);
        }

        Schema::create('branch_transfers', function (Blueprint $table) {
            $table->id();
            $table->morphs('transferable'); // a Student or a User (teacher / admin)
            $table->foreignId('from_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('to_branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('transferred_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_transfers');

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('branch_id');
            });
        }

        Schema::dropIfExists('branches');
    }
};
