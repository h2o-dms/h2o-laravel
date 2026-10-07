<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['aprs', 'models'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->string('status', 15)->default('active')->index();
            });
        }
        Schema::table('models', function (Blueprint $table): void {
            $table->string('motorcheck_make')->nullable();
            $table->string('motorcheck_model')->nullable();
        });
        Schema::create('dealer_imports', function (Blueprint $table): void {
            $table->id();
            $table->integer('dealer_id')->index();
            $table->integer('created_by_user_id');
            $table->string('filename');
            $table->string('package_path');
            $table->char('fingerprint', 64);
            $table->string('status', 20)->default('preview');
            $table->json('preview');
            $table->json('result')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['dealer_id', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dealer_imports');
        Schema::table('models', fn (Blueprint $table) => $table->dropColumn(['status', 'motorcheck_make', 'motorcheck_model']));
        Schema::table('aprs', fn (Blueprint $table) => $table->dropColumn('status'));
    }
};
