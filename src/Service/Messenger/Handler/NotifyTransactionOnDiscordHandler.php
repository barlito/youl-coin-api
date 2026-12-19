<?php

declare(strict_types=1);

namespace App\Service\Messenger\Handler;

use App\Entity\Transaction;
use App\Message\NotifyTransactionOnDiscord;
use App\Repository\TransactionRepository;
use App\Service\Notifier\Transaction\Abstract\Interface\TransactionNotifierInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

#[AsMessageHandler]
class NotifyTransactionOnDiscordHandler
{
    public function __construct(
        private readonly TransactionRepository $transactionRepository,
        private readonly TransactionNotifierInterface $discordNotifier,
    ) {
    }

    public function __invoke(NotifyTransactionOnDiscord $message): void
    {
        $transaction = $this->transactionRepository->find($message->transactionId);
        if (!$transaction instanceof Transaction) {
            throw new UnrecoverableMessageHandlingException(\sprintf('Transaction "%s" not found.', $message->transactionId));
        }

        $this->discordNotifier->notifyNewTransaction($transaction);
    }
}
