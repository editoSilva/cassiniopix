<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_lists', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('name', 100);
            $table->string('consent_source');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->json('import')->nullable();
            $table->timestamps();
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('contact_list_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 20);
            $table->string('name', 100)->nullable();
            $table->json('variables')->nullable();
            $table->unique(['contact_list_id', 'phone']);
        });

        // DDD + 8 últimos dígitos: o WhatsApp pode omitir o nono dígito
        Schema::create('whatsapp_opt_outs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('phone_key', 12)->unique();
            $table->timestamps();
        });

        Schema::create('meta_campaigns', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('name', 100);
            $table->unsignedBigInteger('meta_template_id')->index();
            $table->unsignedBigInteger('contact_list_id')->nullable()->index();
            $table->string('phone_number_id', 40);
            $table->unsignedSmallInteger('per_minute')->default(20);
            $table->string('status', 20)->index();
            $table->string('note', 700)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('meta_messages', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('meta_campaign_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 20);
            $table->json('params')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('wamid', 191)->nullable()->unique();
            $table->string('error', 700)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['meta_campaign_id', 'phone']);
            $table->index(['meta_campaign_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['meta_messages', 'meta_campaigns', 'whatsapp_opt_outs', 'contacts', 'contact_lists'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
