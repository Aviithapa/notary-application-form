<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolesTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Role::firstOrCreate(
            ['name' => 'admin'],
            ['display_name' => 'Admin']
        );

        Role::firstOrCreate(
            ['name' => 'applicant'],
            ['display_name' => 'Applicant']
        );

        Role::firstOrCreate(
            ['name' => 'account'],
            ['display_name' => 'Account']
        );

        Role::firstOrCreate(
            ['name' => 'sachiv'],
            ['display_name' => 'Sachiv']
        );
    }
}
