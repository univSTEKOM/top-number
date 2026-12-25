<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class OwnerSeeder extends Seeder
{
    public function run(): void
    {
        $attributes = [
            'name' => 'Owner',
            'password' => Hash::make('password123'),
            'role' => User::ROLE_OWNER,
            'leader_id' => null,
            'team_id' => null,
            'marketing_channel' => null,
        ];

        if (Schema::hasColumn('users', 'is_active')) {
            $attributes['is_active'] = true;
        }

        User::updateOrCreate(
            ['email' => 'owner@example.com'],
            $attributes
        );
    }
}
