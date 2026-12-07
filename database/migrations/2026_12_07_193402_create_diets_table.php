<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('diet');
            $table->timestamps();
        });

        foreach (DB::table('users')->whereNot('diet', '')->get() as $user) {
            User::withTrashed()->findOrFail($user->id)->diet()->create(['diet' => $user->diet]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('diet');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('diet')->nullable();
        });
        foreach (DB::table('diets')->get() as $diet) {
            User::withTrashed()->findOrFail($diet->user_id)->update(['diet' => $diet->diet]);
        }
        Schema::dropIfExists('diets');
    }
};
