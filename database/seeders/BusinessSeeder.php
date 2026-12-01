<?php

namespace Database\Seeders;

use App\Enums\BusinessRole;
use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Seeder;

class BusinessSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $clinicOwner = User::query()->firstWhere('email', 'test@example.com');
        $clinicStaff = User::query()->firstWhere('email', 'staff@example.com');
        $realEstateOwner = User::query()->firstWhere('email', 'realestate@example.com');

        $clinic = Business::query()->firstOrCreate(
            ['slug' => 'demo-clinic'],
            [
                'name' => 'Demo Care Clinic',
                'industry' => 'Healthcare & Clinics',
                'timezone' => 'UTC',
                'settings' => [],
            ]
        );

        if ($clinicOwner instanceof User) {
            $clinic->users()->syncWithoutDetaching([
                $clinicOwner->getKey() => ['role' => BusinessRole::Owner->value],
            ]);
        }

        if ($clinicStaff instanceof User) {
            $clinic->users()->syncWithoutDetaching([
                $clinicStaff->getKey() => ['role' => BusinessRole::Operator->value],
            ]);
        }

        $realty = Business::query()->firstOrCreate(
            ['slug' => 'horizon-realty'],
            [
                'name' => 'Horizon Realty Group',
                'industry' => 'Real Estate',
                'timezone' => 'UTC',
                'settings' => [],
            ]
        );

        if ($realEstateOwner instanceof User) {
            $realty->users()->syncWithoutDetaching([
                $realEstateOwner->getKey() => ['role' => BusinessRole::Owner->value],
            ]);
        }
    }
}
