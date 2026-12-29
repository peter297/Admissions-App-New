<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Run once on an existing database:  php artisan db:seed --class=CertificatePermissionsSeeder
 * It only ADDS the permission (givePermissionTo), so roles you have edited keep their other settings.
 */
class CertificatePermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::firstOrCreate(['name' => 'certificates.issue', 'guard_name' => 'web']);

        foreach (['Principal', 'Admin (Juja Road)', 'Admin (Kitisuru)', 'Admin (South C)'] as $role) {
            Role::where('name', $role)->first()?->givePermissionTo('certificates.issue');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
