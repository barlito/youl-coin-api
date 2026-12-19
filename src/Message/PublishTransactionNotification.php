<?php

declare(strict_types=1);

namespace App\Message;

use App\Message\Interface\TransactionNotificationInterface;

final readonly class PublishTransactionNotification implements TransactionNotificationInterface
{
    public function __construct(public string $transactionId)
    {
    }
}
