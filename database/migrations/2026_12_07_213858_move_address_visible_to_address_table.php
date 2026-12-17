<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->boolean('address_visible')->default(false)->after('country');
        });
        $users = User::withTrashed()->whereHas('address')->get();
        foreach ($users as $user) {
            $user->address?->update(['address_visible' => $user->address_visible]);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('address_visible');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('addresses', function (Blueprint $table) {
            $table->dropColumn('address_visible');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('address_visible');
        });
    }
};
