<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materi', function (Blueprint $table) {
            if (! Schema::hasColumn('materi', 'last_opened_at')) {
                $table->timestamp('last_opened_at')->nullable()->after('status_pemrosesan');
            }
        });
    }

    public function down(): void
    {
        Schema::table('materi', function (Blueprint $table) {
            if (Schema::hasColumn('materi', 'last_opened_at')) {
                $table->dropColumn('last_opened_at');
            }
        });
    }
};