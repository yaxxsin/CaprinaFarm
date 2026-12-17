<?php

namespace Tests\Database;

use App\Services\Auth;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/** Akun dengan sandi sementara hanya boleh lihat profil, ganti sandi, atau keluar (filter ApiAuth). */
final class MustChangePasswordTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $namespace = 'App';
    protected $seed      = \App\Database\Seeds\DemoSeeder::class;

    public function testSandiSementaraHarusDigantiSebelumPakaiApi(): void
    {
        $pw    = \App\Database\Seeds\DemoSeeder::password();
        $token = (new Auth())->login('baru@caprina.test', $pw, 'tes', '10.0.0.9')['token'];
        $as    = fn () => $this->withHeaders(['Authorization' => "Bearer {$token}"]);

        $as()->get('api/v1/animals')->assertStatus(403);
        $as()->call('post', 'api/v1/sync', ['items' => []])->assertStatus(403);
        $as()->get('api/v1/auth/me')->assertStatus(200);

        $as()->withBodyFormat('json')->post('api/v1/auth/change-password', ['current_password' => $pw, 'new_password' => 'kambing-sehat-9'])->assertStatus(200);
        $as()->get('api/v1/animals')->assertStatus(200);
    }
}
