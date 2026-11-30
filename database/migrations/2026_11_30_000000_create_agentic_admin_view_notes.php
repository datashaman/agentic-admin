<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agentic_admin_view_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('operator', 64);
            $table->longText('payload');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agentic_admin_view_notes');
    }
};
