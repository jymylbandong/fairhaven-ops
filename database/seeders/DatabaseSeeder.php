<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database: one login for the office, plus the real workbook
     * data via the import command (see App\Console\Commands\ImportWorkbook). Kept as a
     * thin wrapper around that command rather than duplicating the import logic here, so
     * there's one place the import rules live.
     */
    public function run(): void
    {
        User::factory()->create([
            'name' => 'Office',
            'email' => 'office@fairhaven.test',
            'password' => bcrypt('password'),
        ]);

        $this->command->call('import:workbook');
    }
}
