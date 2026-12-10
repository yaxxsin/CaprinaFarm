<?php

namespace Tests\Api;

use CodeIgniter\Test\CIUnitTestCase;
use App\Libraries\ApiExceptionHandler;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\FeatureTestTrait;
use Config\App;
use RuntimeException;

/** Format respon standar /api/v1 (agent.md §5) dan koneksi DB tes. Jalankan: docker compose exec app vendor/bin/phpunit */
final class HealthTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testHealthBerformatStandarDanDbTerhubung(): void
    {
        $res = $this->get('api/v1/health');
        $res->assertStatus(200);
        $res->assertJSONFragment(['error_code' => '200', 'status' => 'success', 'data' => ['database' => 'ok']]);
    }

    // FeatureTestTrait melempar 404 langsung ke tes, jadi handler diuji langsung.
    public function testErrorDiApiJadiJsonStandarTanpaDetail(): void
    {
        $handler = new ApiExceptionHandler(config('Exceptions'));
        foreach ([[new PageNotFoundException('x'), 404, 'Endpoint tidak ditemukan.'], [new RuntimeException('SQL rahasia'), 500, 'Terjadi kesalahan di server. Coba lagi beberapa saat.']] as [$e, $code, $msg]) {
            $request  = new IncomingRequest(config(App::class), new SiteURI(config(App::class), 'api/v1/apa-saja'), null, new UserAgent());
            $response = service('response', null, false);
            ob_start();
            $handler->handle($e, $request, $response, $code, 1);
            $body = ob_get_clean();
            $this->assertSame($code, $response->getStatusCode());
            $this->assertSame(['error_code' => (string) $code, 'status' => 'error', 'message' => $msg, 'data' => []], json_decode($body, true));
        }
    }
}
