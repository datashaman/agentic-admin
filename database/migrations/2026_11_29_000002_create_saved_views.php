<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agentic_admin_saved_views', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('operator', 64);
            $table->string('task_key', 64);
            $table->string('name', 120);
            $table->longText('definition');
            $table->unique(['operator', 'task_key', 'name'], 'agentic_admin_saved_views_task_name_unique');
        });

        Schema::table('agentic_admin_invocations', function (Blueprint $table): void {
            $table->longText('view_suggestion')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agentic_admin_invocations', function (Blueprint $table): void {
            $table->dropColumn('view_suggestion');
        });

        Schema::dropIfExists('agentic_admin_saved_views');
    }
};
