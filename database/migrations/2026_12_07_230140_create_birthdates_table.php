<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('birthdates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->date('date');
            $table->boolean('visible');
            $table->timestamps();
        });

        foreach (DB::table('users')->whereNotNull('birthdate')->get() as $user) {
            User::withTrashed()->findOrFail($user->id)->birthdate()->create([
                'date' => $user->birthdate,
                'visible' => $user->show_birthday,
            ]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('birthdate');
            $table->dropColumn('show_birthday');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('birthdates');
    }
};
