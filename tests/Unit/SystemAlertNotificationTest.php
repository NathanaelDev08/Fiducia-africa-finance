<?php

namespace Tests\Unit;

use App\Notifications\SystemAlertNotification;
use PHPUnit\Framework\TestCase;

class SystemAlertNotificationTest extends TestCase
{
    public function test_system_alerts_only_use_the_database_channel(): void
    {
        $alert = new SystemAlertNotification([
            'type' => 'tax',
            'severity' => 'high',
            'message' => 'Une échéance fiscale approche.',
            'link' => '/fiscalite',
        ]);

        $this->assertSame(['database'], $alert->via((object) ['email' => 'user@example.test']));
        $this->assertSame([
            'type' => 'tax',
            'severity' => 'high',
            'message' => 'Une échéance fiscale approche.',
            'link' => '/fiscalite',
        ], $alert->toDatabase((object) []));
    }
}
