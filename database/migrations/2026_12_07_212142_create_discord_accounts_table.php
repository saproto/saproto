<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discord_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('discord_id');
            $table->timestamps();
        });

        foreach (DB::table('users')->whereNotNull('discord_id')->get() as $user) {
            User::withTrashed()->findOrFail($user->id)->discordAccount()->create([
                'discord_id' => $user->discord_id,
            ]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('discord_id');
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('discord_accounts');
    }
};
