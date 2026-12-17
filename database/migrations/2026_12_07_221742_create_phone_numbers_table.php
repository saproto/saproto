<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phone_numbers', function (Blueprint $table) {
            $table->id();
            $table->string('number');
            $table->boolean('number_visible');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->timestamps();
        });

        foreach (DB::table('users')->whereNotNull('phone')->get() as $user) {
            User::withTrashed()->findOrFail($user->id)->phoneNumber()->create([
                'number' => $user->phone,
                'number_visible' => $user->phone_visible,
            ]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('phone');
            $table->dropColumn('phone_visible');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phone_numbers');
    }
};
