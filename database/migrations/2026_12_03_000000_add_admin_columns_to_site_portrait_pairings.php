<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Administration page (1.1.0): the error counters can be shared from the
 * page instead of SITE_PORTRAIT_ERROR_SERVICES, and a connection started
 * from the page brings the administrator back to it.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('site-portrait.storage_connection');
    }

    public function up(): void
    {
        Schema::table('site_portrait_pairings', function (Blueprint $table) {
            // Active pairing: the error counters are shared with this service since then.
            $table->timestamp('errors_enabled_at')->nullable();
            // Pending pairing: share the error counters once connected, and where to come back.
            $table->boolean('errors_requested')->default(false);
            $table->text('return_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('site_portrait_pairings', function (Blueprint $table) {
            $table->dropColumn(['errors_enabled_at', 'errors_requested', 'return_url']);
        });
    }
};
