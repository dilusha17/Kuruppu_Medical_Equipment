<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A tax invoice is voided, never removed, so that its number is not used again.
     */
    public function up(): void
    {
        Schema::table('tax_invoice', function (Blueprint $table) {
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason')->nullable();
            $table->unsignedBigInteger('voided_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tax_invoice', function (Blueprint $table) {
            $table->dropColumn(['voided_at', 'void_reason', 'voided_by']);
        });
    }
};
