<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forwarder_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('forwarding_email');
            $table->string('forwarding_status');
            $table->date('forwarder_email_sent_at')->nullable();
            $table->timestamps();
        });

        foreach (DB::table('users')->whereNotNull('forwarding_email')->get() as $user) {
            User::withTrashed()->findOrFail($user->id)->forwarderEmail()->create([
                'forwarding_email' => $user->forwarding_email,
                'forwarding_status' => $user->forwarding_status,
                'forwarder_email_sent_at' => $user->forwarder_email_sent_at,
            ]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('forwarding_email');
            $table->dropColumn('forwarding_status');
            $table->dropColumn('forwarder_email_sent_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forwarder_emails');
    }
};
