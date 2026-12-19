<?php

declare(strict_types=1);

namespace App\Tests\Unit\Config;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

class MessengerConfigTest extends TestCase
{
    // ext-amqp refuses a second persistent connection to the same broker within one worker process
    public function testAmqpTransportsDoNotUsePersistentConnections(): void
    {
        $config = Yaml::parseFile(\dirname(__DIR__, 3) . '/config/packages/messenger.yaml');
        $amqpTransports = array_filter(
            $config['framework']['messenger']['transports'],
            static fn (array $transport): bool => str_contains($transport['dsn'], 'MESSENGER_TRANSPORT_DSN'),
        );

        $this->assertNotEmpty($amqpTransports);
        foreach ($amqpTransports as $name => $transport) {
            $this->assertArrayNotHasKey('persistent', $transport['options'] ?? [], \sprintf('AMQP transport "%s" must not use a persistent connection.', $name));
        }
    }
}
