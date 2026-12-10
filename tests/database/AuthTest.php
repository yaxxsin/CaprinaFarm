<?php

namespace Tests\Database;

use App\Libraries\ApiError;
use App\Services\Auth;
use App\Services\Users;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/** Hal auth yang tidak terlihat dari tes kontrak: penyimpanan token, kedaluwarsa, pencabutan. */
final class AuthTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $migrate   = true;
    protected $refresh   = true;
    protected $namespace = 'App';
    protected $seed      = \App\Database\Seeds\DemoSeeder::class;

    private function password(): string
    {
        return \App\Database\Seeds\DemoSeeder::password();
    }

    public function testTokenHanyaDisimpanSebagaiHashDanBisaDicabut(): void
    {
        $auth  = new Auth();
        $token = $auth->login('petugas@caprina.test', $this->password(), 'tes', '10.0.0.1')['token'];
        $this->dontSeeInDatabase('user_tokens', ['token_hash' => $token]);
        $this->seeInDatabase('user_tokens', ['token_hash' => hash('sha256', $token)]);
        $this->seeInDatabase('activity_logs', ['action' => 'LOGIN', 'user_id' => 3]);

        $u = $auth->userFromToken($token);
        $this->assertSame('OPERATOR', $u['role']);
        $this->assertSame([1], $auth->farmIds($u));

        $auth->logout($u);
        $this->assertNull($auth->userFromToken($token));
    }

    public function testTokenKedaluwarsaDitolakDanPemakaianMemperpanjang(): void
    {
        $auth  = new Auth();
        $token = $auth->login('manager@caprina.test', $this->password(), null, '10.0.0.1')['token'];
        $this->db->query("UPDATE user_tokens SET expires_at = now() + interval '1 day'");
        $this->assertNotNull($auth->userFromToken($token));
        $this->assertSame(1, (int) $this->db->query("SELECT count(*) AS n FROM user_tokens WHERE expires_at > now() + interval '29 days'")->getRow()->n);

        $this->db->query("UPDATE user_tokens SET expires_at = now() - interval '1 second'");
        $this->assertNull($auth->userFromToken($token));
    }

    public function testGantiSandiMencabutPerangkatLainDanNonaktifMencabutSemua(): void
    {
        $auth = new Auth();
        $hp   = $auth->login('manager@caprina.test', $this->password(), 'hp', '10.0.0.1')['token'];
        $pc   = $auth->login('manager@caprina.test', $this->password(), 'pc', '10.0.0.1')['token'];
        $auth->changePassword($auth->userFromToken($hp), $this->password(), 'kambing-sehat-1');
        $this->assertNotNull($auth->userFromToken($hp));
        $this->assertNull($auth->userFromToken($pc));

        (new Users())->update($auth->row(1), 2, ['is_active' => false]);
        $this->assertNull($auth->userFromToken($hp));
        $this->seeInDatabase('activity_logs', ['action' => 'STATUS_CHANGE', 'entity_id' => 2]);

        $this->expectException(ApiError::class);
        $auth->login('manager@caprina.test', 'kambing-sehat-1', null, '10.0.0.1'); // nonaktif → 403
    }

    /** Temuan review keamanan 10 Des 2026: penyerang tidak bisa mengunci akun orang lain, dan pesan kunci tidak membocorkan email terdaftar. */
    public function testKunciLoginPerEmailDanIp(): void
    {
        cache()->clean();
        $auth = new Auth();
        $msg  = static function (callable $fn): string {
            try {
                $fn();
            } catch (ApiError $e) {
                return $e->getMessage();
            }

            return 'berhasil';
        };
        foreach (['owner@caprina.test', 'tidak-ada@caprina.test'] as $email) {
            for ($i = 0; $i < 5; $i++) {
                $msg(static fn () => $auth->login($email, 'tebakan-salah', null, '203.0.113.9'));
            }
            // email terdaftar dan tidak terdaftar mendapat pesan yang sama
            $this->assertStringContainsString('5 menit', $msg(static fn () => $auth->login($email, 'tebakan-salah', null, '203.0.113.9')));
        }
        // dari IP penyerang tetap terkunci, dari IP pemilik akun tetap bisa masuk
        $this->assertStringContainsString('5 menit', $msg(fn () => $auth->login('owner@caprina.test', $this->password(), null, '203.0.113.9')));
        $this->assertSame('berhasil', $msg(fn () => $auth->login('owner@caprina.test', $this->password(), null, '198.51.100.7')));
        cache()->clean();
    }
}
