<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('capability_proposals', function (Blueprint $table): void {
            $table->timestamp('dismissed_at')->nullable();
            $table->index(['kind', 'capability']);
        });
    }

    public function down(): void
    {
        Schema::table('capability_proposals', function (Blueprint $table): void {
            $table->dropIndex(['kind', 'capability']);
            $table->dropColumn('dismissed_at');
        });
    }
};
