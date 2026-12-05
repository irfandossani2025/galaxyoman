<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $customerId = DB::table('customers')->where('code', 'DEMO-01')->value('id');

        if (! $customerId) {
            throw new RuntimeException('Seed the synthetic pilot data before creating demo accounts.');
        }

        foreach ([
            ['DEMO_ADMIN_EMAIL', 'DEMO_ADMIN_PASSWORD', 'Galaxy Staff', 'admin', null],
            ['DEMO_CUSTOMER_EMAIL', 'DEMO_CUSTOMER_PASSWORD', 'Demo Customer', 'customer', $customerId],
        ] as [$emailKey, $passwordKey, $name, $role, $accountCustomerId]) {
            $email = env($emailKey);
            $password = env($passwordKey);

            if (! $email || ! $password) {
                throw new RuntimeException("Set {$emailKey} and {$passwordKey} in the private .env file.");
            }

            User::updateOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => $password, 'role' => $role, 'customer_id' => $accountCustomerId],
            );
        }
    }
}
