<?php

use App\Models\SecondaryEnrolment;
use App\Models\SecondaryMakeup;
use App\Support\FeeBreakdown;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The whole-class lessons with no make-up (secondary_makeups ids) a paid bill took off, so a later change
 * of the bill can not lose them. Bills already paid keep what they show now; no amount changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('accounts', 'makeups_used')) {
            return;
        }
        $used = [];
        if (SecondaryMakeup::canDeduct()) {
            $classes = DB::table('secondary_makeups')->whereNull('student_id')->where('plan', 'none')->pluck('secondary_class_id')->unique();
            foreach (SecondaryEnrolment::allBranches()->whereIn('secondary_class_id', $classes)->pluck('student_id')->unique() as $student) {
                foreach (FeeBreakdown::paidBills($student) as $ym => $bill) {
                    [$year, $month] = array_map('intval', explode('-', $ym));
                    $used[$bill->id] = SecondaryMakeup::wholeClassTaken($student, $year, $month);
                }
            }
        }
        Schema::table('accounts', function (Blueprint $table) {
            $table->json('makeups_used')->nullable()->after('paid');
        });
        DB::table('accounts')->whereNotNull('paid')->update(['makeups_used' => '[]']);
        foreach (array_filter($used) as $id => $ids) {
            DB::table('accounts')->where('id', $id)->update(['makeups_used' => json_encode($ids)]);
        }
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn('makeups_used');
        });
    }
};
