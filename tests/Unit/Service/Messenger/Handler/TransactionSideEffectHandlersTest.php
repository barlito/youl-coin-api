<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Messenger\Handler;

use App\Entity\Transaction;
use App\Message\NotifyTransactionOnDiscord;
use App\Message\PublishTransactionNotification;
use App\Repository\TransactionRepository;
use App\Service\Messenger\Handler\NotifyTransactionOnDiscordHandler;
use App\Service\Messenger\Handler\PublishTransactionNotificationHandler;
use App\Service\Messenger\Publisher\TransactionNotificationPublisher;
use App\Service\Notifier\Transaction\Abstract\Interface\TransactionNotifierInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

class TransactionSideEffectHandlersTest extends TestCase
{
    public function testTheDiscordHandlerNotifiesTheTransaction(): void
    {
        $transaction = new Transaction();
        $notifier = $this->createMock(TransactionNotifierInterface::class);
        $notifier->expects($this->once())->method('notifyNewTransaction')->with($transaction);

        new NotifyTransactionOnDiscordHandler($this->repository($transaction), $notifier)(new NotifyTransactionOnDiscord('id'));
    }

    public function testThePublishHandlerPublishesTheTransaction(): void
    {
        $transaction = new Transaction();
        $publisher = $this->createMock(TransactionNotificationPublisher::class);
        $publisher->expects($this->once())->method('publishTransactionNotification')->with($transaction);

        new PublishTransactionNotificationHandler($this->repository($transaction), $publisher)(new PublishTransactionNotification('id'));
    }

    public function testTheDiscordHandlerDoesNotRetryAMissingTransaction(): void
    {
        $this->expectException(UnrecoverableMessageHandlingException::class);

        new NotifyTransactionOnDiscordHandler($this->repository(null), $this->createStub(TransactionNotifierInterface::class))(new NotifyTransactionOnDiscord('missing'));
    }

    public function testThePublishHandlerDoesNotRetryAMissingTransaction(): void
    {
        $this->expectException(UnrecoverableMessageHandlingException::class);

        new PublishTransactionNotificationHandler($this->repository(null), $this->createStub(TransactionNotificationPublisher::class))(new PublishTransactionNotification('missing'));
    }

    private function repository(?Transaction $transaction): TransactionRepository
    {
        $repository = $this->createStub(TransactionRepository::class);
        $repository->method('find')->willReturn($transaction);

        return $repository;
    }
}
