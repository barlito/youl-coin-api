<?php

declare(strict_types=1);

namespace App\Tests\Functional\Service\Messenger\Handler;

use App\Entity\Transaction;
use App\Enum\TransactionTypeEnum;
use App\Message\NotifyTransactionOnDiscord;
use App\Message\PublishTransactionNotification;
use App\Message\TransactionCommitted;
use App\Repository\TransactionRepository;
use App\Service\Messenger\Handler\NotifyTransactionOnDiscordHandler;
use App\Service\Messenger\Handler\PublishTransactionNotificationHandler;
use App\Service\Messenger\Handler\TransactionCommittedHandler;
use App\Service\Messenger\Publisher\TransactionNotificationPublisher;
use App\Service\Notifier\Transaction\Abstract\Interface\TransactionNotifierInterface;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransport;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransportFactory;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\EventListener\SendFailedMessageForRetryListener;
use Symfony\Component\Messenger\EventListener\StopWorkerOnMessageLimitListener;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;
use Symfony\Component\Messenger\Middleware\SendMessageMiddleware;
use Symfony\Component\Messenger\Retry\MultiplierRetryStrategy;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Transport\Sender\SendersLocator;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Component\Messenger\Worker;

// Consumes the real Doctrine outbox queue (the test env routes it to sync://)
class TransactionCommittedRetryTest extends KernelTestCase
{
    private DoctrineTransport $transport;

    protected function setUp(): void
    {
        system('bin/console hautelook:fixtures:load -n --env="test"');

        $container = static::getContainer();
        $container->get(Connection::class)->executeStatement("DELETE FROM messenger_messages WHERE queue_name = 'outbox'");
        $this->transport = new DoctrineTransportFactory($container->get('doctrine'))->createTransport(
            'doctrine://default?queue_name=outbox&auto_setup=false',
            [],
            new PhpSerializer(),
        );
    }

    public function testAFailingDiscordNotificationIsRetriedAloneWhileTheAmqpPublicationGoesOut(): void
    {
        $notifier = $this->createStub(TransactionNotifierInterface::class);
        $notifier->method('notifyNewTransaction')->willThrowException(new \RuntimeException('Discord is down'));
        $publisher = $this->createMock(TransactionNotificationPublisher::class);
        $publisher->expects($this->once())->method('publishTransactionNotification');

        $this->transport->send(new Envelope(new TransactionCommitted($this->classicTransactionId())));
        $this->consume(3, $notifier, $publisher);

        $pending = $this->pending();
        $this->assertCount(1, $pending);
        $this->assertInstanceOf(NotifyTransactionOnDiscord::class, $pending[0]->getMessage());
        $this->assertSame(1, $pending[0]->last(RedeliveryStamp::class)?->getRetryCount());
    }

    public function testAFailingAmqpPublicationNeverRepostsTheDiscordNotification(): void
    {
        $notifier = $this->createMock(TransactionNotifierInterface::class);
        $notifier->expects($this->once())->method('notifyNewTransaction');
        $publisher = $this->createStub(TransactionNotificationPublisher::class);
        $publisher->method('publishTransactionNotification')->willThrowException(new \RuntimeException('Could not connect to the AMQP server.'));

        $this->transport->send(new Envelope(new TransactionCommitted($this->classicTransactionId())));
        $this->consume(4, $notifier, $publisher);

        $pending = $this->pending();
        $this->assertCount(1, $pending);
        $this->assertInstanceOf(PublishTransactionNotification::class, $pending[0]->getMessage());
        $this->assertSame(2, $pending[0]->last(RedeliveryStamp::class)?->getRetryCount());
    }

    public function testHealthySideEffectsAcknowledgeEveryMessage(): void
    {
        $this->transport->send(new Envelope(new TransactionCommitted($this->classicTransactionId())));
        $this->consume(3, $this->createStub(TransactionNotifierInterface::class), $this->createStub(TransactionNotificationPublisher::class));

        $this->assertCount(0, $this->pending());
    }

    private function consume(int $messages, TransactionNotifierInterface $notifier, TransactionNotificationPublisher $publisher): void
    {
        $repository = static::getContainer()->get(TransactionRepository::class);
        $senders = new ServiceLocator(['outbox' => fn () => $this->transport]);
        $bus = null;
        $committed = static function (TransactionCommitted $message) use ($repository, &$bus): void {
            new TransactionCommittedHandler($repository, $bus, [])($message);
        };
        $bus = new MessageBus([
            new SendMessageMiddleware(new SendersLocator([
                NotifyTransactionOnDiscord::class => ['outbox'],
                PublishTransactionNotification::class => ['outbox'],
            ], $senders)),
            new HandleMessageMiddleware(new HandlersLocator([
                TransactionCommitted::class => [$committed],
                NotifyTransactionOnDiscord::class => [new NotifyTransactionOnDiscordHandler($repository, $notifier)],
                PublishTransactionNotification::class => [new PublishTransactionNotificationHandler($repository, $publisher)],
            ])),
        ]);
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new SendFailedMessageForRetryListener($senders, new ServiceLocator(['outbox' => fn () => new MultiplierRetryStrategy(5, 0)])));
        $dispatcher->addSubscriber(new StopWorkerOnMessageLimitListener($messages));

        new Worker(['outbox' => $this->transport], $bus, $dispatcher)->run(['sleep' => 0]);
    }

    /**
     * @return list<Envelope>
     */
    private function pending(): array
    {
        return array_values(iterator_to_array($this->transport->all(), false));
    }

    private function classicTransactionId(): string
    {
        $transaction = static::getContainer()->get(TransactionRepository::class)->findOneBy(['type' => TransactionTypeEnum::CLASSIC]);
        $this->assertInstanceOf(Transaction::class, $transaction);

        return (string) $transaction->getId();
    }
}
