<?php

declare(strict_types=1);

namespace App\Message\Interface;

interface TransactionNotificationInterface
{
    public string $transactionId { get; }
}
