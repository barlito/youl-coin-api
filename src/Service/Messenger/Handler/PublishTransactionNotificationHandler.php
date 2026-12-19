<?php

declare(strict_types=1);

namespace App\Service\Messenger\Handler;

use App\Entity\Transaction;
use App\Message\PublishTransactionNotification;
use App\Repository\TransactionRepository;
use App\Service\Messenger\Publisher\TransactionNotificationPublisher;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

#[AsMessageHandler]
class PublishTransactionNotificationHandler
{
    public function __construct(
        private readonly TransactionRepository $transactionRepository,
        private readonly TransactionNotificationPublisher $transactionPublisher,
    ) {
    }

    public function __invoke(PublishTransactionNotification $message): void
    {
        $transaction = $this->transactionRepository->find($message->transactionId);
        if (!$transaction instanceof Transaction) {
            throw new UnrecoverableMessageHandlingException(\sprintf('Transaction "%s" not found.', $message->transactionId));
        }

        $this->transactionPublisher->publishTransactionNotification($transaction);
    }
}
