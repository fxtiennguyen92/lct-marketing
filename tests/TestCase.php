<?php

namespace Tests;

use App\Integrations\Google\ServiceAccount;
use App\Models\Setting;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** Nội dung file khoá Service Account giả (khoá RSA thật để ký được JWT). */
    protected function serviceAccountJson(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);

        return json_encode([
            'type' => 'service_account',
            'project_id' => 'lct-test',
            'client_email' => 'lct-dashboard@lct-test.iam.gserviceaccount.com',
            'private_key' => $pem,
        ]);
    }

    protected function configureServiceAccount(): void
    {
        Setting::put(ServiceAccount::SETTING, $this->serviceAccountJson());
    }
}
