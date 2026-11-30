<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CronTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_cron_is_disabled_without_token(): void
    {
        config(['integrations.cron_token' => '']);
        $this->get('/cron/anything')->assertNotFound();
    }

    public function test_web_cron_rejects_wrong_token(): void
    {
        config(['integrations.cron_token' => 'dung-roi-0123456789']);
        $this->get('/cron/sai-roi')->assertNotFound();
    }

    public function test_web_cron_runs_schedule_and_queue(): void
    {
        config(['integrations.cron_token' => 'dung-roi-0123456789']);
        $this->get('/cron/dung-roi-0123456789')->assertOk()->assertJson(['ok' => true]);
    }
}
