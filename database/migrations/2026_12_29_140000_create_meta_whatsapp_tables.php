<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meta_settings', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('app_id', 40)->nullable();
            $table->text('app_secret')->nullable();
            $table->string('waba_id', 40)->nullable();
            $table->text('access_token')->nullable();
            $table->string('verify_token', 64);
            $table->string('account_name')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('webhook_at')->nullable();
            $table->timestamp('last_event_at')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('meta_templates', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('meta_id', 40)->unique();
            $table->string('name', 512);
            $table->string('language', 15);
            $table->string('category', 30);
            $table->string('status', 30)->index();
            $table->json('components');
            $table->string('reason', 500)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meta_templates');
        Schema::dropIfExists('meta_settings');
    }
};
