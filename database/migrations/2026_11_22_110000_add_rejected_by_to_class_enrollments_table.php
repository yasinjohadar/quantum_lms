<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_enrollments', function (Blueprint $table) {
            $table->foreignId('rejected_by')
                ->nullable()
                ->after('rejection_expired_on')
                ->constrained('users')
                ->nullOnDelete()
                ->comment('المسؤول الذي رفض؛ NULL = رفض تلقائي من النظام');
        });

        // السجلات القديمة المرفوضة يدوياً: إجراء الرفض كان يكتب المسؤول في enrolled_by
        DB::table('class_enrollments')
            ->where('status', 'rejected')
            ->where('rejection_reason', 'admin_rejected')
            ->whereNull('rejected_by')
            ->whereNotNull('enrolled_by')
            ->whereIn('enrolled_by', DB::table('users')->select('id'))
            ->update(['rejected_by' => DB::raw('enrolled_by')]);
    }

    public function down(): void
    {
        Schema::table('class_enrollments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rejected_by');
        });
    }
};
