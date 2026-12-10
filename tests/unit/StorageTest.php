<?php

use App\Libraries\Storage;
use CodeIgniter\Test\CIUnitTestCase;

/** @internal */
final class StorageTest extends CIUnitTestCase
{
    // Contoh resmi di dokumentasi AWS "Signature Version 4 signing process" (kunci contoh, bukan kunci asli).
    public function testSignatureMatchesAwsDocumentationExample(): void
    {
        $auth = Storage::sign('GET', 'https://iam.amazonaws.com/?Action=ListUsers&Version=2010-05-08',
            ['Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8', 'X-Amz-Date' => '20150830T123600Z'],
            'us-east-1', 'iam', 'AKIDEXAMPLE', 'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY');

        $this->assertSame('AWS4-HMAC-SHA256 Credential=AKIDEXAMPLE/20150830/us-east-1/iam/aws4_request, '
            . 'SignedHeaders=content-type;host;x-amz-date, Signature=5d672d79c15b13162d9279b0855cfba6789a8edb4c82c400e06b5924a6f2b5d7', $auth);
    }

    public function testLocalRoundTrip(): void
    {
        $key = 'reports/' . bin2hex(random_bytes(16)) . '.csv';
        Storage::put($key, "a;b\r\n", 'text/csv');
        $this->assertSame("a;b\r\n", Storage::get($key));
        Storage::delete($key);
        $this->assertNull(Storage::get($key));
    }

    public function testRejectsKeyOutsideUploads(): void
    {
        $this->expectException(RuntimeException::class);
        Storage::get('photos/../../.env');
    }
}
