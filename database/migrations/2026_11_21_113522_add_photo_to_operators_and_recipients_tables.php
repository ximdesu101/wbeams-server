<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operators', function (Blueprint $table) {
            $table->string('photo')->nullable()->after('last_name');
        });

        Schema::table('recipients', function (Blueprint $table) {
            $table->string('photo')->nullable()->after('last_name');
        });
    }

    public function down(): void
    {
        Schema::table('recipients', function (Blueprint $table) {
            $table->dropColumn('photo');
        });

        Schema::table('operators', function (Blueprint $table) {
            $table->dropColumn('photo');
        });
    }
};
