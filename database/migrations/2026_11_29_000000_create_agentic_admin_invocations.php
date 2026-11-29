<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agentic_admin_invocations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('operator');
            $table->string('action');
            $table->string('resource');
            $table->string('target');
            $table->longText('arguments');
            $table->timestamp('consumed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agentic_admin_invocations');
    }
};
