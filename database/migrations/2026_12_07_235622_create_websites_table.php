<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('websites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('url');
            $table->timestamps();
        });

        foreach (DB::table('users')->whereNotNull('website')->whereNot('website', '')->get() as $user) {
            User::withTrashed()->findOrFail($user->id)->website()->create([
                'url' => $user->website,
            ]);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('website');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('websites');
    }
};
