<?php

use App\Enums\RoleEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('roles')->where('name', RoleEnum::SACHIV)->exists()) {
            DB::table('roles')->insert([
                'name' => RoleEnum::SACHIV,
                'display_name' => 'Sachiv',
                'description' => 'Reviews applications approved by account',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('roles')->where('name', RoleEnum::SACHIV)->delete();
    }
};
