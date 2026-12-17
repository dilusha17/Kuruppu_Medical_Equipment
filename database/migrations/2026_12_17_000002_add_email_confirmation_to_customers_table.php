<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            // Nothing is emailed to a customer until a person has confirmed the address.
            $table->timestamp('email_confirmed_at')->nullable()->after('email');
        });

        // Branches of one company may share the accounts address.
        if (Schema::hasIndex('customers', 'customers_email_unique')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropUnique('customers_email_unique');
            });
        }
    }

    public function down(): void
    {
        // The unique index is not restored: shared addresses may exist by now.
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('email_confirmed_at');
        });
    }
};
