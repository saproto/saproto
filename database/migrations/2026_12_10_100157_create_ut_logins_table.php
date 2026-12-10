<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ut_logins', function (Blueprint $table) {
            $table->id();
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('department')->nullable();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->timestamps();
        });

        foreach (DB::table('users')->whereNotNull('edu_username')->orWhereNotNull('utwente_username')->orWhereNotNull('utwente_department')->get() as $user) {
            User::withTrashed()->findOrFail($user->id)->utLogin()->create([
                'username' => $user->edu_username,
                'email' => $user->utwente_username,
                'department' => $user->utwente_department,
            ]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('edu_username');
            $table->dropColumn('utwente_username');
            $table->dropColumn('utwente_department');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ut_logins');
    }
};
