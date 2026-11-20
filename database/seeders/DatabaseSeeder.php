<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Default ticket categories. Safe to run more than once.
     */
    public function run(): void
    {
        $categories = [
            ['name' => 'Hardware / Computer', 'description' => 'PC will not start, slow, blue screen, keyboard/mouse/monitor', 'default_priority' => 'normal'],
            ['name' => 'Network / Internet', 'description' => 'No internet, slow connection, Wi-Fi, LAN cable', 'default_priority' => 'high'],
            ['name' => 'Printer / Scanner', 'description' => 'Paper jam, not printing, ink/toner, scanner', 'default_priority' => 'normal'],
            ['name' => 'Software / Application', 'description' => 'Install, error message, MS Office, system access', 'default_priority' => 'normal'],
            ['name' => 'Email / Account', 'description' => 'Password reset, locked account, email problems', 'default_priority' => 'normal'],
            ['name' => 'CCTV / Telephone', 'description' => 'CCTV, IP phone, intercom', 'default_priority' => 'low'],
            ['name' => 'Other', 'description' => 'Anything else IT related', 'default_priority' => 'low'],
        ];

        foreach ($categories as $category) {
            Category::updateOrCreate(['name' => $category['name']], $category);
        }
    }
}
