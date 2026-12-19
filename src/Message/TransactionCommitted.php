<?php

declare(strict_types=1);

namespace App\Message;

use App\Message\Interface\TransactionNotificationInterface;

// Written to the outbox in the same DB transaction as the money movement
final readonly class TransactionCommitted implements TransactionNotificationInterface
{
    public function __construct(public string $transactionId)
    {
    }
}
