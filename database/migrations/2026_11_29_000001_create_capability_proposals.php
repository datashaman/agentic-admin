<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('capability_proposals', function (Blueprint $table): void {
            $table->id();
            $table->string('kind');
            $table->string('capability');
            $table->text('task_summary');
            $table->text('enables');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('capability_proposals');
    }
};
