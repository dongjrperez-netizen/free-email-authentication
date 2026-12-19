<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('free-email-auth.tables.trusted_ips', 'free_email_auth_trusted_ips'), function (Blueprint $table) {
            $table->id();
            $table->string('guard', 50);
            $table->string('user_id', 100);
            $table->string('ip_address', 45);
            $table->text('user_agent')->nullable();
            $table->timestamp('trusted_until');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->unique(['guard', 'user_id', 'ip_address'], 'fea_trusted_ips_unique');
            $table->index('trusted_until');
        });

        Schema::create(config('free-email-auth.tables.login_codes', 'free_email_auth_login_codes'), function (Blueprint $table) {
            $table->id();
            $table->string('guard', 50);
            $table->string('user_id', 100);
            $table->string('ip_address', 45);
            $table->string('code_hash');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->index(['guard', 'user_id'], 'fea_login_codes_user');
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('free-email-auth.tables.login_codes', 'free_email_auth_login_codes'));
        Schema::dropIfExists(config('free-email-auth.tables.trusted_ips', 'free_email_auth_trusted_ips'));
    }
};
