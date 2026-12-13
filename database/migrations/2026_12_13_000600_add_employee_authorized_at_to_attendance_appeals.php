<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_appeals', function (Blueprint $table) {
            $table->timestamp('employee_authorized_at')->nullable()->after('submitted_by');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_appeals', function (Blueprint $table) {
            $table->dropColumn('employee_authorized_at');
        });
    }
};
