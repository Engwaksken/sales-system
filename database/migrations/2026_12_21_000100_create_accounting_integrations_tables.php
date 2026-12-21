<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Connections to outside accounting software (QuickBooks Online, Zoho Books,
 * Sage Accounting, Tally) and a log of every journal sent to them, so the
 * accounting team does not have to key sales, payments and expenses in twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_integrations', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20)->unique();
            $table->boolean('is_enabled')->default(false);
            $table->boolean('auto_sync')->default(true);
            $table->string('environment', 20)->default('production');
            $table->string('client_id')->nullable();
            $table->text('client_secret')->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->dateTime('token_expires_at')->nullable();
            $table->string('company_id')->nullable();
            $table->string('company_name')->nullable();
            $table->string('region', 20)->nullable();
            $table->string('host')->nullable();
            $table->json('account_map')->nullable();
            $table->json('remote_accounts')->nullable();
            $table->date('sync_from')->nullable();
            $table->dateTime('connected_at')->nullable();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('last_synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->foreignId('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('accounting_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            // No foreign key: the log must outlive a deleted journal so its reversal can be sent.
            $table->unsignedBigInteger('journal_id');
            $table->string('action', 10)->default('push');
            $table->string('status', 10)->default('pending');
            $table->string('external_id')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->text('message')->nullable();
            $table->json('payload')->nullable();
            $table->dateTime('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'journal_id', 'action']);
            $table->index(['provider', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_sync_logs');
        Schema::dropIfExists('accounting_integrations');
    }
};
