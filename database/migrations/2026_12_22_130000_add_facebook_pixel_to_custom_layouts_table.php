<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // O cassinopix.sql de instalação nova já traz esta coluna
        if (!Schema::hasColumn('custom_layouts', 'facebook_pixel')) {
            Schema::table('custom_layouts', function (Blueprint $table) {
                $table->string('facebook_pixel')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('custom_layouts', function (Blueprint $table) {
            $table->dropColumn('facebook_pixel');
        });
    }
};
