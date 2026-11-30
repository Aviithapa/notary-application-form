<?php

use App\Enums\RoleEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('roles')->where('name', RoleEnum::ACCOUNT)->exists()) {
            DB::table('roles')->insert([
                'name' => RoleEnum::ACCOUNT,
                'display_name' => 'Account',
                'description' => 'Checks the payment of approved applications',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('roles')->where('name', RoleEnum::ACCOUNT)->delete();
    }
};
